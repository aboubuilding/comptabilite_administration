@php $lien = fn ($extra = []) => route('situation', ['ptba_id' => $ptba->id, 'exercice_id' => $ptba->exercice_id, 'par' => 'ligne'] + $extra); @endphp
<div class="row g-2 mb-3">
    <x-kpi libelle="Budget total" :valeur="\App\Support\Argent::format($version->budget_total)" :detail="$initial ? 'Initial figé : '.\App\Support\Argent::format($initial->budget_total) : null" />
    <x-kpi libelle="Engagé" :valeur="\App\Support\Argent::format($totaux['engage'])" :detail="\App\Support\Argent::formatTaux($totaux['taux_engagement']).' des crédits'" :lien="$lien()" />
    <x-kpi libelle="Ordonnancé" :valeur="\App\Support\Argent::format($totaux['mandate'])" :detail="\App\Support\Argent::formatTaux($totaux['taux_mandatement']).' · / engagé : '.\App\Support\Argent::formatTaux($totaux['mandate_sur_engage'])" :lien="$lien()" />
    <x-kpi libelle="Décaissé" :valeur="\App\Support\Argent::format($totaux['paye'])" :detail="\App\Support\Argent::formatTaux($totaux['taux_decaissement']).' · / ordonnancé : '.\App\Support\Argent::formatTaux($totaux['decaisse_sur_mandate'])" :lien="$lien()" />
    <x-kpi libelle="Solde disponible" :valeur="\App\Support\Argent::format($totaux['disponible'])" />
    <x-kpi libelle="Exécution physique" :valeur="\App\Support\Argent::formatTaux($tauxPhysique)" detail="Résultats attendus, pondérés par le coût des activités" :lien="route('suivi', ['ptba_id' => $ptba->id, 'exercice_id' => $ptba->exercice_id])" />
    <x-kpi libelle="Activités en retard" :valeur="$activites->where('en_retard', true)->count()" :lien="route('activites', ['ptba_id' => $ptba->id, 'retard' => 1, 'exercice_id' => $ptba->exercice_id])" />
</div>
