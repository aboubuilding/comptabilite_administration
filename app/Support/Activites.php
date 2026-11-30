<?php

namespace App\Support;

use App\Models\ElementVersion;
use App\Models\Ptba;
use App\Models\PtbaElement;

/** Activités des versions en vigueur : cibles des TDR et des marchés. */
final class Activites
{
    /** @return array<int, string> identifiant stable de l'activité => « PTBA · code — intitulé » */
    public static function enVigueur(?array $directions = null, ?int $exerciceId = null, array $statuts = ['en_execution']): array
    {
        $ptbas = Ptba::whereIn('statut', $statuts)->whereNotNull('version_en_vigueur_id')
            ->when($directions !== null, fn ($q) => $q->whereIn('direction_id', $directions))
            ->when($exerciceId, fn ($q) => $q->where('exercice_id', $exerciceId))->orderBy('code')->get();
        $noeuds = ElementVersion::with('element')->whereIn('ptba_version_id', $ptbas->pluck('version_en_vigueur_id'))
            ->orderBy('code')->get()->filter(fn ($n) => $n->element->type === 'activite')->groupBy('ptba_version_id');
        $liste = [];
        foreach ($ptbas as $p) {
            foreach ($noeuds->get($p->version_en_vigueur_id, []) as $n) {
                $liste[$n->ptba_element_id] = $p->code.' · '.$n->code.' — '.$n->libelle;
            }
        }

        return $liste;
    }

    /**
     * Libellés courants d'activités, avec leur composante.
     *
     * @return array<int, array{activite: ElementVersion, composante: ?ElementVersion}> par identifiant stable
     */
    public static function libelles(array $elementIds): array
    {
        $elements = PtbaElement::whereIn('id', array_filter($elementIds))->get();
        $ptbas = Ptba::whereIn('id', $elements->pluck('ptba_id')->unique())->get()->keyBy('id');
        $resultat = [];
        foreach ($elements->groupBy('ptba_id') as $ptbaId => $groupe) {
            $version = $ptbas[$ptbaId]->version_en_vigueur_id ?? $ptbas[$ptbaId]->versionCourante()?->id;
            $noeuds = ElementVersion::with('element')->where('ptba_version_id', $version)->get()->keyBy('ptba_element_id');
            foreach ($groupe as $e) {
                if (! $activite = $noeuds->get($e->id)) {
                    continue;
                }
                $composante = $noeuds->get($activite->parent_element_id);
                while ($composante && $composante->element->type !== 'composante') {
                    $composante = $noeuds->get($composante->parent_element_id);
                }
                $resultat[$e->id] = ['activite' => $activite, 'composante' => $composante];
            }
        }

        return $resultat;
    }
}
