<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 6a : une dépense (opération) suit les phases du circuit actif ; chaque saisie est un événement daté.
 * Seul le décaissement consomme les crédits. Les tables de l'ancienne chaîne (engagements, mandatements,
 * décaissements) sont conservées, vides : aucune suppression sans accord.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['depenses.valider'];

    public function up(): void
    {
        $ref = fn (Blueprint $t, string $col, string $table, bool $nul = false) => $nul
            ? $t->foreignId($col)->nullable()->constrained($table)->restrictOnDelete()
            : $t->foreignId($col)->constrained($table)->restrictOnDelete();

        Schema::create('operations', function (Blueprint $t) use ($ref) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->string('reference', 40);
            $t->string('jeton', 64)->nullable();
            $t->string('rattachement', 20); // ptba, hors_ptba
            $ref($t, 'exercice_id', 'exercices_budgetaires');
            $t->unsignedBigInteger('circuit_version_id'); // figée au lancement
            $ref($t, 'ligne_budgetaire_id', 'lignes_budgetaires');
            $ref($t, 'source_id', 'sources_financement');
            $t->unsignedBigInteger('position_credit_id');
            $ref($t, 'ptba_id', 'ptbas', true);
            $ref($t, 'activite_element_id', 'ptba_elements', true);
            $ref($t, 'direction_id', 'directions', true);
            $ref($t, 'categorie_depense_id', 'categories_depenses', true);
            $t->boolean('inscrit_pip')->default(false);
            $ref($t, 'rubrique_pip_id', 'rubriques_pip', true);
            $ref($t, 'fournisseur_id', 'fournisseurs', true);
            $t->string('beneficiaire');
            $ref($t, 'marche_id', 'marches', true);
            $ref($t, 'tdr_id', 'tdrs', true);
            $t->string('objet');
            $t->text('description')->nullable();
            $ref($t, 'responsable_id', 'users', true);
            $ref($t, 'cree_par', 'users');
            $t->timestamps();
            $t->unique(['organisation_id', 'reference']);
            $t->unique(['organisation_id', 'jeton']);
            $t->unique(['organisation_id', 'id']);
            $t->index(['organisation_id', 'ptba_id']);
            $t->foreign(['organisation_id', 'position_credit_id'], 'operations_org_position_fk')->references(['organisation_id', 'id'])->on('positions_credit');
            $t->foreign(['organisation_id', 'circuit_version_id'], 'operations_org_circuit_fk')->references(['organisation_id', 'id'])->on('circuit_versions');
        });
        DB::statement("ALTER TABLE operations ADD CONSTRAINT operations_rattachement_ck CHECK ((rattachement = 'ptba' AND ptba_id IS NOT NULL) OR (rattachement = 'hors_ptba' AND ptba_id IS NULL AND categorie_depense_id IS NOT NULL))");

        Schema::create('evenements', function (Blueprint $t) use ($ref) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->unsignedBigInteger('operation_id');
            $ref($t, 'circuit_phase_id', 'circuit_phases');
            $t->string('type_phase', 20);  // copié de la phase
            $t->unsignedSmallInteger('ordre_phase');
            $t->string('nature', 20);      // realisation, rectification, annulation
            $ref($t, 'evenement_origine_id', 'evenements', true);
            $t->decimal('montant', 18, 2); // signé : une rectification ou une annulation peut être négative
            $t->date('date_evenement');
            $t->string('statut', 20);      // en_attente, valide, rejete, retire
            $t->string('motif')->nullable();
            $ref($t, 'saisi_par', 'users');
            $ref($t, 'valide_par', 'users', true);
            $t->timestamp('valide_le')->nullable();
            $t->string('motif_rejet')->nullable();
            $t->string('jeton', 64)->nullable();
            $ref($t, 'facture_id', 'factures', true);
            $ref($t, 'compte_tresorerie_id', 'comptes_tresorerie', true);
            $t->string('mode_paiement', 30)->nullable();
            $t->string('reference_transaction', 100)->nullable();
            $t->date('service_fait_le')->nullable();
            $t->text('observations')->nullable();
            $t->timestamps();
            $t->unique(['organisation_id', 'jeton']);
            $t->index(['operation_id', 'ordre_phase', 'statut']);
            $t->index(['organisation_id', 'type_phase', 'statut']);
            $t->foreign(['organisation_id', 'operation_id'], 'evenements_org_operation_fk')->references(['organisation_id', 'id'])->on('operations');
        });
        DB::statement("ALTER TABLE evenements ADD CONSTRAINT evenements_montant_ck CHECK (montant <> 0 AND (nature <> 'realisation' OR montant > 0))");
        // Une référence de transaction ne sert qu'une fois par compte (hors saisies rejetées ou retirées).
        DB::statement("ALTER TABLE evenements ADD COLUMN transaction_active VARCHAR(100) GENERATED ALWAYS AS (IF(statut IN ('rejete','retire') OR nature <> 'realisation', NULL, reference_transaction)) VIRTUAL, ADD UNIQUE KEY evenements_transaction_unique (organisation_id, compte_tresorerie_id, transaction_active)");

        // Aucune suppression physique d'une dépense ou d'une saisie (règle non négociable n° 4).
        foreach (['operations', 'evenements'] as $table) {
            DB::unprepared("CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table} FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Une depense ne peut pas etre supprimee'; END");
        }

        foreach (config('droits.profils') as $code => [, $permissions]) {
            $nouvelles = array_values(array_intersect($permissions, self::PERMISSIONS));
            foreach (DB::table('roles')->where('code', $code)->pluck('id') as $roleId) {
                foreach ($nouvelles as $p) {
                    DB::table('role_permission')->insertOrIgnore(['role_id' => $roleId, 'permission' => $p]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('role_permission')->whereIn('permission', self::PERMISSIONS)->delete();
        DB::unprepared('DROP TRIGGER IF EXISTS evenements_no_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS operations_no_delete');
        Schema::dropIfExists('evenements');
        Schema::dropIfExists('operations');
    }
};
