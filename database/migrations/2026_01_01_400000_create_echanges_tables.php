<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Zone d'attente de l'import : rien n'entre dans les données métier avant validation.
        Schema::create('imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->foreignId('ptba_id')->constrained('ptbas')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->string('nom_fichier');
            $t->string('chemin');
            $t->string('statut', 20)->default('televerse');
            $t->json('entetes')->nullable();
            $t->json('correspondance')->nullable();
            $t->json('rapport')->nullable();
            $t->timestamp('importe_le')->nullable();
            $t->timestamps();
        });

        Schema::create('import_lignes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->foreignId('import_id')->constrained('imports')->cascadeOnDelete();
            $t->unsignedInteger('numero');
            $t->json('brut');
            $t->json('donnees')->nullable();
            $t->json('erreurs')->nullable();
            $t->timestamps();
        });

        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        Schema::create('acces_assistance', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->foreignId('accorde_par')->constrained('users')->restrictOnDelete();
            $t->string('motif');
            $t->timestamp('expire_le');
            $t->timestamp('revoque_le')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['acces_assistance', 'notifications', 'import_lignes', 'imports'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
