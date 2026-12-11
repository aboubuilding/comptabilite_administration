<?php

namespace App\Http\Requests;

use App\Models\Evenement;
use App\Services\PieceJointeService;
use App\Support\Pieces;
use App\Support\Regles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Saisie d'une phase d'une dépense ; les champs utiles dépendent du type de la phase (contrôlés par le service). */
class EvenementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public static function reglesSaisie(): array
    {
        return [
            // Un montant seul, ou un montant par source de financement (dépense ventilée).
            'montant' => ['required_without:montants', 'nullable', 'string', 'max:30'],
            'montants' => ['nullable', 'array', 'max:50'],
            'montants.*' => ['nullable', 'string', 'max:30'],
            'date_evenement' => ['required', 'date'],
            'devise_id' => ['nullable', Regles::existe('devises')],
            'taux' => ['nullable', 'string', 'max:20'],
            'facture_id' => ['nullable', Regles::existe('factures')],
            'compte_tresorerie_id' => ['nullable', Regles::existe('comptes_tresorerie')],
            'mode_paiement' => ['nullable', Rule::in(array_keys(Evenement::MODES_PAIEMENT))],
            'reference_transaction' => ['nullable', 'string', 'max:100'],
            'service_fait_le' => ['nullable', 'date'],
            'observations' => ['nullable', 'string', 'max:3000'],
            'pieces' => ['nullable', 'array'],
            'pieces.*' => ['nullable', 'file', 'max:'.PieceJointeService::TAILLE_MAX_KO],
            'jeton' => ['nullable', 'string', 'max:64'],
        ];
    }

    public static function libelles(): array
    {
        return ['date_evenement' => 'date', 'devise_id' => 'devise', 'taux' => 'taux de change', 'compte_tresorerie_id' => 'compte de trésorerie', 'mode_paiement' => 'mode de paiement',
            'reference_transaction' => 'référence de la transaction', 'service_fait_le' => 'date du service fait', 'pieces.*' => 'pièce', 'montants.*' => 'montant'];
    }

    public function rules(): array
    {
        return self::reglesSaisie();
    }

    public function attributes(): array
    {
        return self::libelles();
    }

    /** Fichiers téléversés, par catégorie connue. */
    public function fichiers(): array
    {
        return array_intersect_key((array) $this->file('pieces', []), Pieces::CATEGORIES);
    }
}
