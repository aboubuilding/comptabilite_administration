<?php

namespace App\Services\Execution;

use App\Enums\StatutOperation;
use App\Models\Degagement;
use App\Models\Engagement;
use App\Models\User;
use App\Repositories\Interfaces\CreditRepositoryInterface;
use App\Support\Argent;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Database\Eloquent\Model;

/** Dégagement : libère le reliquat d'un engagement, jamais sous le mandaté. */
class DegagementService extends SaisieOperationService
{
    protected string $module = 'engagements';

    public function __construct(CreditRepositoryInterface $credits, private readonly EngagementService $engagements)
    {
        parent::__construct($credits);
    }

    public function creer(Engagement $engagement, array $d, User $user): Degagement
    {
        return $this->creerUneFois(Degagement::class, $d['jeton'] ?? null, function () use ($engagement, $d, $user) {
            Droits::exiger($user, 'engagements.saisir', $engagement->direction_id);
            $montant = Argent::normaliser($d['montant']);
            RegleMetier::si($montant === null || ! Argent::positif($montant), 'Le montant doit être un nombre positif.');
            $degagement = new Degagement(['engagement_id' => $engagement->id, 'montant' => $montant, 'motif' => $d['motif'], 'jeton' => $d['jeton'] ?? null]);

            return $this->enregistrerSaisie($degagement, $user, 'DEG', (int) date('Y'));
        });
    }

    protected function verrouillerParents(Model $operation): void
    {
        $this->engagements->verrouiller(Engagement::findOrFail($operation->engagement_id));
    }

    protected function exigerOuvertPour(Model $operation): void
    {
        $e = Engagement::findOrFail($operation->engagement_id);
        $this->exigerOuvert($e->exercice()->first(), $e->ptba()->first());
    }

    protected function controler(Model $operation): void
    {
        $e = $operation->engagement()->first();
        RegleMetier::si($e->statut !== StatutOperation::Valide, 'Un engagement annulé ne se dégage pas.');
        $libre = Argent::moins($e->montant, $this->credits->degage($e->id, StatutOperation::ACTIFS, $operation->id), $this->credits->mandate($e->id));
        RegleMetier::si(Argent::superieur($operation->montant, $libre), 'Le dégagement dépasse le reliquat non mandaté ('.Argent::format($libre).').');
    }

    /** Annuler un dégagement ré-engage les crédits : tous les plafonds de l'engagement sont revérifiés. */
    protected function apresAnnulation(Model $operation): void
    {
        $this->engagements->exigerPlafonds($operation->engagement()->first());
    }
}
