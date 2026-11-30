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

        Schema::create('directions', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('code', 30);
            $t->string('libelle');
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
            $t->unique(['organisation_id', 'id']);
        });

        Schema::create('services', function (Blueprint $t) use ($org) {
            $org($t);
            $t->foreignId('direction_id')->nullable()->constrained('directions')->restrictOnDelete();
            $t->string('code', 30);
            $t->string('libelle');
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
        });

        Schema::create('roles', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('code', 60);
            $t->string('libelle');
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
        });

        Schema::create('role_permission', function (Blueprint $t) {
            $t->id();
            $t->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $t->string('permission', 80);
            $t->unique(['role_id', 'permission']);
        });

        Schema::create('affectations_roles', function (Blueprint $t) use ($org) {
            $org($t);
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $t->foreignId('direction_id')->nullable()->constrained('directions')->restrictOnDelete();
            $t->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('exercices_budgetaires', function (Blueprint $t) use ($org) {
            $org($t);
            $t->unsignedSmallInteger('annee');
            $t->date('date_debut');
            $t->date('date_fin');
            $t->string('statut', 20)->default('preparation');
            $t->timestamps();
            $t->unique(['organisation_id', 'annee']);
            $t->unique(['organisation_id', 'id']);
        });
        DB::statement('ALTER TABLE exercices_budgetaires ADD CONSTRAINT exercices_dates_ck CHECK (date_fin > date_debut)');

        Schema::create('pieces_jointes', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('objet_type', 60);
            $t->unsignedBigInteger('objet_id');
            $t->string('categorie', 40)->default('justificatif');
            $t->string('chemin');
            $t->string('nom_original');
            $t->string('mime', 150);
            $t->unsignedBigInteger('taille');
            $t->char('empreinte', 64);
            $t->foreignId('ajoute_par')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['organisation_id', 'objet_type', 'objet_id']);
        });

        Schema::create('journaux_audit', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->nullable()->constrained('organisations')->restrictOnDelete();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action', 60);
            $t->string('objet_type', 60)->nullable();
            $t->unsignedBigInteger('objet_id')->nullable();
            $t->string('objet_libelle', 190)->nullable();
            $t->json('avant')->nullable();
            $t->json('apres')->nullable();
            $t->text('motif')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['organisation_id', 'objet_type', 'objet_id']);
            $t->index(['organisation_id', 'created_at']);
        });
        // Ajout seul, garanti par la base (règle non négociable n° 5).
        foreach (['UPDATE', 'DELETE'] as $verbe) {
            DB::unprepared('CREATE TRIGGER journaux_audit_no_'.strtolower($verbe)." BEFORE {$verbe} ON journaux_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Le journal d''audit est en ajout seul'");
        }

        Schema::create('sequences_references', function (Blueprint $t) use ($org) {
            $org($t);
            $t->string('type', 20);
            $t->unsignedSmallInteger('annee');
            $t->unsignedInteger('dernier_numero')->default(0);
            $t->unique(['organisation_id', 'type', 'annee']);
        });
    }

    public function down(): void
    {
        foreach (['sequences_references', 'journaux_audit', 'pieces_jointes', 'exercices_budgetaires', 'affectations_roles', 'role_permission', 'roles', 'services', 'directions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
