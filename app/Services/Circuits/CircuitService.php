<?php

namespace App\Services\Circuits;

use App\Models\Circuit;
use App\Models\CircuitPhase;
use App\Models\CircuitVersion;
use App\Models\User;
use App\Support\Droits;
use App\Support\RegleMetier;
use Illuminate\Support\Facades\DB;

/**
 * Paramétrage des circuits de la dépense (lot 5).
 * - Une version publiée ne se modifie plus : on crée une nouvelle version (brouillon copié de la précédente).
 * - Publier un brouillon retire la version publiée précédente ; les dépenses déjà lancées gardent la leur (lot 6).
 * - Un circuit a au plus un brouillon et une version publiée ; un seul circuit actif par portée.
 * - Phases : « Engagement » et « Ordonnancement » au plus une fois, « Décaissement » exactement une fois et en dernier ;
 *   les phases « Autre » se répètent. Validation facultative par phase, décochée par défaut.
 */
class CircuitService
{
    private function exiger(User $user): void
    {
        Droits::exiger($user, 'circuits.gerer');
    }

    /** Verrou du circuit : toute modification d'un circuit, de ses versions ou de ses phases passe par lui. */
    private function verrouiller(int $circuitId): Circuit
    {
        return Circuit::whereKey($circuitId)->lockForUpdate()->firstOrFail();
    }

    private function brouillon(CircuitVersion $version): CircuitVersion
    {
        $v = CircuitVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
        RegleMetier::si(! $v->modifiable(), 'La version '.$v->numero.' est '.mb_strtolower(CircuitVersion::STATUTS[$v->statut]).' : elle ne se modifie plus. Créez une nouvelle version.');

        return $v;
    }

    /** Nouveau circuit, inactif, avec une version 1 en brouillon réduite à la phase « Décaissement ». */
    public function creer(array $d, User $user): Circuit
    {
        $this->exiger($user);

        return DB::transaction(function () use ($d) {
            RegleMetier::si(Circuit::where('code', $d['code'])->exists(), 'Le code « '.$d['code'].' » est déjà utilisé.');
            $circuit = Circuit::create(['code' => $d['code'], 'libelle' => $d['libelle'], 'portee' => $d['portee'], 'description' => $d['description'] ?? null, 'actif' => false]);
            $version = CircuitVersion::create(['circuit_id' => $circuit->id, 'numero' => 1, 'statut' => 'brouillon']);
            CircuitPhase::create(['circuit_version_id' => $version->id, 'ordre' => 1, 'libelle' => 'Décaissement', 'type' => 'decaissement']);

            return $circuit;
        });
    }

    public function modifier(Circuit $circuit, array $d, User $user): void
    {
        $this->exiger($user);
        DB::transaction(function () use ($circuit, $d) {
            $this->verrouiller($circuit->id)->update(['libelle' => $d['libelle'], 'description' => $d['description'] ?? null]);
        });
    }

    /** Brouillon numéroté à la suite, copié de la version publiée (ou de la dernière). */
    public function nouvelleVersion(Circuit $circuit, User $user): CircuitVersion
    {
        $this->exiger($user);

        return DB::transaction(function () use ($circuit) {
            $c = $this->verrouiller($circuit->id);
            RegleMetier::si($c->brouillon() !== null, 'Un brouillon existe déjà : modifiez-le ou abandonnez-le.');
            $modele = $c->versionPubliee() ?? $c->versions()->first();
            $version = CircuitVersion::create(['circuit_id' => $c->id, 'numero' => (int) $c->versions()->max('numero') + 1, 'statut' => 'brouillon']);
            foreach ($modele?->phases ?? [] as $p) {
                CircuitPhase::create(['circuit_version_id' => $version->id] + $p->only(['ordre', 'libelle', 'type', 'validation_requise', 'pieces_requises']));
            }

            return $version;
        });
    }

    /** Abandon d'un brouillon (paramétrage jamais utilisé). Un circuit garde au moins une version. */
    public function abandonner(CircuitVersion $version, User $user): void
    {
        $this->exiger($user);
        DB::transaction(function () use ($version) {
            $c = $this->verrouiller($version->circuit_id);
            $v = $this->brouillon($version);
            RegleMetier::si($c->versions()->count() < 2, 'C\'est la seule version du circuit : modifiez-la puis publiez-la.');
            $v->phases()->get()->each->delete();
            $v->delete();
        });
    }

    private function exigerTypeLibre(CircuitVersion $v, string $type, ?int $saufPhase = null): void
    {
        if (in_array($type, CircuitPhase::UNIQUES, true)) {
            RegleMetier::si($v->phases()->where('type', $type)->when($saufPhase, fn ($q) => $q->where('id', '!=', $saufPhase))->exists(),
                'Le circuit a déjà une phase « '.CircuitPhase::TYPES[$type].' » : une seule par circuit.');
        }
    }

    /** Ajout d'une phase, placée avant le décaissement (qui reste la dernière). */
    public function ajouterPhase(CircuitVersion $version, array $d, User $user): CircuitPhase
    {
        $this->exiger($user);

        return DB::transaction(function () use ($version, $d) {
            $this->verrouiller($version->circuit_id);
            $v = $this->brouillon($version);
            $this->exigerTypeLibre($v, $d['type']);
            $decaissement = $v->phases()->where('type', 'decaissement')->first();
            $ordre = (int) $v->phases()->max('ordre') + 1;
            if ($decaissement && $d['type'] !== 'decaissement') {
                $ordre = $decaissement->ordre;
                $decaissement->update(['ordre' => (int) $v->phases()->max('ordre') + 1]);
            }

            return CircuitPhase::create(['circuit_version_id' => $v->id, 'ordre' => $ordre] + self::champs($d));
        });
    }

    public function modifierPhase(CircuitPhase $phase, array $d, User $user): void
    {
        $this->exiger($user);
        DB::transaction(function () use ($phase, $d) {
            $this->verrouiller($phase->version->circuit_id);
            $v = $this->brouillon($phase->version);
            $this->exigerTypeLibre($v, $d['type'], $phase->id);
            CircuitPhase::findOrFail($phase->id)->update(self::champs($d));
        });
    }

    /** Monte ou descend une phase d'un rang (échange avec sa voisine). */
    public function deplacerPhase(CircuitPhase $phase, string $sens, User $user): void
    {
        $this->exiger($user);
        DB::transaction(function () use ($phase, $sens) {
            $this->verrouiller($phase->version->circuit_id);
            $v = $this->brouillon($phase->version);
            $p = CircuitPhase::findOrFail($phase->id);
            $voisine = $v->phases()->where('ordre', $sens === 'haut' ? '<' : '>', $p->ordre)->reorder('ordre', $sens === 'haut' ? 'desc' : 'asc')->first();
            RegleMetier::si($voisine === null, $sens === 'haut' ? 'C\'est déjà la première phase.' : 'C\'est déjà la dernière phase.');
            [$a, $b] = [$p->ordre, $voisine->ordre];
            $p->update(['ordre' => 0]); // l'ordre est unique dans la version : échange en trois temps
            $voisine->update(['ordre' => $a]);
            $p->update(['ordre' => $b]);
        });
    }

    public function retirerPhase(CircuitPhase $phase, User $user): void
    {
        $this->exiger($user);
        DB::transaction(function () use ($phase) {
            $this->verrouiller($phase->version->circuit_id);
            $v = $this->brouillon($phase->version);
            CircuitPhase::findOrFail($phase->id)->delete();
            foreach ($v->phases()->get()->values() as $i => $p) {
                if ($p->ordre !== $i + 1) {
                    $p->update(['ordre' => $i + 1]);
                }
            }
        });
    }

    /** @return list<string> ce qui empêche de publier la version */
    public function anomalies(CircuitVersion $version): array
    {
        $phases = $version->phases()->get();
        $erreurs = [];
        $decaissements = $phases->where('type', 'decaissement');
        if ($decaissements->count() !== 1) {
            $erreurs[] = 'Le circuit doit compter exactement une phase « Décaissement ».';
        } elseif ($phases->last()->type !== 'decaissement') {
            $erreurs[] = 'La phase « Décaissement » doit être la dernière.';
        }
        foreach (['engagement', 'ordonnancement'] as $type) {
            if ($phases->where('type', $type)->count() > 1) {
                $erreurs[] = 'Une seule phase « '.CircuitPhase::TYPES[$type].' » par circuit.';
            }
        }

        return $erreurs;
    }

    /** Publie le brouillon : il devient la version en vigueur, la précédente est retirée. */
    public function publier(CircuitVersion $version, User $user): void
    {
        $this->exiger($user);
        DB::transaction(function () use ($version, $user) {
            $c = $this->verrouiller($version->circuit_id);
            $v = $this->brouillon($version);
            $erreurs = $this->anomalies($v);
            RegleMetier::si($erreurs !== [], $erreurs[0] ?? '');
            $c->versions()->where('statut', 'publiee')->get()->each->update(['statut' => 'retiree', 'retiree_le' => now()]);
            $v->update(['statut' => 'publiee', 'publiee_le' => now(), 'publiee_par' => $user->id]);
        });
    }

    /** Rend le circuit actif pour sa portée ; l'ancien circuit actif de cette portée devient inactif. */
    public function activer(Circuit $circuit, User $user): void
    {
        $this->exiger($user);
        DB::transaction(function () use ($circuit) {
            $c = $this->verrouiller($circuit->id);
            RegleMetier::si($c->versionPubliee() === null, 'Publiez d\'abord une version de ce circuit.');
            Circuit::where('portee', $c->portee)->where('actif', true)->where('id', '!=', $c->id)->lockForUpdate()->get()->each->update(['actif' => false]);
            $c->update(['actif' => true]);
        });
    }

    private static function champs(array $d): array
    {
        return ['libelle' => trim($d['libelle']), 'type' => $d['type'], 'validation_requise' => (bool) ($d['validation_requise'] ?? false),
            'pieces_requises' => array_values($d['pieces_requises'] ?? []) ?: null];
    }
}
