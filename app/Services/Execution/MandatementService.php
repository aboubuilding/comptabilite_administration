<?php

namespace App\Services\Execution;

use App\Enums\StatutOperation;
use App\Models\Decaissement;
use App\Models\Engagement;
use App\Models\Facture;
use App\Models\Mandatement;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Database\Eloquent\Model;

class MandatementService extends SaisieOperationService
{
    protected string $module = 'mandatements';

    public function __construct(CreditRepositoryInterface $credits, private readonly EngagementService $engagements)
    {
        parent::__construct($credits);
    }

    private function preparer(array $d, Engagement $engagement): array
    {
        $montant = Argent::normaliser($d['montant']);
        RegleMetier::si($montant === null || ! Argent::positif($montant), 'Le montant doit être un nombre positif.');
        RegleMetier::si(blank($d['service_fait_le'] ?? null) || blank($d['service_fait_description'] ?? null), 'Le service fait (date et description) est obligatoire.');

        return [
            'montant' => $montant,
            'date_mandat' => $d['date_mandat'],
            'beneficiaire' => ($d['beneficiaire'] ?? null) ?: $engagement->beneficiaire,
            'facture_id' => ($d['facture_id'] ?? null) ?: null,
            'service_fait_le' => $d['service_fait_le'],
            'service_fait_description' => $d['service_fait_description'],
            'observations' => $d['observations'] ?? null,
        ];
    }

    public function creer(Engagement $engagement, array $d, User $user): Mandatement
    {
        return $this->creerUneFois(Mandatement::class, $d['jeton'] ?? null, function () use ($engagement, $d, $user) {
            Droits::exiger($user, 'mandatements.saisir', $engagement->direction_id);
            $mandat = new Mandatement($this->preparer($d, $engagement) + [
                'engagement_id' => $engagement->id, 'service_fait_atteste_par' => $user->id,
                'responsable_id' => $user->id, 'jeton' => $d['jeton'] ?? null,
            ]);

            return $this->enregistrerSaisie($mandat, $user, 'MDT', (int) substr($d['date_mandat'], 0, 4));
        });
    }

    public function modifier(Mandatement $mandat, array $d, User $user): Mandatement
    {
        return $this->corriger($mandat, $user, fn (Mandatement $m) => $this->preparer($d, $m->engagement()->first()) + ['service_fait_atteste_par' => $user->id]);
    }

    protected function verrouillerParents(Model $operation): void
    {
        $this->engagements->verrouiller(Engagement::findOrFail($operation->engagement_id));
        if ($operation->facture_id) {
            Facture::whereKey($operation->facture_id)->lockForUpdate()->first();
        }
    }

    protected function exigerOuvertPour(Model $operation): void
    {
        $e = Engagement::findOrFail($operation->engagement_id);
        $this->exigerOuvert($e->exercice()->first(), $e->ptba()->first());
    }

    protected function controler(Model $operation): void
    {
        /** @var Mandatement $operation */
        $e = $operation->engagement()->first();
        RegleMetier::si($e->statut !== StatutOperation::Valide, 'L\'engagement est annulé : il ne peut plus être mandaté.');
        RegleMetier::si($operation->date_mandat->lt($e->date_engagement) || $operation->date_mandat->isFuture(), 'La date du mandat doit être comprise entre la date de l\'engagement et aujourd\'hui.');
        RegleMetier::si($operation->service_fait_le->gt($operation->date_mandat), 'Le service fait ne peut pas être postérieur au mandat.');

        $reste = Argent::moins($e->montant, $this->credits->degage($e->id), $this->credits->mandate($e->id, $operation->id));
        RegleMetier::si(Argent::superieur($operation->montant, $reste), 'Montant supérieur au reste à mandater ('.Argent::format($reste).').');

        if ($operation->facture_id) {
            $facture = Facture::findOrFail($operation->facture_id);
            RegleMetier::si($facture->marche_id !== $e->marche_id, 'La facture n\'appartient pas au marché de l\'engagement.');
            RegleMetier::si($facture->statut === 'annulee', 'La facture est annulée.');
            $deja = Argent::somme(Mandatement::where('facture_id', $facture->id)->whereIn('statut', StatutOperation::ACTIFS)->where('id', '!=', $operation->id)->pluck('montant'));
            RegleMetier::si(Argent::superieur(Argent::plus($deja, $operation->montant), $facture->montant), 'La facture n° '.$facture->numero.' serait mandatée au-delà de son montant.');
        }
    }

    protected function verifierAval(Model $operation): void
    {
        $paye = $this->credits->paye($operation->id);
        RegleMetier::si(Argent::superieur($paye, $operation->montant), 'Le mandat ne peut pas descendre sous le montant déjà payé ('.Argent::format($paye).').');
        $premier = Decaissement::where('mandatement_id', $operation->id)->whereIn('statut', StatutOperation::ACTIFS)->min('date_paiement');
        RegleMetier::si($premier !== null && $operation->date_mandat->toDateString() > substr($premier, 0, 10), 'La date du mandat ne peut pas suivre celle d\'un paiement enregistré.');
    }

    protected function verifierAnnulation(Model $operation): void
    {
        RegleMetier::si(Argent::positif($this->credits->paye($operation->id)), 'Annulation impossible : un paiement s\'appuie sur ce mandat. Annulez-le d\'abord.');
    }

    public function situation(Mandatement $m): array
    {
        $paye = $this->credits->paye($m->id);

        return [
            'montant' => $m->montant,
            'paye' => $paye,
            'reste_a_payer' => $m->statut === StatutOperation::Valide ? Argent::moins($m->montant, $paye) : '0.00',
        ];
    }
}
