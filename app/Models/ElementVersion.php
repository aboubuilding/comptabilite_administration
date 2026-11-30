<?php

namespace App\Models;

use App\Models\Concerns\AvecPieces;
use App\Support\Audit\Auditable;

class ElementVersion extends Modele
{
    use Auditable, AvecPieces;

    protected $table = 'ptba_element_versions';

    public const STATUTS_EXECUTION = ['non_demarree' => 'Non démarrée', 'en_cours' => 'En cours', 'suspendue' => 'Suspendue', 'terminee' => 'Terminée'];

    protected $casts = ['date_debut' => 'date', 'date_fin' => 'date', 'cible_annuelle' => 'decimal:2', 'budget' => 'decimal:2', 'sans_cout' => 'boolean', 'non_planifiee' => 'boolean', 'inscrit_pip' => 'boolean'];

    /** Identifiant de l'activité qui porte l'élément (lui-même ou un ancêtre) dans une version. */
    public static function activiteDe(?int $versionId, ?int $elementId): ?int
    {
        if (! $versionId || ! $elementId) {
            return null;
        }
        $noeuds = self::with('element')->where('ptba_version_id', $versionId)->get()->keyBy('ptba_element_id');
        for ($n = $noeuds->get($elementId); $n; $n = $noeuds->get($n->parent_element_id)) {
            if ($n->element->type === 'activite') {
                return $n->ptba_element_id;
            }
        }

        return null;
    }

    public function element()
    {
        return $this->belongsTo(PtbaElement::class, 'ptba_element_id');
    }

    public function version()
    {
        return $this->belongsTo(PtbaVersion::class, 'ptba_version_id');
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }
}
