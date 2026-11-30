<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TDR (termes de référence) et marchés : éléments d'exécution d'une activité de PTBA.
 * Migration additive : aucune donnée existante n'est supprimée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tdrs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->string('reference', 40);
            $t->foreignId('ptba_id')->constrained('ptbas')->restrictOnDelete();
            $t->foreignId('activite_element_id')->constrained('ptba_elements')->restrictOnDelete();
            $t->string('titre');
            $t->date('date_debut')->nullable();
            $t->date('date_fin')->nullable();
            $t->decimal('montant', 18, 2);
            $t->foreignId('responsable_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->text('contexte')->nullable();
            $t->text('objectifs')->nullable();
            $t->text('resultats_attendus')->nullable();
            $t->text('methodologie')->nullable();
            $t->string('statut', 20)->default('actif'); // actif, annule
            $t->string('motif_annulation')->nullable();
            $t->foreignId('annule_par')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('annule_le')->nullable();
            $t->foreignId('cree_par')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['organisation_id', 'reference']);
            $t->unique(['organisation_id', 'id']);
            $t->index(['organisation_id', 'ptba_id', 'activite_element_id'], 'tdrs_activite_index');
        });
        DB::statement('ALTER TABLE tdrs ADD CONSTRAINT tdrs_montant_ck CHECK (montant > 0)');

        Schema::table('engagements', function (Blueprint $t) {
            $t->foreignId('tdr_id')->nullable()->after('marche_id')->constrained('tdrs')->restrictOnDelete();
            $t->foreign(['organisation_id', 'tdr_id'], 'engagements_org_tdr_fk')->references(['organisation_id', 'id'])->on('tdrs');
        });

        Schema::table('marches', function (Blueprint $t) {
            $t->foreignId('activite_element_id')->nullable()->after('ligne_budgetaire_id')->constrained('ptba_elements')->restrictOnDelete();
        });

        $this->rattacherLesMarches();
        $this->ouvrirLesDroits();
        $this->simplifierLaHierarchie();
    }

    /** PTBA → composantes → activités : les autres niveaux jamais utilisés par une organisation sont désactivés. */
    private function simplifierLaHierarchie(): void
    {
        foreach (DB::table('niveaux_hierarchie')->whereNotIn('type', ['composante', 'activite'])->get() as $n) {
            $utilise = DB::table('ptba_elements')->where('organisation_id', $n->organisation_id)->where('type', $n->type)->exists();
            if (! $utilise) {
                DB::table('niveaux_hierarchie')->where('id', $n->id)->update(['actif' => false, 'obligatoire' => false]);
            }
        }
    }

    /** Marchés existants : activité déduite de leur ligne budgétaire dans la version en vigueur. */
    private function rattacherLesMarches(): void
    {
        $marches = DB::table('marches as m')->join('lignes_budgetaires as l', 'l.id', '=', 'm.ligne_budgetaire_id')
            ->join('ptbas as p', 'p.id', '=', 'l.ptba_id')->whereNotNull('l.ptba_element_id')->whereNotNull('p.version_en_vigueur_id')
            ->get(['m.id', 'l.ptba_element_id', 'p.version_en_vigueur_id']);
        foreach ($marches as $m) {
            $element = $m->ptba_element_id;
            while ($element) {
                $noeud = DB::table('ptba_element_versions as v')->join('ptba_elements as e', 'e.id', '=', 'v.ptba_element_id')
                    ->where('v.ptba_version_id', $m->version_en_vigueur_id)->where('v.ptba_element_id', $element)->first(['v.parent_element_id', 'e.type']);
                if (! $noeud) {
                    break;
                }
                if ($noeud->type === 'activite') {
                    DB::table('marches')->where('id', $m->id)->update(['activite_element_id' => $element]);
                    break;
                }
                $element = $noeud->parent_element_id;
            }
        }
    }

    /**
     * Organisations existantes : droits « tdr.* » ajoutés aux profils de départ et saisie des PTBA accordée
     * au profil Administrateur (demande du 29/11/2026). Les rôles créés par une organisation ne changent pas.
     */
    private function ouvrirLesDroits(): void
    {
        $ajouts = [
            'tdr.consulter' => ['administrateur', 'responsable_direction', 'responsable_service', 'responsable_ptba', 'agent_planification', 'responsable_financier',
                'responsable_engagement', 'responsable_mandatement', 'responsable_decaissement', 'controleur', 'directeur', 'ordonnateur', 'auditeur'],
            'tdr.gerer' => ['responsable_direction', 'responsable_service', 'responsable_ptba', 'agent_planification', 'responsable_engagement'],
            'ptba.saisir' => ['administrateur'],
        ];
        foreach ($ajouts as $permission => $codes) {
            foreach (DB::table('roles')->whereIn('code', $codes)->pluck('id') as $role) {
                DB::table('role_permission')->insertOrIgnore(['role_id' => $role, 'permission' => $permission]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('engagements', function (Blueprint $t) {
            $t->dropForeign('engagements_org_tdr_fk');
            $t->dropConstrainedForeignId('tdr_id');
        });
        Schema::table('marches', fn (Blueprint $t) => $t->dropConstrainedForeignId('activite_element_id'));
        Schema::dropIfExists('tdrs');
    }
};
