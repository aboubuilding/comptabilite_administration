<?php

namespace App\Services\Circuits;

use Illuminate\Support\Facades\DB;

/**
 * Circuits créés pour chaque organisation (à son activation, ou par la migration du lot 5 pour les existantes),
 * chacun avec une version 1 publiée et sans validation (décision Q1) :
 * - « Par défaut » (dépenses du PTBA, actif) : Ordonnancement → Engagement → Décaissement (décision Q3) ;
 * - « Hors PIP » (dépenses hors PIP, actif) : même ordre ;
 * - « Historique » (inactif) : Engagement → Mandatement → Décaissement, réservé aux dépenses déjà saisies.
 * Écrit sans modèle Eloquent pour servir aussi dans une migration. Rien n'est créé si le code existe déjà.
 */
final class CircuitsParDefaut
{
    public const CIRCUITS = [
        'DEFAUT' => ['Circuit par défaut', 'ptba', true, [['Ordonnancement', 'ordonnancement'], ['Engagement', 'engagement'], ['Décaissement', 'decaissement']]],
        'HORS-PIP' => ['Circuit des dépenses hors PIP', 'hors_pip', true, [['Ordonnancement', 'ordonnancement'], ['Engagement', 'engagement'], ['Décaissement', 'decaissement']]],
        'HISTORIQUE' => ['Circuit historique (dépenses déjà saisies)', 'ptba', false, [['Engagement', 'engagement'], ['Mandatement', 'ordonnancement'], ['Décaissement', 'decaissement']]],
    ];

    public static function creer(int $organisationId): void
    {
        $maintenant = now();
        foreach (self::CIRCUITS as $code => [$libelle, $portee, $actif, $phases]) {
            if (DB::table('circuits')->where('organisation_id', $organisationId)->where('code', $code)->exists()) {
                continue;
            }
            $circuit = DB::table('circuits')->insertGetId(['organisation_id' => $organisationId, 'code' => $code, 'libelle' => $libelle, 'portee' => $portee,
                'actif' => $actif, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
            $version = DB::table('circuit_versions')->insertGetId(['organisation_id' => $organisationId, 'circuit_id' => $circuit, 'numero' => 1,
                'statut' => 'publiee', 'publiee_le' => $maintenant, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
            foreach ($phases as $i => [$phase, $type]) {
                DB::table('circuit_phases')->insert(['organisation_id' => $organisationId, 'circuit_version_id' => $version, 'ordre' => $i + 1, 'libelle' => $phase,
                    'type' => $type, 'validation_requise' => false, 'pieces_requises' => null, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
            }
        }
    }
}
