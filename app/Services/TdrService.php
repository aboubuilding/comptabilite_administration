<?php

namespace App\Services;

use App\Enums\StatutOperation;
use App\Enums\StatutPtba;
use App\Enums\TypeElement;
use App\Models\ElementVersion;
use App\Models\Ptba;
use App\Models\Tdr;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Services\Ptba\EnveloppeComposante;
use App\Support\Argent;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\References;
use App\Support\RegleMetier;
use Illuminate\Support\Facades\DB;

/**
 * TDR d'une activité. Leur montant plafonne les engagements qui s'y rattachent.
 * Ordre des verrous : PTBA → TDR, comme pour les engagements.
 */
class TdrService
{
    private const CHAMPS = ['titre', 'date_debut', 'date_fin', 'responsable_id', 'contexte', 'objectifs', 'resultats_attendus', 'methodologie'];

    public function __construct(private readonly CreditRepositoryInterface $credits, private readonly EnveloppeComposante $enveloppes) {}

    private function verrouillerPtba(int $ptbaId): Ptba
    {
        $ptba = Ptba::whereKey($ptbaId)->lockForUpdate()->firstOrFail();
        RegleMetier::si($ptba->statut !== StatutPtba::EnCours,
            'Le PTBA '.$ptba->code.' est « '.$ptba->statut->label().' » : ses TDR ne se modifient plus.');

        return $ptba;
    }

    private function champs(array $d): array
    {
        $champs = [];
        foreach (self::CHAMPS as $c) {
            $champs[$c] = ($d[$c] ?? null) === '' ? null : ($d[$c] ?? null);
        }
        $montant = Argent::normaliser($d['montant']);
        RegleMetier::si($montant === null || ! Argent::positif($montant), 'Le montant du TDR doit être un nombre positif.');
        RegleMetier::si($champs['date_debut'] && $champs['date_fin'] && $champs['date_fin'] < $champs['date_debut'], 'La fin de la période précède son début.');

        return $champs + ['montant' => $montant];
    }

    public function creer(Ptba $ptba, int $activiteElementId, array $d, User $user): Tdr
    {
        Droits::exiger($user, 'tdr.gerer', $ptba->direction_id);
        $champs = $this->champs($d);

        return DB::transaction(function () use ($ptba, $activiteElementId, $champs, $user) {
            $p = $this->verrouillerPtba($ptba->id);
            $noeud = ElementVersion::with('element')->where('ptba_version_id', $p->version_en_vigueur_id)->where('ptba_element_id', $activiteElementId)->first();
            RegleMetier::si(! $noeud || $noeud->element->type !== TypeElement::Activite->value, 'Choisissez une activité du PTBA.');

            $tdr = Tdr::create($champs + [
                'reference' => References::suivante('TDR', (int) $p->exercice()->value('annee')),
                'ptba_id' => $p->id, 'activite_element_id' => $activiteElementId, 'statut' => 'actif', 'cree_par' => $user->id,
            ]);
            $this->enveloppes->exigerPourActivite($p->versionCourante(), $activiteElementId);

            return $tdr;
        }, 3);
    }

    public function modifier(Tdr $tdr, array $d, User $user): Tdr
    {
        Droits::exiger($user, 'tdr.gerer', $tdr->directionId());
        $champs = $this->champs($d);

        return DB::transaction(function () use ($tdr, $champs) {
            $ptba = $this->verrouillerPtba($tdr->ptba_id);
            $t = Tdr::whereKey($tdr->id)->lockForUpdate()->firstOrFail();
            RegleMetier::si(! $t->estActif(), 'Un TDR annulé ne se modifie plus.');
            $engage = $this->credits->engageActifTdr($t->id);
            RegleMetier::si(Argent::superieur($engage, $champs['montant']),
                'Le montant du TDR ne peut pas descendre sous le montant engagé ('.Argent::format($engage).').');
            $augmente = Argent::superieur($champs['montant'], $t->montant);
            $t->update($champs);
            if ($augmente) {
                $this->enveloppes->exigerPourActivite($ptba->versionCourante(), $t->activite_element_id);
            }

            return $t;
        }, 3);
    }

    public function annuler(Tdr $tdr, string $motif, User $user): void
    {
        Droits::exiger($user, 'tdr.gerer', $tdr->directionId());
        RegleMetier::si(mb_strlen(trim($motif)) < 5, 'Un motif d\'annulation (5 caractères au moins) est obligatoire.');
        DB::transaction(function () use ($tdr, $motif, $user) {
            Ptba::whereKey($tdr->ptba_id)->lockForUpdate()->first();
            $t = Tdr::whereKey($tdr->id)->lockForUpdate()->firstOrFail();
            RegleMetier::si(! $t->estActif(), 'Ce TDR est déjà annulé.');
            RegleMetier::si($t->engagements()->whereIn('statut', StatutOperation::ACTIFS)->exists(),
                'Annulation impossible : des engagements s\'appuient sur ce TDR.');
            $t->update(['statut' => 'annule', 'motif_annulation' => $motif, 'annule_par' => $user->id, 'annule_le' => now()]);
            Journal::tracer('annulation', $t, null, null, $motif);
        }, 3);
    }
}
