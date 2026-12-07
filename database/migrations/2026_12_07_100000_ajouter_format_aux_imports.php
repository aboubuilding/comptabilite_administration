<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Format du fichier importé (détaillé ou ministère) et contrôles faits à la lecture du classeur. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $t) {
            $t->string('format', 20)->default('detaille')->after('chemin');
            $t->json('controles')->nullable()->after('correspondance');
        });
    }

    public function down(): void
    {
        Schema::table('imports', function (Blueprint $t) {
            $t->dropColumn(['format', 'controles']);
        });
    }
};
