<?php

namespace App\Services;

use App\Contracts\Dossier;
use App\Models\ElementVersion;
use App\Models\Evenement;
use App\Models\PieceJointe;
use App\Models\Projet;
use App\Models\Ptba;
use App\Models\Realisation;
use App\Models\Tdr;
use App\Models\User;
use App\Services\Execution\DepenseService;
use App\Support\Argent;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\RegleMetier;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Documents hors du dossier public, cloisonnés par organisation, type et taille contrôlés. */
class PieceJointeService
{
    public const TAILLE_MAX_KO = 10240;

    /** extension => types réels acceptés (détectés sur le contenu, pas déclarés par le navigateur) */
    public const TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ];

    /** objet => [permission de consultation, permission d'ajout] */
    public const OBJETS = [
        // Saisie d'une dépense : les droits dépendent du type de sa phase (voir permissions()).
        'Evenement' => ['engagements.consulter', 'engagements.saisir'],
        'Mobilisation' => ['financements.consulter', 'mobilisations.saisir'],
        'Marche' => ['marches.consulter', 'marches.gerer'],
        'Livrable' => ['marches.consulter', 'marches.gerer'],
        'Facture' => ['marches.consulter', 'marches.gerer'],
        'PtbaVersion' => ['ptba.consulter', 'ptba.saisir'],
        'ElementVersion' => ['ptba.consulter', 'suivi.saisir'],
        'Realisation' => ['ptba.consulter', 'suivi.saisir'],
        'Tdr' => ['tdr.consulter', 'tdr.gerer'],
        'Projet' => ['projets.consulter', 'projets.gerer'],
    ];

    /** L'objet demandé, filtré par organisation ; 404 sinon. */
    public function objet(string $type, int $id): Model
    {
        abort_unless(isset(self::OBJETS[$type]), 404);
        $classe = 'App\\Models\\'.$type;

        return $classe::findOrFail($id);
    }

    public function direction(Model $objet): ?int
    {
        return match (true) {
            $objet instanceof Dossier => $objet->directionDossier(),
            $objet instanceof ElementVersion => $objet->version->ptba->direction_id,
            $objet instanceof Realisation => Ptba::find($objet->indicateur->ptba_id)?->direction_id,
            $objet instanceof Tdr => $objet->directionId(),
            $objet instanceof Projet => $objet->direction_id,
            default => null,
        };
    }

    /** [permission de consultation, permission d'ajout] de l'objet. */
    public function permissions(Model $objet): array
    {
        if ($objet instanceof Evenement) {
            return [$objet->module().'.consulter', $objet->module().'.saisir'];
        }

        return self::OBJETS[class_basename($objet)];
    }

    public function peutConsulter(Model $objet, User $user): bool
    {
        return $user->peut($this->permissions($objet)[0], $this->direction($objet));
    }

    public function ajouter(Model $objet, UploadedFile $fichier, string $categorie, User $user): PieceJointe
    {
        Droits::exiger($user, $this->permissions($objet)[1], $this->direction($objet));
        $extension = strtolower($fichier->getClientOriginalExtension());
        RegleMetier::si(! isset(self::TYPES[$extension]), 'Type de fichier non autorisé (PDF, JPG, PNG, DOCX, XLSX).');
        RegleMetier::si(! in_array($fichier->getMimeType(), self::TYPES[$extension], true), 'Le contenu du fichier ne correspond pas à son extension.');
        RegleMetier::si($fichier->getSize() > self::TAILLE_MAX_KO * 1024, 'Le fichier dépasse '.(self::TAILLE_MAX_KO / 1024).' Mo.');

        $chemin = $fichier->storeAs('organisations/'.Tenant::exiger().'/'.strtolower(class_basename($objet)), Str::uuid().'.'.$extension, 'local');

        return PieceJointe::create([
            'objet_type' => class_basename($objet), 'objet_id' => $objet->getKey(), 'categorie' => $categorie,
            'chemin' => $chemin, 'nom_original' => mb_substr($fichier->getClientOriginalName(), 0, 255),
            'mime' => $fichier->getMimeType(), 'taille' => $fichier->getSize(),
            'empreinte' => hash_file('sha256', Storage::disk('local')->path($chemin)), 'ajoute_par' => $user->id,
        ]);
    }

    /** Les pièces d'une saisie annulée ou d'un budget initial figé sont conservées ; tout retrait est journalisé. */
    public function retirable(Model $objet, ?string $statut): bool
    {
        // Saisie de dépense : pièces modifiables tant qu'elle attend, ou validée et non annulée.
        if ($objet instanceof Evenement) {
            return $statut === 'en_attente' || ($statut === 'valide' && $objet->nature === 'realisation'
                && Argent::positif(app(DepenseService::class)->netSaisie($objet)));
        }

        return ! in_array($statut, ['annule', 'annulee', 'figee', 'rejete', 'retire'], true);
    }

    /** Le fichier reste sur le disque : seul son rattachement est retiré. */
    public function retirer(PieceJointe $piece, User $user): void
    {
        $objet = $this->objet($piece->objet_type, $piece->objet_id);
        Droits::exiger($user, $this->permissions($objet)[1], $this->direction($objet));
        $statut = $objet->getAttributes()['statut'] ?? null;
        RegleMetier::si(! $this->retirable($objet, $statut), 'Les pièces d\'une saisie annulée sont conservées.');
        if ($objet instanceof Evenement) {
            RegleMetier::si($statut === 'en_attente' && $objet->saisi_par !== $user->id, 'Seul l\'auteur d\'une saisie en attente en modifie les pièces.');
            RegleMetier::si(in_array($piece->categorie, $objet->phase->pieces_requises ?? [], true)
                && $objet->pieces()->where('categorie', $piece->categorie)->count() < 2, 'Cette pièce est exigée par la phase : ajoutez-en une autre avant de la retirer.');
        }
        Journal::tracer('retrait_piece', $objet, ['piece' => $piece->nom_original, 'empreinte' => $piece->empreinte]);
        $piece->delete();
    }
}
