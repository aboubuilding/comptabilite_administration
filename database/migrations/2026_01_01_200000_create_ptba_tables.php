<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $org = function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
        };
        $ref = fn (Blueprint $t, string $col, string $table, bool $nul = false) => $nul
            ? $t->foreignId($col)->nullable()->constrained($table)->restrictOnDelete()
            : $t->foreignId($col)->constrained($table)->restrictOnDelete();

        Schema::create('bailleurs', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('sigle', 30);
            $t->string('nom');
            $t->string('type_partenaire', 30);
            $t->string('adresse')->nullable();
            $t->string('telephone', 50)->nullable();
            $t->string('email')->nullable();
            $t->string('contact')->nullable();
            $t->text('informations')->nullable();
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'sigle']);
        });

        Schema::create('sources_financement', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $t->string('code', 30);
            $t->string('libelle');
            $t->string('type', 20); // etat, bailleur, ptf, autre
            $ref($t, 'bailleur_id', 'bailleurs', true);
            $t->boolean('controle_mobilisation')->default(true);
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
            $t->unique(['organisation_id', 'id']);
        });

        Schema::create('categories_depenses', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('code', 30);
            $t->string('libelle');
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
        });

        Schema::create('rubriques_pip', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('code', 30);
            $t->string('libelle');
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
        });

        Schema::create('niveaux_hierarchie', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('type', 30);
            $t->string('libelle');
            $t->unsignedTinyInteger('ordre');
            $t->boolean('actif')->default(true);
            $t->boolean('obligatoire')->default(false);
            $t->timestamps();
            $t->unique(['organisation_id', 'type']);
        });

        Schema::create('ptbas', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'exercice_id', 'exercices_budgetaires');
            $ref($t, 'direction_id', 'directions');
            $ref($t, 'responsable_id', 'users');
            $t->string('code', 40);
            $t->string('intitule');
            $t->date('date_debut');
            $t->date('date_fin');
            $t->string('statut', 20)->default('brouillon');
            $t->boolean('financement_partiel_autorise')->default(false);
            $t->unsignedBigInteger('version_en_vigueur_id')->nullable();
            $t->date('derogation_jusquau')->nullable();
            $t->string('derogation_motif')->nullable();
            $ref($t, 'cree_par', 'users', true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
            $t->unique(['organisation_id', 'id']);
            $t->index(['organisation_id', 'exercice_id', 'direction_id']);
        });

        Schema::create('ptba_versions', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_id', 'ptbas');
            $t->unsignedSmallInteger('numero');
            $t->string('type', 30)->default('initiale');
            $t->string('statut', 20)->default('preparation');
            $t->decimal('budget_total', 18, 2)->default(0);
            $t->text('motif')->nullable();
            $ref($t, 'saisi_par', 'users', true);
            $ref($t, 'soumis_par', 'users', true);
            $t->timestamp('soumis_le')->nullable();
            $t->timestamp('valide_le')->nullable();
            $t->timestamps();
            $t->unique(['ptba_id', 'numero']);
        });
        // Une seule version ouverte (en préparation, soumise ou rejetée) par PTBA.
        DB::statement("ALTER TABLE ptba_versions ADD COLUMN ouverte_pour BIGINT UNSIGNED GENERATED ALWAYS AS (IF(statut IN ('preparation','soumise','rejetee'), ptba_id, NULL)) VIRTUAL, ADD UNIQUE KEY ptba_versions_ouverte_unique (ouverte_pour)");

        Schema::create('ptba_elements', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_id', 'ptbas');
            $t->string('type', 30);
            $t->timestamps();
            $t->index(['ptba_id', 'type']);
        });

        Schema::create('ptba_element_versions', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_version_id', 'ptba_versions');
            $ref($t, 'ptba_element_id', 'ptba_elements');
            $ref($t, 'parent_element_id', 'ptba_elements', true);
            $t->string('code', 40);
            $t->string('libelle');
            $t->unsignedSmallInteger('ordre')->default(0);
            // Détails propres aux activités
            $t->text('description')->nullable();
            $t->text('resultat_attendu')->nullable();
            $t->string('situation_reference')->nullable();
            $t->string('unite_mesure', 60)->nullable();
            $t->decimal('cible_annuelle', 18, 2)->nullable();
            $t->date('date_debut')->nullable();
            $t->date('date_fin')->nullable();
            $ref($t, 'responsable_id', 'users', true);
            $t->string('statut_execution', 20)->default('non_demarree');
            $t->boolean('sans_cout')->default(false);
            $t->boolean('non_planifiee')->default(false);
            $t->boolean('inscrit_pip')->default(false);
            $ref($t, 'rubrique_pip_id', 'rubriques_pip', true);
            $t->timestamps();
            $t->unique(['ptba_version_id', 'ptba_element_id']);
            $t->unique(['ptba_version_id', 'code']);
        });

        Schema::create('lignes_budgetaires', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'exercice_id', 'exercices_budgetaires');
            $ref($t, 'ptba_id', 'ptbas', true);
            $ref($t, 'ptba_element_id', 'ptba_elements', true);
            $t->string('code', 40);
            $t->string('libelle');
            // Lignes hors PTBA (D4)
            $ref($t, 'categorie_depense_id', 'categories_depenses', true);
            $ref($t, 'direction_id', 'directions', true);
            $t->string('statut', 20)->default('active'); // hors PTBA : brouillon, soumise, validee
            $t->json('credits_proposes')->nullable();
            $ref($t, 'saisi_par', 'users', true);
            $t->timestamps();
            $t->unique(['organisation_id', 'id']);
            $t->index(['organisation_id', 'exercice_id', 'ptba_id']);
        });
        DB::statement('ALTER TABLE lignes_budgetaires ADD COLUMN portee BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(ptba_id, 0)) VIRTUAL, ADD UNIQUE KEY lignes_code_unique (organisation_id, exercice_id, portee, code)');

        // Coût prévu d'une ligne dans une version (supérieur aux crédits en cas de financement partiel).
        Schema::create('ligne_couts', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_version_id', 'ptba_versions');
            $ref($t, 'ligne_budgetaire_id', 'lignes_budgetaires');
            $t->decimal('cout_prevu', 18, 2);
            $t->timestamps();
            $t->unique(['ptba_version_id', 'ligne_budgetaire_id']);
        });
        DB::statement('ALTER TABLE ligne_couts ADD CONSTRAINT ligne_couts_ck CHECK (cout_prevu >= 0)');

        Schema::create('ptba_financements', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_version_id', 'ptba_versions');
            $ref($t, 'source_id', 'sources_financement');
            $t->decimal('montant', 18, 2);
            $t->timestamps();
            $t->unique(['ptba_version_id', 'source_id']);
        });
        DB::statement('ALTER TABLE ptba_financements ADD CONSTRAINT ptba_financements_ck CHECK (montant >= 0)');

        Schema::create('credits', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_version_id', 'ptba_versions', true);
            $ref($t, 'ligne_budgetaire_id', 'lignes_budgetaires');
            $ref($t, 'source_id', 'sources_financement');
            $t->decimal('montant', 18, 2);
            $t->timestamps();
            $t->foreign(['organisation_id', 'ligne_budgetaire_id'], 'credits_org_ligne_fk')->references(['organisation_id', 'id'])->on('lignes_budgetaires');
            $t->foreign(['organisation_id', 'source_id'], 'credits_org_source_fk')->references(['organisation_id', 'id'])->on('sources_financement');
        });
        DB::statement('ALTER TABLE credits ADD CONSTRAINT credits_ck CHECK (montant >= 0)');
        DB::statement('ALTER TABLE credits ADD COLUMN version_cle BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(ptba_version_id, 0)) VIRTUAL, ADD UNIQUE KEY credits_unique (version_cle, ligne_budgetaire_id, source_id)');

        // Ancre de verrouillage d'un couple ligne × source : aucun montant stocké.
        Schema::create('positions_credit', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ligne_budgetaire_id', 'lignes_budgetaires');
            $ref($t, 'source_id', 'sources_financement');
            $t->timestamps();
            $t->unique(['ligne_budgetaire_id', 'source_id']);
            $t->unique(['organisation_id', 'id']);
        });

        Schema::create('indicateurs', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_id', 'ptbas');
            $ref($t, 'ptba_element_id', 'ptba_elements');
            $t->string('libelle');
            $t->string('unite', 60);
            $t->decimal('poids', 8, 2)->default(1);
            $t->timestamps();
        });

        Schema::create('indicateur_cibles', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_version_id', 'ptba_versions');
            $ref($t, 'indicateur_id', 'indicateurs');
            $t->decimal('valeur_reference', 18, 2)->default(0);
            $t->decimal('cible', 18, 2);
            $t->timestamps();
            $t->unique(['ptba_version_id', 'indicateur_id']);
        });

        // Programmation mensuelle ; trimestres, semestres et année en sont les sommes.
        Schema::create('programmations', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'ptba_version_id', 'ptba_versions');
            $ref($t, 'indicateur_id', 'indicateurs');
            $t->unsignedTinyInteger('mois');
            $t->decimal('quantite', 18, 2);
            $t->timestamps();
            $t->unique(['ptba_version_id', 'indicateur_id', 'mois'], 'programmations_unique');
        });

        Schema::create('realisations', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'indicateur_id', 'indicateurs');
            $t->decimal('quantite', 18, 2);
            $t->date('date_effective');
            $t->text('commentaire')->nullable();
            $ref($t, 'saisi_par', 'users');
            $t->timestamp('annule_le')->nullable();
            $t->string('motif_annulation')->nullable();
            $t->timestamps();
        });

        Schema::create('mobilisations', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $t->string('reference', 40);
            $ref($t, 'source_id', 'sources_financement');
            $ref($t, 'exercice_id', 'exercices_budgetaires');
            $ref($t, 'ptba_id', 'ptbas', true);
            $t->date('date_mobilisation');
            $t->decimal('montant', 18, 2);
            $t->string('justificatif')->nullable();
            $t->string('statut', 20)->default('brouillon');
            $ref($t, 'saisi_par', 'users');
            $ref($t, 'soumis_par', 'users', true);
            $t->timestamp('soumis_le')->nullable();
            $t->timestamp('valide_le')->nullable();
            $t->string('motif_rejet')->nullable();
            $t->string('motif_annulation')->nullable();
            $ref($t, 'annule_par', 'users', true);
            $t->timestamp('annule_le')->nullable();
            $t->string('jeton', 64)->nullable();
            $t->timestamps();
            $t->unique(['organisation_id', 'reference']);
            $t->unique(['organisation_id', 'jeton']);
            $t->index(['organisation_id', 'exercice_id', 'source_id', 'ptba_id'], 'mobilisations_portee_index');
        });
        DB::statement('ALTER TABLE mobilisations ADD CONSTRAINT mobilisations_ck CHECK (montant > 0)');

        Schema::create('workflows', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('type_document', 40);
            $t->string('libelle');
            $t->timestamps();
            $t->unique(['organisation_id', 'type_document']);
        });

        Schema::create('workflow_etapes', function (Blueprint $t) use ($org) {
            $org($t);
            $t->foreignId('workflow_id')->constrained('workflows')->cascadeOnDelete();
            $t->unsignedTinyInteger('ordre');
            $t->string('libelle');
            $t->string('permission', 80);
            $t->decimal('seuil_min', 18, 2)->nullable();
            $t->boolean('retour_precedent')->default(false);
            $t->timestamps();
        });

        Schema::create('workflow_instances', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $t->string('document_type', 40);
            $t->unsignedBigInteger('document_id');
            $t->string('type_document', 40);
            $t->string('statut', 20)->default('en_cours');
            $t->decimal('montant', 18, 2)->nullable();
            $ref($t, 'direction_id', 'directions', true);
            $ref($t, 'soumis_par', 'users');
            $t->timestamp('soumis_le');
            $t->timestamp('termine_le')->nullable();
            $t->timestamps();
            $t->index(['organisation_id', 'document_type', 'document_id'], 'instances_document_index');
            $t->index(['organisation_id', 'statut']);
        });

        // Copie figée du circuit à la soumission : le reconfigurer ne touche pas les dossiers en cours.
        Schema::create('workflow_instance_etapes', function (Blueprint $t) use ($org) {
            $org($t);
            $t->foreignId('workflow_instance_id')->constrained('workflow_instances')->restrictOnDelete();
            $t->unsignedTinyInteger('ordre');
            $t->string('libelle');
            $t->string('permission', 80);
            $t->boolean('retour_precedent')->default(false);
            $t->string('statut', 20)->default('a_venir');
            $t->unsignedBigInteger('traite_par')->nullable();
            $t->timestamp('recu_le')->nullable();
            $t->timestamp('traite_le')->nullable();
            $t->text('commentaire')->nullable();
            $t->timestamps();
            $t->unique(['workflow_instance_id', 'ordre']);
        });

        // Historique des décisions (jamais modifié).
        Schema::create('workflow_validations', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $t->foreignId('workflow_instance_id')->constrained('workflow_instances')->restrictOnDelete();
            $t->foreignId('workflow_instance_etape_id')->nullable()->constrained('workflow_instance_etapes')->restrictOnDelete();
            $ref($t, 'user_id', 'users');
            $t->string('decision', 20);
            $t->text('commentaire')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['workflow_validations', 'workflow_instance_etapes', 'workflow_instances', 'workflow_etapes', 'workflows', 'mobilisations',
            'realisations', 'programmations', 'indicateur_cibles', 'indicateurs', 'positions_credit', 'credits', 'ptba_financements',
            'ligne_couts', 'lignes_budgetaires', 'ptba_element_versions', 'ptba_elements', 'ptba_versions', 'ptbas', 'niveaux_hierarchie',
            'rubriques_pip', 'categories_depenses', 'sources_financement', 'bailleurs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
