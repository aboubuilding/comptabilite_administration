<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Projets PIP (lot 2). Un PTBA appartient au plus à un projet, et un projet a au plus un PTBA par exercice.
 * Un PTBA sans projet est un « PTBA hors projet ». Migration additive : aucune donnée existante n'est modifiée,
 * sauf l'ajout des nouvelles permissions aux profils déjà créés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->string('code', 40);
            $t->string('intitule');
            $t->text('description')->nullable();
            $t->foreignId('rubrique_pip_id')->nullable()->constrained('rubriques_pip')->restrictOnDelete();
            $t->foreignId('direction_id')->nullable()->constrained('directions')->restrictOnDelete();
            $t->date('date_debut');
            $t->date('date_fin');
            $t->decimal('cout_total', 18, 2);
            $t->string('statut', 20)->default('en_cours');
            $t->string('motif_statut')->nullable();
            $t->foreignId('cree_par')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
            $t->unique(['organisation_id', 'id']);
            $t->index(['organisation_id', 'statut']);
        });

        Schema::table('ptbas', function (Blueprint $t) {
            $t->unsignedBigInteger('projet_id')->nullable()->after('direction_id');
            // Clé composite : un PTBA ne peut pas viser le projet d'une autre organisation.
            $t->foreign(['organisation_id', 'projet_id'], 'ptbas_org_projet_fk')->references(['organisation_id', 'id'])->on('projets')->restrictOnDelete();
            // Plusieurs PTBA hors projet (NULL) restent possibles sur un même exercice.
            $t->unique(['organisation_id', 'projet_id', 'exercice_id'], 'ptbas_projet_exercice_unique');
        });

        // Nouvelles permissions ajoutées aux profils existants, selon config/droits.php.
        foreach (config('droits.profils') as $code => [, $permissions]) {
            $nouvelles = array_values(array_intersect($permissions, ['projets.consulter', 'projets.gerer']));
            foreach (DB::table('roles')->where('code', $code)->pluck('id') as $roleId) {
                foreach ($nouvelles as $p) {
                    DB::table('role_permission')->insertOrIgnore(['role_id' => $roleId, 'permission' => $p]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('role_permission')->whereIn('permission', ['projets.consulter', 'projets.gerer'])->delete();
        Schema::table('ptbas', function (Blueprint $t) {
            $t->dropForeign('ptbas_org_projet_fk');
            $t->dropUnique('ptbas_projet_exercice_unique');
            $t->dropColumn('projet_id');
        });
        Schema::dropIfExists('projets');
    }
};
