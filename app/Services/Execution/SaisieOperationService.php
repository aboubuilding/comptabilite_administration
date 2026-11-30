<?php

namespace App\Services\Execution;

use App\Enums\StatutOperation;
use App\Enums\StatutPtba;
use App\Models\Exercice;
use App\Models\Ptba;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Audit\Journal;
use App\Support\Droits;
use App\Support\References;
use App\Support\RegleMetier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Cycle commun des saisies de la dépense : enregistrement idempotent, correction, annulation motivée.
 * Une saisie compte dès son enregistrement. Chaque écriture s'exécute dans une transaction : verrous des parents,
 * écriture, puis vérification des plafonds ; tout refus annule l'ensemble.
 * Ordre des verrous : PTBA → ligne → source → marché → TDR → engagement → mandat → décaissement.
 */
abstract class SaisieOperationService
{
    /** Module de permissions : engagements, mandatements, decaissements, mobilisations. */
    protected string $module;

    protected StatutOperation $statutEnregistre = StatutOperation::Valide;

    public function __construct(protected readonly CreditRepositoryInterface $credits) {}

    /** Verrouille les agrégats parents désignés par l'opération (enregistrée ou non). */
    abstract protected function verrouillerParents(Model $operation): void;

    /** Plafonds et cohérence ; l'opération elle-même est exclue des sommes. */
    abstract protected function controler(Model $operation): void;

    /** Refuse toute écriture sur un PTBA clôturé ou un exercice fermé. */
    protected function exigerOuvertPour(Model $operation): void {}

    /** Après correction : les saisies qui s'appuient sur l'opération restent cohérentes. */
    protected function verifierAval(Model $operation): void {}

    /** Refuse l'annulation si une saisie en aval existe. */
    protected function verifierAnnulation(Model $operation): void {}

    /** Plafonds à revérifier une fois l'opération annulée. */
    protected function apresAnnulation(Model $operation): void {}

    protected function permissionSaisie(): string
    {
        return $this->module.'.saisir';
    }

    protected function transaction(callable $traitement): mixed
    {
        return DB::transaction($traitement, 3);
    }

    /** Verrouille les parents puis l'opération, et la relit. */
    public function verrouiller(Model $operation): Model
    {
        $this->verrouillerParents($operation::findOrFail($operation->getKey()));

        return $operation::whereKey($operation->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Double soumission : un même jeton de formulaire ne crée qu'une opération. */
    protected function creerUneFois(string $classe, ?string $jeton, callable $creation): Model
    {
        if ($jeton && ($existant = $classe::where('jeton', $jeton)->first())) {
            return $existant;
        }
        try {
            return $this->transaction($creation);
        } catch (UniqueConstraintViolationException $e) {
            if ($jeton && ($existant = $classe::where('jeton', $jeton)->first())) {
                return $existant;
            }
            throw $e;
        }
    }

    /** À appeler dans la transaction de création. */
    protected function enregistrerSaisie(Model $operation, User $user, string $prefixe, int $annee): Model
    {
        // Les parents sont verrouillés avant l'insertion, sinon deux saisies simultanées s'interbloqueraient.
        $this->verrouillerParents($operation);
        $this->exigerOuvertPour($operation);
        // « soumis_le » est posé dès l'enregistrement : la base interdit alors toute suppression physique.
        $operation->forceFill([
            'reference' => References::suivante($prefixe, $annee), 'statut' => $this->statutEnregistre,
            'saisi_par' => $user->id, 'soumis_par' => $user->id, 'soumis_le' => now(), 'valide_le' => now(),
        ])->save();
        $this->controler($operation);

        return $operation;
    }

    /**
     * Correction d'une saisie non annulée. Les anciennes valeurs restent dans le journal d'audit.
     *
     * @param  callable(Model): array  $champs
     */
    protected function corriger(Model $operation, User $user, callable $champs): Model
    {
        return $this->transaction(function () use ($operation, $user, $champs) {
            $op = $this->verrouiller($operation);
            $this->exigerModifiable($op);
            Droits::exiger($user, $this->permissionSaisie(), $op->directionDossier());
            $this->exigerOuvertPour($op);
            $op->fill($champs($op));
            Droits::exiger($user, $this->permissionSaisie(), $op->directionDossier());
            $this->verrouillerParents($op);
            $this->exigerOuvertPour($op);
            $op->save();
            $this->controler($op);
            $this->verifierAval($op);

            return $op;
        });
    }

    public function annuler(Model $operation, User $user, string $motif): Model
    {
        return $this->transaction(function () use ($operation, $user, $motif) {
            $op = $this->verrouiller($operation);
            Droits::exiger($user, $this->module.'.annuler', $op->directionDossier());
            RegleMetier::si($op->statut === StatutOperation::Annule, 'Cette saisie est déjà annulée.');
            RegleMetier::si(mb_strlen(trim($motif)) < 5, 'Un motif d\'annulation (5 caractères au moins) est obligatoire.');
            $this->exigerOuvertPour($op);
            $this->verifierAnnulation($op);
            $op->forceFill(['statut' => StatutOperation::Annule, 'motif_annulation' => $motif, 'annule_par' => $user->id, 'annule_le' => now()])->save();
            $this->apresAnnulation($op);
            Journal::tracer('annulation', $op, null, null, $motif);

            return $op;
        });
    }

    protected function exigerModifiable(Model $operation): void
    {
        RegleMetier::si(! $operation->statut->modifiable(), 'Une saisie annulée ne se modifie plus.');
    }

    /** PTBA et exercice ouverts à la saisie. */
    protected function exigerOuvert(Exercice $exercice, ?Ptba $ptba): void
    {
        if ($ptba) {
            RegleMetier::si($ptba->statut !== StatutPtba::EnCours,
                'Le PTBA '.$ptba->code.' est « '.$ptba->statut->label().' » : aucune saisie n\'est possible.');
        }
        RegleMetier::si(! $exercice->estOuvert(), 'L\'exercice '.$exercice->annee.' n\'est pas ouvert.');
    }

    protected function verrouillerSource(int $sourceId): SourceFinancement
    {
        return SourceFinancement::whereKey($sourceId)->lockForUpdate()->firstOrFail();
    }
}
