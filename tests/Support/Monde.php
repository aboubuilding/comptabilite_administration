<?php

namespace Tests\Support;

use App\Enums\TypeElement;
use App\Models\AffectationRole;
use App\Models\CompteTresorerie;
use App\Models\Direction;
use App\Models\ElementVersion;
use App\Models\Exercice;
use App\Models\Fournisseur;
use App\Models\LigneBudgetaire;
use App\Models\Organisation;
use App\Models\Ptba;
use App\Models\Role;
use App\Models\SourceFinancement;
use App\Models\User;
use App\Services\Execution\DecaissementService;
use App\Services\Execution\EngagementService;
use App\Services\Execution\MandatementService;
use App\Services\Execution\MobilisationService;
use App\Services\OrganisationService;
use App\Services\PieceJointeService;
use App\Services\Ptba\PtbaService;
use App\Services\Ptba\StructurePtbaService;
use App\Support\Tenancy\Tenant;
use Illuminate\Http\UploadedFile;

/** Jeu de données minimal d'une organisation, construit par les services réels. */
class Monde
{
    public Organisation $org;

    /** @var array<string, User> super, admin, compta, directeur */
    public array $u = [];

    public Direction $direction;

    public Exercice $exercice;

    public array $sources = [];

    public Fournisseur $fournisseur;

    public CompteTresorerie $banque;

    private static int $compteur = 0;

    public static function creer(): self
    {
        $m = new self;
        $n = ++self::$compteur.'-'.bin2hex(random_bytes(3));
        $service = app(OrganisationService::class);
        $super = new User(['name' => 'Super', 'email' => "super$n@test.tg", 'password' => 'Secret@12345', 'actif' => true]);
        $super->est_super_admin = true;
        $super->save();
        $m->u['super'] = $super;
        $org = $service->inscrire(['nom' => "Org $n", 'sigle' => "O$n", 'admin_nom' => 'Admin', 'admin_email' => "admin$n@test.tg", 'password' => 'Secret@12345']);
        $service->approuver($org, $super);
        $m->org = $org->fresh();
        Tenant::definir($org->id);

        $m->u['admin'] = $m->org->adminPrincipal;
        $m->direction = Direction::create(['code' => 'D1', 'libelle' => 'Direction 1']);
        $m->u['compta'] = $m->utilisateur('compta'.$n, 'comptable');
        $m->u['directeur'] = $m->utilisateur('directeur'.$n, 'directeur');
        $m->exercice = Exercice::create(['annee' => (int) date('Y'), 'date_debut' => date('Y').'-01-01', 'date_fin' => date('Y').'-12-31', 'statut' => 'ouvert']);
        $m->sources['ETAT'] = SourceFinancement::where('code', 'ETAT')->first();
        foreach (['BM', 'UE', 'PNUD'] as $code) {
            $m->sources[$code] = SourceFinancement::create(['code' => $code, 'libelle' => $code, 'type' => 'bailleur']);
        }
        $m->fournisseur = Fournisseur::create(['code' => 'F1', 'raison_sociale' => 'Fournisseur 1', 'type' => 'entreprise', 'identifiant_fiscal' => "IFU$n"]);
        $m->banque = CompteTresorerie::create(['code' => 'BQ', 'libelle' => 'Banque', 'type' => 'banque']);

        return $m;
    }

    /** @param string $profil administrateur, directeur ou comptable */
    public function utilisateur(string $login, string $profil): User
    {
        $u = new User(['name' => $login, 'email' => "$login@test.tg", 'password' => 'Secret@12345', 'actif' => true]);
        $u->organisation_id = $this->org->id;
        $u->save();
        AffectationRole::create(['user_id' => $u->id, 'role_id' => Role::where('code', $profil)->value('id')]);

        return $u;
    }

    public function activer(): self
    {
        Tenant::definir($this->org->id);

        return $this;
    }

    public function jour(string $mmjj): string
    {
        // Dates toujours passées, dans l'exercice courant.
        $date = $this->exercice->annee.'-'.$mmjj;

        return $date > today()->toDateString() ? today()->toDateString() : $date;
    }

    /**
     * PTBA de l'exemple du cahier des charges : 100 000 000 = État 40 + BM 35 + UE 15 + PNUD 10 millions.
     * Composante C1 (enveloppe 100 M), activités A1 (60 M : État 25, BM 35) et A2 (40 M : État 15, UE 15, PNUD 10).
     * Chaque activité a sa ligne budgétaire, tenue par le système, au code de l'activité.
     */
    public function ptba(string $code = 'PTBA-1', string $enveloppe = '100000000'): Ptba
    {
        $this->activer();
        $service = app(PtbaService::class);
        $s = app(StructurePtbaService::class);
        $u = $this->u['compta'];
        $ptba = $service->creer(['exercice_id' => $this->exercice->id, 'direction_id' => $this->direction->id, 'responsable_id' => $u->id, 'code' => $code, 'intitule' => 'Renforcement des capacités institutionnelles'], $u);
        $v = $ptba->versionCourante();
        $composante = $s->ajouterElement($v, TypeElement::Composante, null, ['code' => 'C1', 'libelle' => 'Composante', 'budget' => $enveloppe], $u);
        $periode = ['responsable_id' => $u->id, 'date_debut' => $this->exercice->annee.'-01-01', 'date_fin' => $this->exercice->annee.'-12-31'];
        $a1 = $s->ajouterElement($v, TypeElement::Activite, $composante->ptba_element_id, ['code' => 'A1', 'libelle' => 'Activité 1'] + $periode, $u);
        $a2 = $s->ajouterElement($v, TypeElement::Activite, $composante->ptba_element_id, ['code' => 'A2', 'libelle' => 'Activité 2'] + $periode, $u);
        $id = fn (string $c) => $this->sources[$c]->id;
        $s->definirBudgetActivite($a1, '60000000', [$id('ETAT') => '25000000', $id('BM') => '35000000'], $u);
        $s->definirBudgetActivite($a2, '40000000', [$id('ETAT') => '15000000', $id('UE') => '15000000', $id('PNUD') => '10000000'], $u);
        $s->definirBudget($v, '100000000', [$id('ETAT') => '40000000', $id('BM') => '35000000', $id('UE') => '15000000', $id('PNUD') => '10000000'], $u);
        $s->enregistrerIndicateur($v, $a1->ptba_element_id, ['libelle' => 'Personnes formées', 'unite' => 'personnes', 'cible' => '100'], [3 => '50', 6 => '50'], $u);

        return $ptba->refresh();
    }

    /** PTBA sans composante ni budget, destinataire d'un import. */
    public function ptbaVide(string $code = 'P-VIDE'): Ptba
    {
        $this->activer();
        $u = $this->u['compta'];

        return app(PtbaService::class)->creer(['exercice_id' => $this->exercice->id, 'direction_id' => $this->direction->id, 'responsable_id' => $u->id, 'code' => $code, 'intitule' => 'PTBA à importer'], $u);
    }

    /** Version courante d'un PTBA. */
    public function noeud(Ptba $ptba, string $code): ElementVersion
    {
        return ElementVersion::with(['element', 'version'])->where('ptba_version_id', $ptba->version_en_vigueur_id)->where('code', $code)->firstOrFail();
    }

    /** Ligne budgétaire d'une activité (elle porte le code de l'activité). */
    public function ligne(Ptba $ptba, string $activite = 'A1'): LigneBudgetaire
    {
        return LigneBudgetaire::where('ptba_id', $ptba->id)->where('code', $activite)->firstOrFail();
    }

    public function engagement(Ptba $ptba, string $montant, array $extra = [])
    {
        $this->activer();

        return app(EngagementService::class)->creer($extra + ['ligne_budgetaire_id' => $this->ligne($ptba)->id, 'source_id' => $this->sources['ETAT']->id, 'montant' => $montant,
            'date_engagement' => $this->jour('02-01'), 'objet' => 'Achat', 'fournisseur_id' => $this->fournisseur->id], $this->u['compta'])->refresh();
    }

    /** Données de saisie d'un engagement existant, pour une correction. */
    public function saisieEngagement($e, array $changements = []): array
    {
        return $changements + $e->only(['ligne_budgetaire_id', 'source_id', 'montant', 'objet', 'fournisseur_id', 'marche_id', 'tdr_id'])
            + ['date_engagement' => $e->date_engagement->toDateString()];
    }

    public function mandat($engagement, string $montant, array $extra = [])
    {
        return app(MandatementService::class)->creer($engagement, $extra + ['montant' => $montant, 'date_mandat' => $this->jour('03-01'),
            'service_fait_le' => $this->jour('03-01'), 'service_fait_description' => 'Reçu conforme'], $this->u['compta'])->refresh();
    }

    public function mobiliser(string $source, string $montant, ?Ptba $ptba)
    {
        return app(MobilisationService::class)->creer(['source_id' => $this->sources[$source]->id, 'ptba_id' => $ptba?->id, 'exercice_id' => $this->exercice->id,
            'montant' => $montant, 'date_mobilisation' => $this->jour('01-15'), 'justificatif' => 'Avis'], $this->u['compta'])->refresh();
    }

    public function saisiePaiement(string $montant, ?string $transaction = null, array $extra = []): array
    {
        return $extra + ['montant' => $montant, 'date_paiement' => $this->jour('04-01'), 'mode_paiement' => 'virement',
            'compte_tresorerie_id' => $this->banque->id, 'reference_transaction' => $transaction ?? 'TX-'.bin2hex(random_bytes(6))];
    }

    public function paiement($mandat, string $montant, ?string $transaction = null, array $extra = [])
    {
        return app(DecaissementService::class)->creer($mandat, $this->saisiePaiement($montant, $transaction, $extra), $this->u['compta'])->refresh();
    }

    public function piece($objet, string $categorie, User $user): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'pj');
        file_put_contents($chemin, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        app(PieceJointeService::class)->ajouter($objet, new UploadedFile($chemin, 'piece.pdf', 'application/pdf', null, true), $categorie, $user);
    }
}
