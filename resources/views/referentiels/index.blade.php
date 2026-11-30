<x-layouts.app :titre="$def['titre']">
    @php
        $gerer = auth()->user()->peut($def['gerer']) && ! \App\Support\Tenancy\Tenant::lectureSeule();
        $colonnes = array_filter($def['champs'], fn ($c) => $c['liste'] ?? false);
        $enModale = count($def['champs']) < 5; // formulaire court : fenêtre modale
    @endphp
    <x-slot:actions>
        @if ($gerer)
            @if ($enModale)<x-bouton-modale cible="ajouter-element" icone="plus-lg">Ajouter</x-bouton-modale>
            @else<a class="btn btn-primary btn-sm" href="{{ route('referentiels.create', $ref) }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Ajouter</a>@endif
        @endif
    </x-slot:actions>
    <x-filtres><x-champ nom="q" libelle="Recherche" :valeur="request('q')" col="col-md-4" /></x-filtres>
    <x-carte :corps="false">
        <table class="table table-hover align-middle" data-testid="referentiel">
            <thead><tr>@foreach ($colonnes as $c)<th>{{ $c['libelle'] }}</th>@endforeach<th>État</th><th></th></tr></thead>
            <tbody>
            @forelse ($elements as $e)
                <tr>
                    @foreach ($colonnes as $nom => $c)
                        @php $v = $e->{$nom}; @endphp
                        <td>@if ($v instanceof \DateTimeInterface){{ $v->format('d/m/Y') }}@elseif (isset($c['options'])){{ collect($c['options'])->get($v, '—') }}@elseif (($c['type'] ?? '') === 'checkbox'){{ $v ? 'Oui' : 'Non' }}@else{{ $v }}@endif</td>
                    @endforeach
                    <td>@if (array_key_exists('actif', $def['champs']))<span class="badge text-bg-{{ $e->actif ? 'success' : 'secondary' }}">{{ $e->actif ? 'Actif' : 'Inactif' }}</span>@endif</td>
                    <td class="text-end text-nowrap">
                        @isset($def['fiche'])<a class="btn btn-sm btn-outline-primary" href="{{ route($def['fiche'], $e->id) }}"><i aria-hidden="true" class="bi bi-eye"></i> Fiche</a>@endisset
                        @if ($gerer)
                            @if ($enModale)
                                <x-bouton-modale :cible="'modifier-element-'.$e->id" icone="pencil" classe="btn btn-sm btn-outline-secondary">Modifier</x-bouton-modale>
                                <x-modale :modale-id="'modifier-element-'.$e->id" :titre="'Modifier — '.$def['titre']" :action="route('referentiels.update', [$ref, $e->id])" methode="PUT">
                                    @include('referentiels.champs', ['element' => $e])
                                </x-modale>
                            @else
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('referentiels.edit', [$ref, $e->id]) }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</a>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="{{ count($colonnes) + 2 }}" class="text-muted">Aucun élément.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
    {{ $elements->links() }}
    @if ($gerer && $enModale)
        <x-modale modale-id="ajouter-element" :titre="'Ajouter — '.$def['titre']" icone="plus-circle" :action="route('referentiels.store', $ref)" bouton="Ajouter">
            @include('referentiels.champs', ['element' => null])
        </x-modale>
    @endif
</x-layouts.app>
