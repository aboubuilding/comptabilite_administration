<?php

namespace App\Services\Execution;

use App\Models\Exercice;
use App\Models\Mobilisation;
use App\Models\Ptba;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Database\Eloquent\Model;

/** Financements effectivement reçus. Ils informent les rapports et ne bloquent aucun paiement. */
class MobilisationService extends SaisieOperationService
{
    protected string $module = 'mobilisations';

    private function preparer(array $d): array
    {
        $source = SourceFinancement::findOrFail($d['source_id']);
        $ptba = ! empty($d['ptba_id']) ? Ptba::findOrFail($d['ptba_id']) : null;
        $exercice = $ptba ? $ptba->exercice : Exercice::findOrFail($d['exercice_id']);
        $montant = Argent::normaliser($d['montant']);
        RegleMetier::si($montant === null || ! Argent::positif($montant), 'Le montant doit être un nombre positif.');

        return [
            'source_id' => $source->id, 'exercice_id' => $exercice->id, 'ptba_id' => $ptba?->id,
            'date_mobilisation' => $d['date_mobilisation'], 'montant' => $montant, 'justificatif' => $d['justificatif'] ?? null,
        ];
    }

    public function creer(array $d, User $user): Mobilisation
    {
        return $this->creerUneFois(Mobilisation::class, $d['jeton'] ?? null, function () use ($d, $user) {
            $mobilisation = new Mobilisation($this->preparer($d) + ['jeton' => $d['jeton'] ?? null]);
            Droits::exiger($user, 'mobilisations.saisir', $mobilisation->directionDossier());

            return $this->enregistrerSaisie($mobilisation, $user, 'MOB', (int) Exercice::findOrFail($mobilisation->exercice_id)->annee);
        });
    }

    public function modifier(Mobilisation $mobilisation, array $d, User $user): Mobilisation
    {
        return $this->corriger($mobilisation, $user, fn () => $this->preparer($d));
    }

    protected function verrouillerParents(Model $operation): void
    {
        if ($operation->ptba_id) {
            Ptba::whereKey($operation->ptba_id)->lockForUpdate()->first();
        }
        $this->verrouillerSource($operation->source_id);
    }

    protected function controler(Model $operation): void
    {
        RegleMetier::si($operation->date_mobilisation->isFuture(), 'La date de mobilisation ne peut pas être future.');
    }
}
