<?php

use App\Services\Circuits\CircuitsParDefaut;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Circuits de la dépense, paramétrables et versionnés (lot 5). Migration additive : trois tables, les circuits
 * « Par défaut », « Hors PIP » et « Historique » de chaque organisation existante, et les permissions
 * circuits.consulter et circuits.gerer ajoutées aux profils déjà créés. Aucune donnée existante n'est modifiée.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['circuits.consulter', 'circuits.gerer'];

    public function up(): void
    {
        Schema::create('circuits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->string('code', 40);
            $t->string('libelle');
            $t->string('portee', 20); // ptba, hors_pip
            $t->boolean('actif')->default(false);
            $t->text('description')->nullable();
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
            $t->unique(['organisation_id', 'id']);
            $t->index(['organisation_id', 'portee', 'actif']);
        });

        Schema::create('circuit_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->unsignedBigInteger('circuit_id');
            $t->unsignedInteger('numero');
            $t->string('statut', 20)->default('brouillon'); // brouillon, publiee, retiree
            $t->timestamp('publiee_le')->nullable();
            $t->foreignId('publiee_par')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('retiree_le')->nullable();
            $t->timestamps();
            $t->foreign(['organisation_id', 'circuit_id'], 'circuit_versions_org_circuit_fk')->references(['organisation_id', 'id'])->on('circuits')->restrictOnDelete();
            $t->unique(['circuit_id', 'numero']);
            $t->unique(['organisation_id', 'id']);
        });

        Schema::create('circuit_phases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->unsignedBigInteger('circuit_version_id');
            $t->unsignedSmallInteger('ordre');
            $t->string('libelle', 120);
            $t->string('type', 20); // engagement, ordonnancement, decaissement, autre
            $t->boolean('validation_requise')->default(false);
            $t->json('pieces_requises')->nullable();
            $t->timestamps();
            $t->foreign(['organisation_id', 'circuit_version_id'], 'circuit_phases_org_version_fk')->references(['organisation_id', 'id'])->on('circuit_versions')->cascadeOnDelete();
            $t->unique(['circuit_version_id', 'ordre']);
        });

        foreach (DB::table('organisations')->pluck('id') as $organisationId) {
            CircuitsParDefaut::creer((int) $organisationId);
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
        Schema::dropIfExists('circuit_phases');
        Schema::dropIfExists('circuit_versions');
        Schema::dropIfExists('circuits');
    }
};
