<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dépense ventilée : chaque saisie porte sa source de financement ; une saisie répartie entre plusieurs sources forme
 * un « groupe » (même phase, même date, même décision), la première ligne (rang 0) portant la référence unique.
 * Migration additive : la source des saisies existantes est reprise de leur dépense.
 */
return new class extends Migration
{
    private const TRANSACTION = "VARCHAR(100) GENERATED ALWAYS AS (IF(statut IN ('rejete','retire') OR nature <> 'realisation'%s, NULL, reference_transaction)) VIRTUAL";

    public function up(): void
    {
        Schema::table('evenements', function (Blueprint $t) {
            $t->unsignedBigInteger('source_id')->nullable()->after('operation_id');
            $t->char('groupe', 36)->nullable()->after('source_id');
            $t->unsignedSmallInteger('rang')->default(0)->after('groupe');
        });
        DB::statement('UPDATE evenements e JOIN operations o ON o.id = e.operation_id SET e.source_id = o.source_id');
        Schema::table('evenements', function (Blueprint $t) {
            $t->unsignedBigInteger('source_id')->nullable(false)->change();
            $t->foreign('source_id', 'evenements_source_fk')->references('id')->on('sources_financement')->restrictOnDelete();
            $t->index(['organisation_id', 'source_id']);
            $t->index(['operation_id', 'groupe']);
        });
        $this->transaction(' OR rang > 0');
    }

    public function down(): void
    {
        $this->transaction('');
        Schema::table('evenements', function (Blueprint $t) {
            $t->dropForeign('evenements_source_fk');
            $t->dropIndex(['organisation_id', 'source_id']);
            $t->dropIndex(['operation_id', 'groupe']);
            $t->dropColumn(['source_id', 'groupe', 'rang']);
        });
    }

    /** Colonne calculée (aucune donnée) recréée avec sa contrainte d'unicité. */
    private function transaction(string $condition): void
    {
        DB::statement('ALTER TABLE evenements DROP INDEX evenements_transaction_unique, DROP COLUMN transaction_active');
        DB::statement('ALTER TABLE evenements ADD COLUMN transaction_active '.sprintf(self::TRANSACTION, $condition)
            .', ADD UNIQUE KEY evenements_transaction_unique (organisation_id, compte_tresorerie_id, transaction_active)');
    }
};
