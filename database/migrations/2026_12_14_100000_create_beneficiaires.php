<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 9 : bénéficiaires enregistrés (agents, partenaires, associations, populations…), à côté des fournisseurs.
 * Migration additive : nouvelle table et colonne facultative `operations.beneficiaire_id`. Le libellé
 * `operations.beneficiaire` reste l'instantané du nom au moment de la dépense ; le texte libre reste possible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiaires', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->string('code', 30);
            $t->string('nom');
            $t->string('type', 20);
            $t->string('identifiant', 60)->nullable();
            $t->string('telephone', 50)->nullable();
            $t->string('adresse')->nullable();
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['organisation_id', 'code']);
            $t->unique(['organisation_id', 'nom']);
            $t->unique(['organisation_id', 'id']);
        });

        Schema::table('operations', function (Blueprint $t) {
            $t->unsignedBigInteger('beneficiaire_id')->nullable()->after('fournisseur_id');
            $t->foreign(['organisation_id', 'beneficiaire_id'], 'operations_org_beneficiaire_fk')->references(['organisation_id', 'id'])->on('beneficiaires')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('operations', function (Blueprint $t) {
            $t->dropForeign('operations_org_beneficiaire_fk');
            $t->dropColumn('beneficiaire_id');
        });
        Schema::dropIfExists('beneficiaires');
    }
};
