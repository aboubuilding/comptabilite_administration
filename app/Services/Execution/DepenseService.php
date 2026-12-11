<?php

namespace App\Services\Execution;

use App\Enums\StatutPtba;
use App\Enums\TypeElement;
use App\Models\Beneficiaire;
use App\Models\Circuit;
use App\Models\CircuitPhase;
use App\Models\CircuitVersion;
use App\Models\CompteTresorerie;
use App\Models\Devise;
use App\Models\ElementVersion;
use App\Models\Evenement;
use App\Models\Exercice;
use App\Models\Facture;
use App\Models\Fournisseur;
use App\Models\LigneBudgetaire;
use App\Models\Marche;
use App\Models\Operation;
use App\Models\Projet;
use App\Models\Ptba;
use App\Models\SourceFinancement;
use App\Models\Tdr;
use App\Models\User;
use App\Repositories\Eloquent\CreditRepository;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Services\ControleCredits;
use App\Services\PieceJointeService;
use App\Support\Argent;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\Pieces;
use App\Support\References;
use App\Support\RegleMetier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dépense suivant les phases de son circuit (version figée au lancement).
 *
 * Règles (décision du lot 6) :
 *  - seul le décaissement consomme les crédits : disponible = crédits − décaissé ; un décaissement en attente réserve ;
 *  - la première phase ne dépasse pas le disponible au moment de la saisie, sans le réduire ;
 *  - une phase ne dépasse jamais ce qui est validé dans la phase précédente de la même dépense ;
 *  - plafonds du TDR et du marché contrôlés sur le décaissement ;
 *  - validation facultative par phase : l'événement attend la décision d'un autre utilisateur ;
 *  - pièces obligatoires quand la phase en exige ; correction par rectification ou annulation motivée, datée ;
 *  - devises (lot 6b) : une saisie peut être en devise, avec son taux ; « montant » est sa contre-valeur XOF et
 *    tous les contrôles portent sur elle. Une correction garde la devise et le taux de la saisie corrigée ;
 *  - dépense ventilée : une saisie répartie entre plusieurs sources forme un groupe (un événement par source),
 *    validé, rejeté, modifié ou retiré d'un bloc ; crédits et enchaînement des phases se contrôlent source par source.
 *
 * Ordre des verrous : PTBA → projet PIP → ligne → source → marché → TDR → dépense.
 */
class DepenseService
{
    public function __construct(
        private readonly CreditRepositoryInterface $credits,
        private readonly ControleCredits $controle,
        private readonly PieceJointeService $pieces,
    ) {}

    /** Version publiée du circuit actif pour un rattachement. */
    public function circuitPour(string $rattachement): CircuitVersion
    {
        $circuit = Circuit::where('portee', $rattachement === 'ptba' ? 'ptba' : 'hors_pip')->where('actif', true)->first();
        $version = $circuit?->versionPubliee();
        RegleMetier::si(! $version || $version->phases()->doesntExist(), 'Aucun circuit de la dépense n\'est actif pour les dépenses '
            .($rattachement === 'ptba' ? 'du PTBA' : 'hors PTBA').' : publiez et activez-en un (menu Exécution).');

        return $version;
    }

    public static function permission(CircuitPhase|Evenement $phase, string $action): string
    {
        return Evenement::MODULES[$phase instanceof Evenement ? $phase->type_phase : $phase->type].'.'.$action;
    }

    /**
     * Lance une dépense : crée l'opération et sa première saisie.
     *
     * @param  array<string, UploadedFile>  $fichiers  par catégorie de pièce
     */
    public function lancer(array $d, User $user, array $fichiers = []): Operation
    {
        $jeton = $d['jeton'] ?? null;
        if ($jeton && ($existante = Operation::where('jeton', $jeton)->first())) {
            return $existante;
        }
        try {
            return $this->transaction(function () use ($d, $user, $fichiers, $jeton) {
                $sources = array_keys($this->ventilation($d));
                $champs = $this->preparer(['source_id' => $sources[0]] + $d);
                $version = $this->circuitPour($champs['rattachement']);
                $phase = $version->phases()->first();
                Droits::exiger($user, self::permission($phase, 'saisir'), $champs['direction_id']);
                $operation = new Operation($champs + [
                    'circuit_version_id' => $version->id, 'responsable_id' => ($d['responsable_id'] ?? null) ?: $user->id,
                ]);
                $this->verrouillerParents($operation, $sources);
                $this->exigerOuvert($operation);
                $operation->forceFill([
                    'reference' => References::suivante($champs['rattachement'] === 'ptba' ? 'DEP' : 'DHP', (int) substr($d['date_evenement'], 0, 4)),
                    'jeton' => $jeton, 'cree_par' => $user->id,
                ])->save();
                $this->enregistrer($operation, $phase, 'realisation', $d, $user, $fichiers);

                return $operation;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($jeton && ($existante = Operation::where('jeton', $jeton)->first())) {
                return $existante;
            }
            throw $e;
        }
    }

    /** Saisie d'une phase (y compris une nouvelle saisie de la première, par exemple un complément). */
    public function saisir(Operation $operation, CircuitPhase $phase, array $d, User $user, array $fichiers = []): Evenement
    {
        if (($d['jeton'] ?? null) && ($existant = Evenement::where('jeton', $d['jeton'])->first())) {
            return $existant;
        }

        return $this->transaction(function () use ($operation, $phase, $d, $user, $fichiers) {
            $op = $this->verrouiller($operation, array_keys((array) ($d['montants'] ?? [])));
            RegleMetier::si($phase->circuit_version_id !== $op->circuit_version_id, 'Cette phase n\'appartient pas au circuit de la dépense.');
            Droits::exiger($user, self::permission($phase, 'saisir'), $op->direction_id);

            return $this->enregistrer($op, $phase, 'realisation', $d, $user, $fichiers);
        });
    }

    /** Modification d'une saisie en attente, par son auteur. */
    public function modifierEnAttente(Evenement $evenement, array $d, User $user, array $fichiers = []): Evenement
    {
        return $this->transaction(function () use ($evenement, $d, $user, $fichiers) {
            $op = $this->verrouiller($evenement->operation);
            $ev = Evenement::whereKey($evenement->id)->lockForUpdate()->firstOrFail();
            $this->exigerAuteurEnAttente($ev, $user);
            $this->exigerOuvert($op);
            $phase = $ev->phase;
            $membres = $ev->saisieComplete()->lockForUpdate()->get();
            if ($ev->nature === 'realisation') {
                $montants = is_array($d['montants'] ?? null) ? $this->ventilation($d) : null;
                RegleMetier::si($montants === null && $membres->count() > 1, 'Cette saisie est répartie entre plusieurs sources : modifiez le montant de chacune.');
                RegleMetier::si($montants !== null && (count($montants) !== $membres->count() || $membres->contains(fn ($m) => ! isset($montants[$m->source_id]))),
                    'Gardez les mêmes sources de financement, chacune avec un montant positif ; pour en changer, retirez la saisie et refaites-la.');
                foreach ($membres as $m) {
                    $m->fill($this->champsSaisie($op, $phase, ($montants === null ? [] : ['montant' => $montants[$m->source_id]]) + $d));
                    if ($m->rang === 0) {
                        $this->exigerTransactionLibre($m);
                    }
                    $m->save();
                }
            } else {
                $membres->each(fn ($m) => $m->fill(['date_evenement' => $d['date_evenement'], 'motif' => $d['motif'] ?? $m->motif])->save());
            }
            $this->ajouterPieces($membres->first(), $phase, $fichiers, $user);
            $this->controler($op, ...$membres);

            return $membres->firstWhere('id', $ev->id);
        });
    }

    /** L'auteur retire sa saisie en attente : elle reste tracée, sans effet. */
    public function retirer(Evenement $evenement, User $user): Evenement
    {
        return $this->transaction(function () use ($evenement, $user) {
            $op = $this->verrouiller($evenement->operation);
            $ev = Evenement::whereKey($evenement->id)->lockForUpdate()->firstOrFail();
            $this->exigerAuteurEnAttente($ev, $user);
            $membres = $ev->saisieComplete()->lockForUpdate()->get();
            $membres->each(fn ($m) => $m->forceFill(['statut' => 'retire'])->save());
            $this->controler($op);

            return $membres->firstWhere('id', $ev->id);
        });
    }

    public function valider(Evenement $evenement, User $user): Evenement
    {
        return $this->decider($evenement, $user, 'valide');
    }

    public function rejeter(Evenement $evenement, User $user, string $motif): Evenement
    {
        RegleMetier::si(mb_strlen(trim($motif)) < 5, 'Un motif de rejet (5 caractères au moins) est obligatoire.');

        return $this->decider($evenement, $user, 'rejete', trim($motif));
    }

    private function decider(Evenement $evenement, User $user, string $statut, ?string $motif = null): Evenement
    {
        return $this->transaction(function () use ($evenement, $user, $statut, $motif) {
            $op = $this->verrouiller($evenement->operation);
            $ev = Evenement::whereKey($evenement->id)->lockForUpdate()->firstOrFail();
            Droits::exiger($user, 'depenses.valider', $op->direction_id);
            RegleMetier::si($ev->statut !== 'en_attente', 'Cette saisie n\'est pas en attente de validation.');
            RegleMetier::si($ev->saisi_par === $user->id, 'L\'auteur d\'une saisie ne peut pas la valider ni la rejeter.');
            $this->exigerOuvert($op);
            $membres = $ev->saisieComplete()->lockForUpdate()->get();
            if ($statut === 'valide') {
                $this->exigerPiecesRequises($membres->first(), $ev->phase);
            }
            foreach ($membres as $m) {
                $m->forceFill(['statut' => $statut, 'valide_par' => $user->id, 'valide_le' => now(), 'motif_rejet' => $motif])->save();
                Journal::tracer($statut === 'valide' ? 'validation' : 'rejet', $m, null, null, $motif);
            }
            $this->controler($op);
            app(NotificationsSaisies::class)->decision($membres->first(), $op);

            return $membres->firstWhere('id', $ev->id);
        });
    }

    /**
     * Rectification (nouveau montant de la saisie) ou annulation d'une saisie validée, à sa propre date.
     * L'original reste inchangé : un événement correctif porte l'écart.
     */
    public function corriger(Evenement $origine, string $nature, array $d, User $user): Evenement
    {
        RegleMetier::si(! in_array($nature, ['rectification', 'annulation'], true), 'Correction inconnue.');
        RegleMetier::si(mb_strlen(trim((string) ($d['motif'] ?? ''))) < 5, 'Un motif (5 caractères au moins) est obligatoire.');
        if (($d['jeton'] ?? null) && ($existant = Evenement::where('jeton', $d['jeton'])->first())) {
            return $existant;
        }

        return $this->transaction(function () use ($origine, $nature, $d, $user) {
            $op = $this->verrouiller($origine->operation);
            $o = Evenement::whereKey($origine->id)->lockForUpdate()->firstOrFail();
            Droits::exiger($user, self::permission($o, 'annuler'), $op->direction_id);
            RegleMetier::si($o->nature !== 'realisation' || $o->statut !== 'valide', 'Seule une saisie validée se rectifie ou s\'annule.');
            RegleMetier::si($o->corrections()->where('statut', 'en_attente')->exists(), 'Une correction de cette saisie attend déjà sa validation.');
            $net = $this->netSaisie($o);
            $netDevise = $this->netSaisieDevise($o);
            $code = $o->devise->code;
            if ($nature === 'annulation') {
                RegleMetier::si(! Argent::positif($net), 'Cette saisie est déjà annulée.');
                $ecart = Argent::moins('0', $net);
                $ecartDevise = Argent::moins('0', $netDevise);
            } else {
                // Le nouveau montant est exprimé dans la devise de la saisie corrigée, converti à son taux.
                $nouveau = Argent::normaliser($d['montant'] ?? null);
                RegleMetier::si($nouveau === null || Argent::cmp($nouveau, 0) < 0, 'Le nouveau montant doit être un nombre positif ou nul.');
                RegleMetier::si(Argent::egal($nouveau, $netDevise), 'Le nouveau montant est identique au montant actuel ('.Argent::formatDevise($netDevise, $code).').');
                $ecartDevise = Argent::moins($nouveau, $netDevise);
                $ecart = Argent::moins(Argent::convertir($nouveau, $o->taux), $net);
                RegleMetier::si(Argent::egal($ecart, 0), 'Cet écart est trop faible pour changer la contre-valeur en FCFA.');
            }
            $date = (string) $d['date_evenement'];
            RegleMetier::si($date < $o->date_evenement->toDateString(), 'Une correction ne peut pas précéder la saisie qu\'elle corrige.');

            $phase = $o->phase;
            $ev = new Evenement([
                'operation_id' => $op->id, 'source_id' => $o->source_id, 'circuit_phase_id' => $phase->id, 'type_phase' => $phase->type, 'ordre_phase' => $phase->ordre,
                'nature' => $nature, 'evenement_origine_id' => $o->id, 'montant' => $ecart, 'date_evenement' => $date,
                'devise_id' => $o->devise_id, 'montant_devise' => $ecartDevise, 'taux' => $o->taux,
                'motif' => trim($d['motif']), 'facture_id' => $o->facture_id, 'compte_tresorerie_id' => $o->compte_tresorerie_id,
                'mode_paiement' => $o->mode_paiement,
            ]);
            $ev->forceFill(['statut' => $phase->validation_requise ? 'en_attente' : 'valide', 'saisi_par' => $user->id, 'jeton' => $d['jeton'] ?? null]);
            if (! $phase->validation_requise) {
                $ev->forceFill(['valide_le' => now()]);
            }
            $this->exigerOuvert($op);
            $ev->save();
            $this->controler($op, $ev);
            $this->prevenir($ev, $op);
            Journal::tracer($nature, $o, null, ['ecart' => $ecart] + ($code !== Devise::REFERENCE ? ['ecart_devise' => $ecartDevise.' '.$code] : []), trim($d['motif']));

            return $ev;
        });
    }

    /** Modifie les informations descriptives d'une dépense (les montants passent par les saisies). */
    public function modifierInformations(Operation $operation, array $d, User $user): Operation
    {
        return $this->transaction(function () use ($operation, $d, $user) {
            $op = $this->verrouiller($operation);
            Droits::exiger($user, 'engagements.saisir', $op->direction_id);
            $this->exigerOuvert($op);
            $op->fill(['objet' => $d['objet'], 'description' => $d['description'] ?? null] + (! $op->fournisseur_id && ! $op->beneficiaire_id && filled($d['beneficiaire'] ?? null) ? ['beneficiaire' => $d['beneficiaire']] : []))->save();

            return $op;
        });
    }

    // ---------------------------------------------------------------- Lecture

    /**
     * Montants par phase d'une dépense, toutes sources ou une seule.
     *
     * @return Collection<int, array{phase: CircuitPhase, valide: string, attente: string, reserve: string, ferme: string, saisissable: string}>
     */
    public function phases(Operation $op, ?int $sourceId = null): Collection
    {
        $phases = CircuitPhase::where('circuit_version_id', $op->circuit_version_id)->orderBy('ordre')->get();
        $evenements = Evenement::where('operation_id', $op->id)->whereIn('statut', ['valide', 'en_attente'])
            ->when($sourceId, fn ($q) => $q->where('source_id', $sourceId))->get(['ordre_phase', 'statut', 'montant']);
        $resultat = collect();
        $fermePrecedente = null;
        foreach ($phases as $phase) {
            $liste = $evenements->where('ordre_phase', $phase->ordre);
            $valide = Argent::somme($liste->where('statut', 'valide')->pluck('montant'));
            $attente = $liste->where('statut', 'en_attente');
            $positif = Argent::somme($attente->filter(fn ($e) => Argent::positif($e->montant))->pluck('montant'));
            $negatif = Argent::somme($attente->reject(fn ($e) => Argent::positif($e->montant))->pluck('montant'));
            $reserve = Argent::plus($valide, $positif);
            $ferme = Argent::plus($valide, $negatif);
            $resultat->push([
                'phase' => $phase, 'valide' => $valide, 'attente' => Argent::plus($positif, $negatif), 'reserve' => $reserve, 'ferme' => $ferme,
                // Reste saisissable : borné par la phase précédente (la première l'est par le disponible).
                'saisissable' => $fermePrecedente === null ? null : Argent::max('0', Argent::moins($fermePrecedente, $reserve)),
            ]);
            $fermePrecedente = $ferme;
        }

        return $resultat;
    }

    /** Montant actuel d'une saisie : l'original et ses corrections validées. */
    public function netSaisie(Evenement $origine): string
    {
        return Argent::plus($origine->montant, Argent::somme($origine->corrections()->where('statut', 'valide')->pluck('montant')));
    }

    /** Montant actuel d'une saisie dans sa devise. */
    public function netSaisieDevise(Evenement $origine): string
    {
        return Argent::plus($origine->montant_devise, Argent::somme($origine->corrections()->where('statut', 'valide')->pluck('montant_devise')));
    }

    // ---------------------------------------------------------------- Écriture interne

    /**
     * Montant pris sur chaque source : « montants » [source => montant], ou « source_id » et « montant ».
     *
     * @return array<int, mixed>
     */
    private function ventilation(array $d, ?Operation $op = null): array
    {
        if (is_array($d['montants'] ?? null)) {
            $montants = array_filter($d['montants'], fn ($m) => filled($m) && Argent::normaliser($m) !== '0.00');
            RegleMetier::si(! $montants, 'Saisissez le montant pris sur au moins une source de financement.');
            ksort($montants);

            return $montants;
        }
        $source = ($d['source_id'] ?? null) ?: null;
        if (! $source && $op) {
            $utilisees = $op->sourcesUtilisees()->pluck('sources_financement.id');
            RegleMetier::si($utilisees->count() > 1, 'Cette dépense est financée par plusieurs sources : répartissez le montant source par source.');
            $source = $utilisees->first() ?? $op->source_id;
        }
        RegleMetier::si(! $source, 'Indiquez la source de financement.');

        return [(int) $source => $d['montant'] ?? null];
    }

    /** Une saisie : un événement par source, les pièces et la référence unique étant portées par le premier. */
    private function enregistrer(Operation $op, CircuitPhase $phase, string $nature, array $d, User $user, array $fichiers): Evenement
    {
        $this->exigerOuvert($op);
        $montants = $this->ventilation($d, $op);
        $groupe = count($montants) > 1 ? (string) Str::uuid() : null;
        $evenements = [];
        foreach ($montants as $sourceId => $montant) {
            $source = SourceFinancement::findOrFail($sourceId);
            $this->credits->position($op->ligne_budgetaire_id, $source->id);
            $rang = count($evenements);
            $ev = new Evenement($this->champsSaisie($op, $phase, ['montant' => $montant] + $d) + [
                'operation_id' => $op->id, 'source_id' => $source->id, 'groupe' => $groupe, 'rang' => $rang,
                'circuit_phase_id' => $phase->id, 'type_phase' => $phase->type, 'ordre_phase' => $phase->ordre, 'nature' => $nature,
            ]);
            $ev->forceFill([
                'statut' => $phase->validation_requise ? 'en_attente' : 'valide', 'saisi_par' => $user->id,
                'valide_le' => $phase->validation_requise ? null : now(), 'jeton' => $rang === 0 ? ($d['jeton'] ?? null) : null,
            ]);
            if ($rang === 0) {
                $this->exigerTransactionLibre($ev);
            }
            $ev->save();
            $evenements[] = $ev;
        }
        $premier = $evenements[0];
        $this->ajouterPieces($premier, $phase, $fichiers, $user);
        $this->exigerPiecesRequises($premier, $phase);
        $this->controler($op, ...$evenements);
        $this->prevenir($premier, $op);

        return $premier;
    }

    private function champsSaisie(Operation $op, CircuitPhase $phase, array $d): array
    {
        $montant = Argent::normaliser($d['montant'] ?? null);
        RegleMetier::si($montant === null || ! Argent::positif($montant), 'Le montant doit être un nombre positif.');
        RegleMetier::si(blank($d['date_evenement'] ?? null), 'La date est obligatoire.');
        [$devise, $taux] = $this->deviseEtTaux($d);
        $contreValeur = Argent::convertir($montant, $taux);
        RegleMetier::si(! Argent::positif($contreValeur), 'La contre-valeur en FCFA de ce montant est nulle.');
        $facture = ($d['facture_id'] ?? null) ?: null;
        RegleMetier::si($facture && ! $op->marche_id, 'Une facture se rattache à une dépense liée à un marché.');
        $champs = [
            'montant' => $contreValeur, 'devise_id' => $devise->id, 'montant_devise' => $montant, 'taux' => $taux,
            'date_evenement' => $d['date_evenement'], 'facture_id' => $facture,
            'service_fait_le' => ($d['service_fait_le'] ?? null) ?: null, 'observations' => $d['observations'] ?? null,
            'compte_tresorerie_id' => null, 'mode_paiement' => null, 'reference_transaction' => null,
        ];
        if ($phase->type === 'decaissement') {
            RegleMetier::si(blank($d['compte_tresorerie_id'] ?? null) || blank($d['mode_paiement'] ?? null), 'Le compte de trésorerie et le mode de paiement sont obligatoires.');
            $compte = CompteTresorerie::findOrFail($d['compte_tresorerie_id']);
            RegleMetier::si(! $compte->actif, 'Ce compte de trésorerie est inactif.');
            RegleMetier::si(! isset(Evenement::MODES_PAIEMENT[$d['mode_paiement']]), 'Mode de paiement inconnu.');
            RegleMetier::si($d['mode_paiement'] === 'especes' xor $compte->type === 'caisse', 'Un paiement en espèces se fait par une caisse, les autres modes par un compte bancaire.');
            $reference = trim((string) ($d['reference_transaction'] ?? '')) ?: null;
            RegleMetier::si($d['mode_paiement'] !== 'especes' && ! $reference, 'La référence de la transaction (virement, chèque, mobile money) est obligatoire.');
            $champs = array_merge($champs, ['compte_tresorerie_id' => $compte->id, 'mode_paiement' => $d['mode_paiement'], 'reference_transaction' => $reference]);
        }

        return $champs;
    }

    /**
     * Devise de la saisie (XOF par défaut) et taux : 1 pour la devise de référence ; sinon taux saisi obligatoire.
     *
     * @return array{0: Devise, 1: string}
     */
    private function deviseEtTaux(array $d): array
    {
        $devise = ($d['devise_id'] ?? null) ? Devise::findOrFail($d['devise_id']) : Devise::reference();
        if ($devise->reference) {
            return [$devise, '1.000000'];
        }
        RegleMetier::si(! $devise->actif, 'La devise '.$devise->code.' est inactive.');
        RegleMetier::si(blank($d['taux'] ?? null), 'Le taux de change est obligatoire pour une saisie en '.$devise->code.'.');
        $taux = Argent::normaliserCours($d['taux']);
        RegleMetier::si($taux === null, 'Le taux de change doit être un nombre positif (6 décimales au plus).');

        return [$devise, $taux];
    }

    /** Une référence de transaction ne sert qu'une fois par compte (la base le garantit aussi). */
    private function exigerTransactionLibre(Evenement $ev): void
    {
        if ($ev->reference_transaction) {
            RegleMetier::si(Evenement::where('compte_tresorerie_id', $ev->compte_tresorerie_id)->where('reference_transaction', $ev->reference_transaction)
                ->where('nature', 'realisation')->whereNotIn('statut', ['rejete', 'retire'])->when($ev->exists, fn ($q) => $q->whereKeyNot($ev->id))
                ->when($ev->groupe, fn ($q, $g) => $q->where(fn ($q) => $q->whereNull('groupe')->orWhere('groupe', '!=', $g)))->exists(),
                'La référence de transaction « '.$ev->reference_transaction.' » est déjà utilisée sur ce compte.');
        }
    }

    /** @param  array<string, UploadedFile|null>  $fichiers */
    private function ajouterPieces(Evenement $ev, CircuitPhase $phase, array $fichiers, User $user): void
    {
        foreach ($fichiers as $categorie => $fichier) {
            if ($fichier instanceof UploadedFile) {
                RegleMetier::si(! isset(Pieces::CATEGORIES[$categorie]), 'Catégorie de pièce inconnue.');
                $this->pieces->ajouter($ev, $fichier, $categorie, $user);
            }
        }
    }

    /** Pièces que la phase rend obligatoires (paramétrées dans le circuit). */
    private function exigerPiecesRequises(Evenement $ev, CircuitPhase $phase): void
    {
        if ($ev->nature !== 'realisation') {
            return;
        }
        foreach ($phase->pieces_requises ?? [] as $categorie) {
            RegleMetier::si(! $ev->aPiece($categorie), 'La phase « '.$phase->libelle.' » exige la pièce : '.(Pieces::CATEGORIES[$categorie] ?? $categorie).'.');
        }
    }

    private function exigerAuteurEnAttente(Evenement $ev, User $user): void
    {
        RegleMetier::si($ev->statut !== 'en_attente', 'Seule une saisie en attente de validation se modifie ou se retire.');
        RegleMetier::si($ev->saisi_par !== $user->id, 'Seul l\'auteur de la saisie peut la modifier ou la retirer.');
    }

    /**
     * Contrôles d'ensemble de la dépense après une écriture.
     * $saisies : les événements écrits (une saisie répartie), pour les contrôles qui ne portent que sur eux.
     */
    private function controler(Operation $op, Evenement ...$saisies): void
    {
        $saisie = $saisies[0] ?? null;
        $exercice = Exercice::findOrFail($op->exercice_id);
        $phases = $this->phases($op);
        $premiere = $phases->first()['phase'];

        if ($saisie) {
            $date = $saisie->date_evenement;
            RegleMetier::si($date->isFuture(), 'La date ne peut pas être future.');
            RegleMetier::si($date->lt($exercice->date_debut), 'La date doit suivre le début de l\'exercice '.$exercice->annee.'.');
            if ($saisie->ordre_phase === $premiere->ordre && $saisie->nature === 'realisation') {
                RegleMetier::si($date->gt($exercice->date_fin), 'La date de la première phase doit être comprise dans l\'exercice '.$exercice->annee.'.');
            }
            if ($saisie->nature === 'realisation' && $saisie->ordre_phase !== $premiere->ordre) {
                $precedente = $phases->takeWhile(fn ($p) => $p['phase']->ordre < $saisie->ordre_phase)->last()['phase'];
                $debut = Evenement::where('operation_id', $op->id)->where('ordre_phase', $precedente->ordre)->where('nature', 'realisation')
                    ->whereIn('statut', ['valide', 'en_attente'])->min('date_evenement');
                RegleMetier::si($debut !== null && $date->toDateString() < substr($debut, 0, 10),
                    'La date ne peut pas précéder la première saisie de la phase « '.$precedente->libelle.' ».');
            }
            if ($saisie->facture_id) {
                $this->controlerFacture($op, $saisie);
            }
        }

        // Chaque saisie garde un montant net positif ou nul.
        $negatives = Evenement::query()->where('operation_id', $op->id)->whereIn('statut', ['valide', 'en_attente'])->where('montant', '<', 0)->pluck('evenement_origine_id')->unique();
        foreach (Evenement::whereIn('id', $negatives)->get() as $o) {
            $total = Argent::plus($o->montant, Argent::somme($o->corrections()->whereIn('statut', ['valide', 'en_attente'])->pluck('montant')));
            RegleMetier::si(Argent::cmp($total, 0) < 0, 'Une correction ne peut pas rendre une saisie négative.');
        }

        // Source par source, une phase ne dépasse pas ce qui est validé dans la précédente.
        $codes = $op->sourcesUtilisees()->pluck('code', 'sources_financement.id');
        $parSource = $codes->map(fn ($code, $id) => $this->phases($op, $id));
        foreach ($parSource as $sourceId => $suite) {
            $mention = $codes->count() > 1 ? ' (source '.$codes[$sourceId].')' : '';
            $precedente = null;
            foreach ($suite as $p) {
                RegleMetier::si(Argent::cmp($p['ferme'], 0) < 0, 'Le montant de la phase « '.$p['phase']->libelle.' »'.$mention.' deviendrait négatif.');
                if ($precedente) {
                    RegleMetier::si(Argent::superieur($p['reserve'], $precedente['ferme']),
                        'Phase « '.$p['phase']->libelle.' »'.$mention.' : '.Argent::format($p['reserve']).' dépasseraient les '.Argent::format($precedente['ferme'])
                        .' validés en « '.$precedente['phase']->libelle.' ».');
                }
                $precedente = $p;
            }
        }

        $ligne = LigneBudgetaire::findOrFail($op->ligne_budgetaire_id);
        RegleMetier::si(! $ligne->ptba_id && ! $ligne->creditsHors()->exists(), 'La ligne hors PTBA n\'a pas de crédits.');

        // Première phase : bornée par le disponible de chaque source au moment où elle augmente (sans le réduire).
        foreach ($saisies as $s) {
            if ($s->ordre_phase === $premiere->ordre && Argent::positif($s->montant)) {
                $this->controle->exigerDisponible($ligne, $s->source_id, $parSource[$s->source_id]->first()['reserve'], $op->id);
            }
        }

        // Décaissement : consomme les crédits (en attente compris) et respecte TDR et marché.
        $decaisse = $phases->first(fn ($p) => $p['phase']->type === 'decaissement')['reserve'] ?? '0';
        if (Argent::positif($decaisse) && (! $saisie || $saisie->type_phase === 'decaissement')) {
            foreach ($parSource as $sourceId => $suite) {
                $sur = $suite->first(fn ($p) => $p['phase']->type === 'decaissement')['reserve'] ?? '0';
                if (Argent::positif($sur)) {
                    $this->controle->exigerDisponible($ligne, $sourceId, $sur, $op->id);
                }
            }
            if ($op->marche_id) {
                $marche = Marche::findOrFail($op->marche_id);
                $reste = Argent::moins($marche->plafond(), $this->credits->consommeSur('marche_id', $marche->id, $op->id));
                RegleMetier::si(Argent::superieur($decaisse, $reste), 'Plafond du marché '.$marche->reference.' dépassé : il reste '.Argent::format($reste).' à décaisser (avenants compris).');
            }
            if ($op->tdr_id) {
                $tdr = Tdr::findOrFail($op->tdr_id);
                $reste = Argent::moins($tdr->montant, $this->credits->consommeSur('tdr_id', $tdr->id, $op->id));
                RegleMetier::si(Argent::superieur($decaisse, $reste), 'Montant du TDR '.$tdr->reference.' dépassé : il reste '.Argent::format($reste).' à décaisser.');
            }
        }
    }

    private function controlerFacture(Operation $op, Evenement $saisie): void
    {
        $facture = Facture::findOrFail($saisie->facture_id);
        RegleMetier::si($facture->marche_id !== $op->marche_id, 'La facture n\'appartient pas au marché de la dépense.');
        RegleMetier::si($facture->statut === 'annulee', 'La facture est annulée.');
        $deja = Argent::somme(CreditRepository::reservant(Evenement::where('facture_id', $facture->id)->where('ordre_phase', $saisie->ordre_phase)
            ->whereIn('operation_id', Operation::where('marche_id', $op->marche_id)->select('id')))->pluck('montant'));
        RegleMetier::si(Argent::superieur($deja, $facture->montant), 'La facture n° '.$facture->numero.' serait dépassée dans cette phase.');
    }

    /** Données de lancement ; le rattachement, la hiérarchie et la direction sont déduits de la ligne. */
    private function preparer(array $d): array
    {
        $ligne = LigneBudgetaire::with(['ptba', 'exercice'])->findOrFail($d['ligne_budgetaire_id']);
        $fournisseur = ! empty($d['fournisseur_id']) ? Fournisseur::findOrFail($d['fournisseur_id']) : null;
        RegleMetier::si($fournisseur && ! $fournisseur->actif, 'Ce fournisseur est inactif.');
        $enregistre = ! empty($d['beneficiaire_id']) ? Beneficiaire::findOrFail($d['beneficiaire_id']) : null;
        RegleMetier::si($enregistre && ! $enregistre->actif, 'Ce bénéficiaire est inactif.');
        RegleMetier::si($fournisseur && $enregistre, 'Choisissez un fournisseur ou un bénéficiaire enregistré, pas les deux.');
        $beneficiaire = $fournisseur?->raison_sociale ?? $enregistre?->nom ?? trim((string) ($d['beneficiaire'] ?? ''));
        // Facultatif pour une dépense du PTBA : il se complète ensuite dans « Modifier les informations ».
        RegleMetier::si($beneficiaire === '' && ! $ligne->ptba_id, 'Indiquez le fournisseur ou le bénéficiaire.');
        $beneficiaire = $beneficiaire ?: 'Non précisé';

        $activite = null;
        $pipParDefaut = ['inscrit' => false, 'rubrique' => null];
        if ($ligne->ptba_id && $ligne->ptba_element_id) {
            $noeuds = ElementVersion::with('element')->where('ptba_version_id', $ligne->ptba->version_en_vigueur_id)->get()->keyBy('ptba_element_id');
            for ($n = $noeuds->get($ligne->ptba_element_id); $n; $n = $noeuds->get($n->parent_element_id)) {
                if ($n->element->type === TypeElement::Activite->value) {
                    $activite = $n->ptba_element_id;
                    $pipParDefaut = ['inscrit' => $n->inscrit_pip, 'rubrique' => $n->rubrique_pip_id];
                }
            }
        }
        RegleMetier::si(! empty($d['tdr_id']) && ! empty($d['marche_id']), 'Rattachez la dépense à un TDR ou à un marché, pas aux deux.');
        $categorie = $ligne->ptba_id ? null : ($ligne->categorie_depense_id ?? $d['categorie_depense_id'] ?? null);
        RegleMetier::si(! $ligne->ptba_id && ! $categorie, 'Une dépense hors PTBA exige une catégorie.');
        $direction = $ligne->ptba?->direction_id ?? ($d['direction_id'] ?? null) ?: $ligne->direction_id;
        RegleMetier::si(! $direction, 'Indiquez la direction bénéficiaire.');
        $source = SourceFinancement::findOrFail($d['source_id']);
        // Sans précision, l'inscription au PIP suit l'activité, ou le projet PIP du PTBA.
        $inscrit = array_key_exists('inscrit_pip', $d) ? (bool) $d['inscrit_pip'] : $pipParDefaut['inscrit'] || (bool) $ligne->ptba?->projet_id;

        $champs = [
            'rattachement' => $ligne->ptba_id ? 'ptba' : 'hors_ptba',
            'exercice_id' => $ligne->exercice_id,
            'ligne_budgetaire_id' => $ligne->id,
            'source_id' => $source->id,
            'position_credit_id' => $this->credits->position($ligne->id, $source->id)->id,
            'ptba_id' => $ligne->ptba_id,
            'activite_element_id' => $activite,
            'direction_id' => (int) $direction,
            'categorie_depense_id' => $categorie,
            'inscrit_pip' => $inscrit,
            'rubrique_pip_id' => $inscrit ? (($d['rubrique_pip_id'] ?? null) ?: $pipParDefaut['rubrique']) : null,
            'fournisseur_id' => $fournisseur?->id,
            'beneficiaire_id' => $enregistre?->id,
            'beneficiaire' => $beneficiaire,
            'marche_id' => ($d['marche_id'] ?? null) ?: null,
            'tdr_id' => ($d['tdr_id'] ?? null) ?: null,
            'objet' => $d['objet'],
            'description' => $d['description'] ?? null,
        ];

        if ($champs['marche_id']) {
            $marche = Marche::findOrFail($champs['marche_id']);
            RegleMetier::si(! in_array($marche->statut, ['attribue', 'execution'], true), 'Le marché '.$marche->reference.' n\'est pas attribué ou en exécution.');
            RegleMetier::si($marche->fournisseur_id !== $champs['fournisseur_id'], 'Le fournisseur doit être le titulaire du marché '.$marche->reference.'.');
            RegleMetier::si($marche->activite_element_id !== null && $marche->activite_element_id !== $activite,
                'Le marché '.$marche->reference.' relève d\'une autre activité que la ligne budgétaire choisie.');
        }
        if ($champs['tdr_id']) {
            $tdr = Tdr::findOrFail($champs['tdr_id']);
            RegleMetier::si(! $tdr->estActif(), 'Le TDR '.$tdr->reference.' est annulé.');
            RegleMetier::si($tdr->ptba_id !== $champs['ptba_id'] || $tdr->activite_element_id !== $activite,
                'Le TDR '.$tdr->reference.' relève d\'une autre activité que la ligne budgétaire choisie.');
        }

        return $champs;
    }

    /** @param  list<int|string>  $sources  sources de la saisie en cours, en plus de celles de la dépense */
    private function verrouillerParents(Operation $op, array $sources = []): void
    {
        if ($op->ptba_id) {
            $ptba = Ptba::whereKey($op->ptba_id)->lockForUpdate()->first();
            if ($ptba?->projet_id) {
                Projet::whereKey($ptba->projet_id)->lockForUpdate()->first();
            }
        }
        LigneBudgetaire::whereKey($op->ligne_budgetaire_id)->lockForUpdate()->first();
        $sources = array_merge($sources, [$op->source_id], $op->exists ? Evenement::where('operation_id', $op->id)->distinct()->pluck('source_id')->all() : []);
        SourceFinancement::whereKey($sources)->orderBy('id')->lockForUpdate()->get();
        if ($op->marche_id) {
            Marche::whereKey($op->marche_id)->lockForUpdate()->first();
        }
        if ($op->tdr_id) {
            Tdr::whereKey($op->tdr_id)->lockForUpdate()->first();
        }
    }

    /** Verrouille les parents puis la dépense, et la relit. */
    public function verrouiller(Operation $operation, array $sources = []): Operation
    {
        $this->verrouillerParents(Operation::findOrFail($operation->id), $sources);

        return Operation::whereKey($operation->id)->lockForUpdate()->firstOrFail();
    }

    /** PTBA et exercice ouverts à la saisie. */
    private function exigerOuvert(Operation $op): void
    {
        if ($op->ptba_id) {
            $ptba = Ptba::findOrFail($op->ptba_id);
            RegleMetier::si($ptba->statut !== StatutPtba::EnCours, 'Le PTBA '.$ptba->code.' est « '.$ptba->statut->label().' » : aucune saisie n\'est possible.');
        }
        $exercice = Exercice::findOrFail($op->exercice_id);
        RegleMetier::si(! $exercice->estOuvert(), 'L\'exercice '.$exercice->annee.' n\'est pas ouvert.');
    }

    /** Une saisie qui attend sa validation prévient les validateurs de la direction. */
    private function prevenir(Evenement $ev, Operation $op): void
    {
        if ($ev->statut === 'en_attente') {
            app(NotificationsSaisies::class)->aValider($ev, $op);
        }
    }

    private function transaction(callable $traitement): mixed
    {
        return DB::transaction($traitement, 3);
    }
}
