<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal : « qui a fait quoi et quand », y compris l'administrateur général qui agit dans une organisation.
 * Ajout de colonnes seulement ; les entrées existantes restent intactes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journaux_audit', function (Blueprint $t) {
            $t->boolean('par_administrateur_general')->default(false)->after('user_id');
            $t->string('methode', 10)->nullable()->after('ip');
            $t->string('route', 120)->nullable()->after('methode');
            $t->index(['user_id', 'created_at']);
            $t->index(['par_administrateur_general', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('journaux_audit', function (Blueprint $t) {
            $t->dropIndex(['user_id', 'created_at']);
            $t->dropIndex(['par_administrateur_general', 'created_at']);
            $t->dropColumn(['par_administrateur_general', 'methode', 'route']);
        });
    }
};
