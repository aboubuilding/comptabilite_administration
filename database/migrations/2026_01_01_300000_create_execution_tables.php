<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OPERATIONS = ['engagements', 'degagements', 'mandatements', 'decaissements', 'mobilisations'];

    public function up(): void
    {
        $org = function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
        };
        $ref = fn (Blueprint $t, string $col, string $table, bool $nul = false) => $nul
            ? $t->foreignId($col)->nullable()->constrained($table)->restrictOnDelete()
            : $t->foreignId($col)->constrained($table)->restrictOnDelete();
        // Colonnes communes aux opérations soumises à un circuit
        $circuit = function (Blueprint $t) use ($ref) {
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
        };

        Schema::create('fournisseurs', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('code', 30);
            $t->string('raison_sociale');
            $t->string('nom_commercial')->nullable();
            $t->string('identifiant_fiscal', 60)->nullable();
            $t->string('adresse')->nullable();
            $t->string('telephone', 50)->nullable();
            $t->string('email')->nullable();
            $t->string('contact')->nullable();
            $t->string('type', 30)->default('entreprise');
            $t->text('banque')->nullable();          // chiffré
            $t->text('compte_bancaire')->nullable(); // chiffré
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
            $t->unique(['organisation_id', 'identifiant_fiscal']);
            $t->unique(['organisation_id', 'id']);
        });

        Schema::create('marches', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $t->string('reference', 40);
            $t->string('objet');
            $t->string('type', 20);
            $t->string('mode_passation', 80);
            $ref($t, 'exercice_id', 'exercices_budgetaires');
            $ref($t, 'fournisseur_id', 'fournisseurs');
            $ref($t, 'ligne_budgetaire_id', 'lignes_budgetaires', true);
            $t->decimal('montant', 18, 2);
            $t->date('date_signature')->nullable();
            $t->date('date_debut')->nullable();
            $t->date('date_fin')->nullable();
            $t->string('statut', 20)->default('preparation');
            $t->string('motif_statut')->nullable();
            $ref($t, 'cree_par', 'users', true);
            $t->timestamps();
            $t->unique(['organisation_id', 'reference']);
            $t->unique(['organisation_id', 'id']);
        });
        DB::statement('ALTER TABLE marches ADD CONSTRAINT marches_ck CHECK (montant > 0)');

        Schema::create('avenants', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'marche_id', 'marches');
            $t->string('numero', 40);
            $t->decimal('montant', 18, 2); // positif ou négatif
            $t->date('date_avenant');
            $t->string('motif');
            $ref($t, 'cree_par', 'users', true);
            $t->timestamps();
            $t->unique(['marche_id', 'numero']);
        });

        Schema::create('marche_etapes', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'marche_id', 'marches');
            $t->unsignedTinyInteger('numero');
            $t->date('date_etape');
            $t->string('reference', 100)->nullable();
            $t->text('observation')->nullable();
            $ref($t, 'user_id', 'users', true);
            $t->timestamps();
            $t->unique(['marche_id', 'numero']);
        });

        Schema::create('livrables', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'marche_id', 'marches');
            $t->string('intitule');
            $t->date('date_prevue')->nullable();
            $t->date('date_remise')->nullable();
            $t->string('statut', 20)->default('attendu');
            $t->string('motif_rejet')->nullable();
            $ref($t, 'remis_par', 'users', true);
            $ref($t, 'valide_par', 'users', true);
            $t->timestamps();
        });

        Schema::create('factures', function (Blueprint $t) use ($org, $ref) {
            $org($t);
            $ref($t, 'marche_id', 'marches');
            $t->string('numero', 60);
            $t->date('date_facture');
            $t->decimal('montant', 18, 2);
            $t->string('statut', 20)->default('enregistree');
            $t->string('motif_annulation')->nullable();
            $ref($t, 'cree_par', 'users', true);
            $t->timestamps();
            $t->unique(['marche_id', 'numero']);
        });
        DB::statement('ALTER TABLE factures ADD CONSTRAINT factures_ck CHECK (montant > 0)');

        Schema::create('engagements', function (Blueprint $t) use ($org, $ref, $circuit) {
            $org($t);
            $t->string('reference', 40);
            $t->string('rattachement', 20); // ptba, hors_ptba
            $ref($t, 'exercice_id', 'exercices_budgetaires');
            $ref($t, 'position_credit_id', 'positions_credit');
            $ref($t, 'ligne_budgetaire_id', 'lignes_budgetaires');
            $ref($t, 'source_id', 'sources_financement');
            $ref($t, 'ptba_id', 'ptbas', true);
            $ref($t, 'activite_element_id', 'ptba_elements', true);
            $ref($t, 'operation_element_id', 'ptba_elements', true);
            $ref($t, 'direction_id', 'directions', true);
            $ref($t, 'categorie_depense_id', 'categories_depenses', true);
            $t->boolean('inscrit_pip')->default(false);
            $ref($t, 'rubrique_pip_id', 'rubriques_pip', true);
            $ref($t, 'fournisseur_id', 'fournisseurs', true);
            $t->string('beneficiaire');
            $ref($t, 'marche_id', 'marches', true);
            $t->decimal('montant', 18, 2);
            $t->date('date_engagement');
            $t->string('objet');
            $t->text('description')->nullable();
            $ref($t, 'responsable_id', 'users', true);
            $circuit($t);
            $t->unique(['organisation_id', 'reference']);
            $t->unique(['organisation_id', 'jeton']);
            $t->unique(['organisation_id', 'id']);
            $t->index(['organisation_id', 'position_credit_id', 'statut'], 'engagements_position_index');
            $t->index(['organisation_id', 'ptba_id', 'statut']);
            $t->foreign(['organisation_id', 'position_credit_id'], 'engagements_org_position_fk')->references(['organisation_id', 'id'])->on('positions_credit');
        });
        DB::statement("ALTER TABLE engagements ADD CONSTRAINT engagements_montant_ck CHECK (montant > 0), ADD CONSTRAINT engagements_rattachement_ck CHECK ((rattachement = 'ptba' AND ptba_id IS NOT NULL) OR (rattachement = 'hors_ptba' AND ptba_id IS NULL AND categorie_depense_id IS NOT NULL))");

        Schema::create('degagements', function (Blueprint $t) use ($org, $ref, $circuit) {
            $org($t);
            $t->string('reference', 40);
            $ref($t, 'engagement_id', 'engagements');
            $t->decimal('montant', 18, 2);
            $t->string('motif');
            $circuit($t);
            $t->unique(['organisation_id', 'reference']);
            $t->unique(['organisation_id', 'jeton']);
        });
        DB::statement('ALTER TABLE degagements ADD CONSTRAINT degagements_ck CHECK (montant > 0)');

        Schema::create('mandatements', function (Blueprint $t) use ($org, $ref, $circuit) {
            $org($t);
            $t->string('reference', 40);
            $ref($t, 'engagement_id', 'engagements');
            $ref($t, 'facture_id', 'factures', true);
            $t->decimal('montant', 18, 2);
            $t->date('date_mandat');
            $t->string('beneficiaire');
            $t->date('service_fait_le');
            $t->text('service_fait_description');
            $ref($t, 'service_fait_atteste_par', 'users');
            $t->text('observations')->nullable();
            $ref($t, 'responsable_id', 'users', true);
            $circuit($t);
            $t->unique(['organisation_id', 'reference']);
            $t->unique(['organisation_id', 'jeton']);
            $t->unique(['organisation_id', 'id']);
            $t->index(['engagement_id', 'statut']);
            $t->foreign(['organisation_id', 'engagement_id'], 'mandatements_org_engagement_fk')->references(['organisation_id', 'id'])->on('engagements');
        });
        DB::statement('ALTER TABLE mandatements ADD CONSTRAINT mandatements_ck CHECK (montant > 0)');

        Schema::create('comptes_tresorerie', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('code', 30);
            $t->string('libelle');
            $t->string('type', 20); // banque, caisse
            $t->string('numero_compte', 60)->nullable();
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
        });

        Schema::create('decaissements', function (Blueprint $t) use ($org, $ref, $circuit) {
            $org($t);
            $t->string('reference', 40);
            $ref($t, 'mandatement_id', 'mandatements');
            $ref($t, 'compte_tresorerie_id', 'comptes_tresorerie');
            $t->decimal('montant', 18, 2);
            $t->date('date_paiement');
            $t->string('mode_paiement', 30);
            $t->string('beneficiaire');
            $t->string('reference_transaction', 100)->nullable();
            $ref($t, 'responsable_id', 'users', true);
            $ref($t, 'confirme_par', 'users', true);
            $t->timestamp('confirme_le')->nullable();
            $circuit($t);
            $t->unique(['organisation_id', 'reference']);
            $t->unique(['organisation_id', 'jeton']);
            $t->index(['mandatement_id', 'statut']);
            $t->foreign(['organisation_id', 'mandatement_id'], 'decaissements_org_mandat_fk')->references(['organisation_id', 'id'])->on('mandatements');
        });
        DB::statement('ALTER TABLE decaissements ADD CONSTRAINT decaissements_ck CHECK (montant > 0)');
        // Une référence de transaction ne sert qu'une fois par compte (hors rejetés et annulés).
        DB::statement("ALTER TABLE decaissements ADD COLUMN transaction_active VARCHAR(100) GENERATED ALWAYS AS (IF(statut IN ('rejete','annule'), NULL, reference_transaction)) VIRTUAL, ADD UNIQUE KEY decaissements_transaction_unique (organisation_id, compte_tresorerie_id, transaction_active)");

        // Aucune suppression physique d'une opération soumise (règle non négociable n° 4).
        foreach (self::OPERATIONS as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table} FOR EACH ROW BEGIN IF OLD.soumis_le IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Une operation soumise ne peut pas etre supprimee'; END IF; END");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS mobilisations_no_delete');
        foreach (['decaissements', 'comptes_tresorerie', 'mandatements', 'degagements', 'engagements', 'factures', 'livrables', 'marche_etapes', 'avenants', 'marches', 'fournisseurs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
