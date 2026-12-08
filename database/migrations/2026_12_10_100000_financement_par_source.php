<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 3 : l'activité est l'unité du budget, source par source (décision du 2026-12-08).
 * - Chaque activité a au plus une ligne budgétaire, tenue par le système et jamais saisie : ses crédits par source sont
 *   le budget de l'activité par source. Les lignes sans activité restent celles des dépenses hors PTBA.
 * - Répartition facultative du budget d'une composante par source (plafond par source de ses activités).
 * - Programmation financière mensuelle, facultative et indicative, de chaque activité.
 * Une base qui porte encore plusieurs lignes sur une même activité doit être réinitialisée (accord de l'utilisateur
 * du 2026-12-08) : la migration s'arrête plutôt que de fusionner des lignes déjà engagées.
 */
return new class extends Migration
{
    public function up(): void
    {
        $doublons = DB::table('lignes_budgetaires')->whereNotNull('ptba_element_id')->select('organisation_id', 'ptba_element_id')
            ->groupBy('organisation_id', 'ptba_element_id')->havingRaw('COUNT(*) > 1')->get()->count();
        if ($doublons > 0) {
            throw new RuntimeException("$doublons activité(s) portent plusieurs lignes budgétaires. Réinitialisez la base : php artisan migrate:fresh --seed");
        }

        Schema::table('lignes_budgetaires', function (Blueprint $t) {
            // Plusieurs lignes hors PTBA (activité NULL) restent possibles.
            $t->unique(['organisation_id', 'ptba_element_id'], 'lignes_activite_unique');
        });

        Schema::create('composante_financements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->foreignId('ptba_version_id')->constrained('ptba_versions')->restrictOnDelete();
            $t->foreignId('ptba_element_id')->constrained('ptba_elements')->restrictOnDelete();
            $t->unsignedBigInteger('source_id');
            $t->decimal('montant', 18, 2);
            $t->timestamps();
            $t->unique(['ptba_version_id', 'ptba_element_id', 'source_id'], 'composante_financements_unique');
            $t->foreign(['organisation_id', 'source_id'], 'composante_financements_org_source_fk')->references(['organisation_id', 'id'])->on('sources_financement');
        });
        DB::statement('ALTER TABLE composante_financements ADD CONSTRAINT composante_financements_ck CHECK (montant >= 0)');

        Schema::create('programmations_financieres', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->foreignId('ptba_version_id')->constrained('ptba_versions')->restrictOnDelete();
            $t->foreignId('ptba_element_id')->constrained('ptba_elements')->restrictOnDelete();
            $t->unsignedTinyInteger('mois');
            $t->decimal('montant', 18, 2);
            $t->timestamps();
            $t->unique(['ptba_version_id', 'ptba_element_id', 'mois'], 'programmations_financieres_unique');
        });
        DB::statement('ALTER TABLE programmations_financieres ADD CONSTRAINT programmations_financieres_ck CHECK (montant > 0 AND mois BETWEEN 1 AND 12)');
    }

    public function down(): void
    {
        Schema::dropIfExists('programmations_financieres');
        Schema::dropIfExists('composante_financements');
        Schema::table('lignes_budgetaires', function (Blueprint $t) {
            $t->dropUnique('lignes_activite_unique');
        });
    }
};
