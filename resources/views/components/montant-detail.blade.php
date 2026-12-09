@props(['mesure', 'valeur', 'filtres', 'extra' => []])
@use('App\Support\Argent')
{{-- Montant cliquable : ouvre la liste des saisies qui le composent, sous les mêmes filtres. --}}
@if (Argent::d($valeur)->isZero())@nombre($valeur)@else<a href="{{ route('situation.detail', \App\Services\Reporting\SituationService::url($filtres, $extra + ['mesure' => $mesure])) }}" data-testid="detail-{{ $mesure }}" title="Voir le détail">@nombre($valeur)</a>@endif
