<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 6b : devises. Migration additive : table `devises` (XOF, EUR, USD pour chaque organisation) et, sur chaque
 * saisie, la devise, le montant en devise et le taux. `evenements.montant` reste la contre-valeur XOF : tous les
 * cumuls et contrôles existants portent sur elle. Les saisies existantes deviennent XOF au taux 1.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['devises.gerer'];

    /** Copie de App\Models\Devise::PAR_DEFAUT, figée à la date de la migration. */
    private const PAR_DEFAUT = [
        ['XOF', 'Franc CFA (FCFA)', '1.000000'],
        ['EUR', 'Euro', '655.957000'],
        ['USD', 'Dollar des États-Unis', null],
    ];

    public function up(): void
    {
        Schema::create('devises', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->string('code', 3);
            $t->string('libelle');
            $t->decimal('parite', 18, 6)->nullable();
            $t->boolean('reference')->default(false);
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
            $t->unique(['organisation_id', 'id']);
        });
        DB::statement('ALTER TABLE devises ADD CONSTRAINT devises_parite_chk CHECK (parite IS NULL OR parite > 0)');
        DB::statement("ALTER TABLE devises ADD CONSTRAINT devises_reference_chk CHECK (reference = 0 OR (code = 'XOF' AND parite = 1 AND actif = 1))");

        $maintenant = now();
        foreach (DB::table('organisations')->pluck('id') as $org) {
            foreach (self::PAR_DEFAUT as [$code, $libelle, $parite]) {
                DB::table('devises')->insert(['organisation_id' => $org, 'code' => $code, 'libelle' => $libelle, 'parite' => $parite,
                    'reference' => $code === 'XOF', 'actif' => true, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
            }
        }

        Schema::table('evenements', function (Blueprint $t) {
            $t->unsignedBigInteger('devise_id')->nullable()->after('montant');
            $t->decimal('montant_devise', 18, 2)->nullable()->after('devise_id');
            $t->decimal('taux', 18, 6)->nullable()->after('montant_devise');
        });
        DB::statement("UPDATE evenements e JOIN devises d ON d.organisation_id = e.organisation_id AND d.code = 'XOF'
            SET e.devise_id = d.id, e.montant_devise = e.montant, e.taux = 1");
        Schema::table('evenements', function (Blueprint $t) {
            $t->unsignedBigInteger('devise_id')->nullable(false)->change();
            $t->decimal('montant_devise', 18, 2)->nullable(false)->change();
            $t->decimal('taux', 18, 6)->nullable(false)->change();
            $t->foreign(['organisation_id', 'devise_id'], 'evenements_org_devise_fk')->references(['organisation_id', 'id'])->on('devises')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE evenements ADD CONSTRAINT evenements_devise_chk CHECK (taux > 0 AND montant_devise <> 0 AND (nature <> 'realisation' OR montant_devise > 0))");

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
        DB::statement('ALTER TABLE evenements DROP CHECK evenements_devise_chk');
        Schema::table('evenements', function (Blueprint $t) {
            $t->dropForeign('evenements_org_devise_fk');
            $t->dropColumn(['devise_id', 'montant_devise', 'taux']);
        });
        Schema::dropIfExists('devises');
    }
};
