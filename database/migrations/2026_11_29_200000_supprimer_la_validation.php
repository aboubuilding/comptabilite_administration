<?php

use App\Models\ElementVersion;
use App\Models\PtbaVersion;
use App\Services\Ptba\EnveloppeComposante;
use App\Support\Argent;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Application de reporting (demande du 29/11/2026) : suppression de la validation, hiérarchie
 * composantes → activités, enveloppes de composante, trois profils.
 *
 * Aucune dépense n'est effacée et les montants comptés ne changent pas : ce qui n'était pas validé
 * (donc pas compté) est marqué « annulé » avec un motif. Les tables de l'ancien circuit sont conservées.
 */
return new class extends Migration
{
    private const MOTIF = 'Non validée lors de la suppression de la validation (29/11/2026)';

    public function up(): void
    {
        Schema::table('ptba_element_versions', fn (Blueprint $t) => $t->decimal('budget', 18, 2)->nullable()->after('libelle'));

        DB::transaction(function () {
            $this->saisies();
            $this->ptbas();
            $this->hierarchie();
            $this->resultatsAttendus();
            $this->enveloppes();
            $this->profils();
            DB::table('livrables')->where('statut', 'valide')->update(['statut' => 'remis']);
            DB::table('livrables')->where('statut', 'rejete')->update(['statut' => 'attendu']);
            DB::table('lignes_budgetaires')->whereNull('ptba_id')->whereIn('id', DB::table('credits')->whereNull('ptba_version_id')->select('ligne_budgetaire_id'))->update(['statut' => 'validee']);
            DB::table('lignes_budgetaires')->update(['credits_proposes' => null]);
        });
    }

    private function saisies(): void
    {
        foreach (['engagements', 'degagements', 'mandatements', 'mobilisations', 'decaissements'] as $table) {
            // Un paiement seulement autorisé n'était pas décaissé.
            $nonComptes = array_merge(['brouillon', 'soumis', 'en_attente', 'rejete'], $table === 'decaissements' ? ['valide'] : []);
            DB::table($table)->whereIn('statut', $nonComptes)->update([
                'statut' => 'annule', 'motif_annulation' => self::MOTIF, 'annule_le' => now(), 'soumis_le' => DB::raw('COALESCE(soumis_le, NOW())'),
            ]);
        }
    }

    private function ptbas(): void
    {
        foreach (DB::table('ptbas')->get() as $p) {
            $vigueur = $p->version_en_vigueur_id;
            if (! $vigueur) {
                $vigueur = DB::table('ptba_versions')->where('ptba_id', $p->id)->orderByDesc('numero')->value('id');
                DB::table('ptba_versions')->where('id', $vigueur)->update(['statut' => 'en_vigueur']);
            }
            DB::table('ptba_versions')->where('ptba_id', $p->id)->where('id', '!=', $vigueur)->whereIn('statut', ['preparation', 'soumise', 'rejetee'])->update(['statut' => 'abandonnee']);
            DB::table('ptbas')->where('id', $p->id)->update([
                'version_en_vigueur_id' => $vigueur,
                'statut' => in_array($p->statut, ['cloture', 'archive'], true) ? $p->statut : 'en_execution',
            ]);
        }
    }

    /** Axes, objectifs, opérations et tâches disparaissent : leurs contenus remontent au niveau conservé. */
    private function hierarchie(): void
    {
        $types = DB::table('ptba_elements')->pluck('type', 'id');
        $conserve = fn (?int $id) => $id !== null && in_array($types[$id] ?? null, ['composante', 'activite'], true);

        // Lignes et résultats attendus d'une opération ou d'une tâche → son activité.
        $parents = DB::table('ptba_element_versions')->orderBy('ptba_version_id')->pluck('parent_element_id', 'ptba_element_id');
        foreach ($types as $id => $type) {
            if (! in_array($type, ['operation', 'tache'], true)) {
                continue;
            }
            for ($a = $parents[$id] ?? null; $a && ($types[$a] ?? null) !== 'activite'; $a = $parents[$a] ?? null);
            if ($a) {
                DB::table('lignes_budgetaires')->where('ptba_element_id', $id)->update(['ptba_element_id' => $a]);
                DB::table('indicateurs')->where('ptba_element_id', $id)->update(['ptba_element_id' => $a]);
            }
        }
        DB::table('engagements')->whereNotNull('operation_element_id')->update(['operation_element_id' => null]);

        foreach (DB::table('ptba_versions')->get() as $version) {
            $noeuds = DB::table('ptba_element_versions')->where('ptba_version_id', $version->id)->get()->keyBy('ptba_element_id');
            foreach ($noeuds as $n) {
                if (! $conserve($n->ptba_element_id)) {
                    continue;
                }
                for ($parent = $n->parent_element_id; $parent && ! $conserve($parent); $parent = $noeuds[$parent]->parent_element_id ?? null);
                if ($parent !== $n->parent_element_id) {
                    DB::table('ptba_element_versions')->where('id', $n->id)->update(['parent_element_id' => $parent]);
                }
            }
            $retires = $noeuds->reject(fn ($n) => $conserve($n->ptba_element_id))->pluck('id');
            DB::table('ptba_element_versions')->whereIn('id', $retires)->delete();
        }
        $this->abriterLesActivites();
    }

    /** Une activité placée directement sous le PTBA reçoit une composante à renommer. */
    private function abriterLesActivites(): void
    {
        foreach (DB::table('ptbas')->get() as $p) {
            $composante = null;
            foreach (DB::table('ptba_versions')->where('ptba_id', $p->id)->pluck('id') as $version) {
                $orphelines = DB::table('ptba_element_versions as v')->join('ptba_elements as e', 'e.id', '=', 'v.ptba_element_id')
                    ->where('v.ptba_version_id', $version)->where('e.type', 'activite')->whereNull('v.parent_element_id')->pluck('v.id');
                if ($orphelines->isEmpty()) {
                    continue;
                }
                $composante ??= DB::table('ptba_elements')->insertGetId(['organisation_id' => $p->organisation_id, 'ptba_id' => $p->id, 'type' => 'composante', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ptba_element_versions')->insert(['organisation_id' => $p->organisation_id, 'ptba_version_id' => $version, 'ptba_element_id' => $composante,
                    'code' => 'COMP-'.$composante, 'libelle' => 'Composante à renommer', 'ordre' => 0, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ptba_element_versions')->whereIn('id', $orphelines)->update(['parent_element_id' => $composante]);
            }
        }
    }

    /** Le texte libre « résultat attendu » est conservé dans la description. */
    private function resultatsAttendus(): void
    {
        foreach (DB::table('ptba_element_versions')->whereNotNull('resultat_attendu')->where('resultat_attendu', '!=', '')->get() as $n) {
            DB::table('ptba_element_versions')->where('id', $n->id)->update([
                'description' => trim($n->description."\nRésultat attendu : ".$n->resultat_attendu), 'resultat_attendu' => null,
            ]);
        }
    }

    /** Enveloppe initiale de chaque composante : ce qu'elle porte déjà (activités, ou TDR et marchés s'ils sont plus élevés). */
    private function enveloppes(): void
    {
        foreach (DB::table('ptba_versions')->get(['id', 'organisation_id']) as $v) {
            Tenant::pour($v->organisation_id, function () use ($v) {
                $version = PtbaVersion::findOrFail($v->id);
                // Plusieurs passes : l'enveloppe d'une sous-composante compte chez sa parente.
                for ($passe = 0; $passe < 6; $passe++) {
                    foreach (app(EnveloppeComposante::class)->situation($version) as $s) {
                        DB::table('ptba_element_versions')->where('id', $s['noeud']->id)->update(['budget' => Argent::max($s['reparti'], $s['execution'])]);
                    }
                }
            });
        }
    }

    /** Trois profils par organisation ; chaque utilisateur reçoit le plus proche de ses anciens droits. */
    private function profils(): void
    {
        $profils = config('droits.profils');
        $correspondance = ['administrateur' => 'administrateur', 'directeur' => 'directeur', 'responsable_direction' => 'directeur', 'auditeur' => 'directeur'];
        $priorite = ['directeur' => 1, 'comptable' => 2, 'administrateur' => 3];

        foreach (DB::table('organisations')->whereNotNull('activee_le')->pluck('id') as $org) {
            $roles = [];
            foreach ($profils as $code => [$libelle, $permissions]) {
                $id = DB::table('roles')->where('organisation_id', $org)->where('code', $code)->value('id')
                    ?? DB::table('roles')->insertGetId(['organisation_id' => $org, 'code' => $code, 'libelle' => $libelle, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('roles')->where('id', $id)->update(['libelle' => $libelle]);
                DB::table('role_permission')->where('role_id', $id)->delete();
                DB::table('role_permission')->insert(array_map(fn ($p) => ['role_id' => $id, 'permission' => $p], $permissions));
                $roles[$code] = $id;
            }
            $admin = DB::table('organisations')->where('id', $org)->value('admin_principal_id');
            $affectations = DB::table('affectations_roles as a')->join('roles as r', 'r.id', '=', 'a.role_id')->where('a.organisation_id', $org)->get(['a.user_id', 'r.code'])->groupBy('user_id');
            DB::table('affectations_roles')->where('organisation_id', $org)->delete();
            foreach ($affectations as $user => $anciens) {
                $choix = $anciens->map(fn ($a) => $correspondance[$a->code] ?? 'comptable')->sortByDesc(fn ($c) => $priorite[$c])->first();
                DB::table('affectations_roles')->insert(['organisation_id' => $org, 'user_id' => $user, 'role_id' => $roles[$user === $admin ? 'administrateur' : $choix], 'created_at' => now(), 'updated_at' => now()]);
            }
            $anciens = DB::table('roles')->where('organisation_id', $org)->whereNotIn('id', $roles)->pluck('id');
            DB::table('role_permission')->whereIn('role_id', $anciens)->delete();
            DB::table('roles')->whereIn('id', $anciens)->delete();
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Cette conversion ne s\'annule pas : restaurez la sauvegarde faite avant la migration.');
    }
};
