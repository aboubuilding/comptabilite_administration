<?php

namespace App\Services\Execution;

use App\Enums\StatutOperation;
use App\Models\CompteTresorerie;
use App\Models\Decaissement;
use App\Models\Engagement;
use App\Models\Mandatement;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Database\Eloquent\Model;

/** Paiements : décaissés dès leur enregistrement, dans la limite du mandat. */
class DecaissementService extends SaisieOperationService
{
    protected string $module = 'decaissements';

    protected StatutOperation $statutEnregistre = StatutOperation::Confirme;

    public function __construct(CreditRepositoryInterface $credits, private readonly EngagementService $engagements)
    {
        parent::__construct($credits);
    }

    private function preparer(array $d, Mandatement $mandat): array
    {
        $montant = Argent::normaliser($d['montant']);
        RegleMetier::si($montant === null || ! Argent::positif($montant), 'Le montant doit être un nombre positif.');
        $compte = CompteTresorerie::findOrFail($d['compte_tresorerie_id']);
        RegleMetier::si(! $compte->actif, 'Ce compte de trésorerie est inactif.');
        RegleMetier::si($d['mode_paiement'] === 'especes' xor $compte->type === 'caisse', 'Un paiement en espèces se fait par une caisse, les autres modes par un compte bancaire.');

        return [
            'montant' => $montant,
            'date_paiement' => $d['date_paiement'],
            'mode_paiement' => $d['mode_paiement'],
            'compte_tresorerie_id' => $compte->id,
            'beneficiaire' => ($d['beneficiaire'] ?? null) ?: $mandat->beneficiaire,
            'reference_transaction' => trim((string) ($d['reference_transaction'] ?? '')) ?: null,
        ];
    }

    private function exigerTransactionLibre(?string $transaction, int $compteId, ?int $sauf = null): void
    {
        if ($transaction === null) {
            return;
        }
        RegleMetier::si(Decaissement::where('compte_tresorerie_id', $compteId)->where('reference_transaction', $transaction)
            ->where('statut', '!=', 'annule')->when($sauf, fn ($q) => $q->where('id', '!=', $sauf))->exists(),
            'La référence de transaction « '.$transaction.' » est déjà utilisée sur ce compte.');
    }

    public function creer(Mandatement $mandat, array $d, User $user): Decaissement
    {
        return $this->creerUneFois(Decaissement::class, $d['jeton'] ?? null, function () use ($mandat, $d, $user) {
            Droits::exiger($user, 'decaissements.saisir', $mandat->directionDossier());
            $champs = $this->preparer($d, $mandat);
            $this->exigerTransactionLibre($champs['reference_transaction'], $champs['compte_tresorerie_id']);
            $paiement = new Decaissement($champs + ['mandatement_id' => $mandat->id, 'responsable_id' => $user->id, 'jeton' => $d['jeton'] ?? null]);

            return $this->enregistrerSaisie($paiement, $user, 'PAI', (int) substr($champs['date_paiement'], 0, 4));
        });
    }

    public function modifier(Decaissement $paiement, array $d, User $user): Decaissement
    {
        return $this->corriger($paiement, $user, function (Decaissement $p) use ($d) {
            $champs = $this->preparer($d, $p->mandatement()->first());
            $this->exigerTransactionLibre($champs['reference_transaction'], $champs['compte_tresorerie_id'], $p->id);

            return $champs;
        });
    }

    protected function verrouillerParents(Model $operation): void
    {
        $mandat = Mandatement::findOrFail($operation->mandatement_id);
        $this->engagements->verrouiller(Engagement::findOrFail($mandat->engagement_id));
        Mandatement::whereKey($mandat->id)->lockForUpdate()->first();
    }

    protected function exigerOuvertPour(Model $operation): void
    {
        $e = Mandatement::findOrFail($operation->mandatement_id)->engagement()->first();
        $this->exigerOuvert($e->exercice()->first(), $e->ptba()->first());
    }

    protected function controler(Model $operation): void
    {
        /** @var Decaissement $operation */
        $mandat = $operation->mandatement()->first();
        RegleMetier::si($mandat->statut !== StatutOperation::Valide, 'Le mandat est annulé : il ne peut plus être payé.');
        RegleMetier::si($operation->date_paiement->lt($mandat->date_mandat) || $operation->date_paiement->isFuture(), 'La date de paiement doit être comprise entre la date du mandat et aujourd\'hui.');
        RegleMetier::si($operation->mode_paiement !== 'especes' && ! $operation->reference_transaction, 'La référence de la transaction (virement, chèque, mobile money) est obligatoire.');
        $this->exigerTransactionLibre($operation->reference_transaction, $operation->compte_tresorerie_id, $operation->id);

        $reste = Argent::moins($mandat->montant, $this->credits->paye($mandat->id, $operation->id));
        RegleMetier::si(Argent::superieur($operation->montant, $reste), 'Montant supérieur au reste à payer du mandat ('.Argent::format($reste).').');
    }
}
