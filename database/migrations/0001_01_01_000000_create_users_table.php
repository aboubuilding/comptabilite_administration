<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $t) {
            $t->id();
            $t->string('nom');
            $t->string('sigle', 30)->unique();
            $t->string('logo')->nullable();
            $t->string('adresse')->nullable();
            $t->string('telephone', 50)->nullable();
            $t->string('email')->nullable();
            $t->string('statut', 20)->default('en_attente')->index();
            $t->string('type_demande', 20)->default('inscription');
            $t->text('message_demande')->nullable();
            $t->string('motif_decision')->nullable();
            $t->foreignId('admin_principal_id')->nullable();
            $t->boolean('afficher_publiquement')->default(false);
            $t->json('parametres')->nullable();
            $t->timestamp('activee_le')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->nullable()->constrained('organisations')->restrictOnDelete();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('fonction')->nullable();
            $t->foreignId('direction_id')->nullable();
            $t->foreignId('service_id')->nullable();
            $t->boolean('est_super_admin')->default(false);
            $t->boolean('actif')->default(true);
            $t->text('totp_secret')->nullable();
            $t->timestamp('totp_active_le')->nullable();
            $t->timestamp('derniere_connexion_le')->nullable();
            $t->rememberToken();
            $t->timestamps();
            $t->unique(['organisation_id', 'id']);
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_super_admin_ck CHECK ((est_super_admin = 1) = (organisation_id IS NULL))');

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        foreach (['sessions', 'password_reset_tokens', 'users', 'organisations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
