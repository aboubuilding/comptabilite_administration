@use('App\Models\Circuit')
@use('App\Models\CircuitPhase')
<x-layouts.app titre="Circuits de la dépense">
    <x-slot:actions>
        @can('gerer', Circuit::class)<x-bouton-modale cible="nouveau-circuit" icone="plus-circle">Nouveau circuit</x-bouton-modale>@endcan
    </x-slot:actions>
    <div class="alert alert-light border small"><i aria-hidden="true" class="bi bi-info-circle"></i> Un circuit fixe les phases successives d'une dépense, jusqu'au décaissement. Une version publiée ne se modifie plus : pour changer un circuit, créez une nouvelle version, modifiez-la, publiez-la. Les dépenses déjà lancées gardent la version de leur lancement. Un seul circuit est actif par portée. La validation est facultative, phase par phase.</div>
    @foreach (Circuit::PORTEES as $portee => $libellePortee)
        <x-carte :titre="$libellePortee" :corps="false">
            <table class="table align-middle mb-0" data-testid="circuits-{{ $portee }}">
                <thead><tr><th>Code</th><th>Circuit</th><th>État</th><th>Version publiée</th><th>Phases en vigueur</th><th>Brouillon</th></tr></thead>
                <tbody>
                @forelse ($circuits->where('portee', $portee) as $c)
                    @php $publiee = $c->versions->firstWhere('statut', 'publiee'); $brouillon = $c->versions->firstWhere('statut', 'brouillon'); @endphp
                    <tr data-testid="circuit-{{ $c->code }}"><td><a class="fw-bold" href="{{ route('circuits.show', $c) }}">{{ $c->code }}</a></td><td>{{ $c->libelle }}</td>
                        <td>@if ($c->actif)<span class="badge text-bg-success">Actif</span>@else<span class="badge text-bg-light border">Inactif</span>@endif</td>
                        <td>@if ($publiee)v{{ $publiee->numero }} <span class="small text-muted">du @date($publiee->publiee_le)</span>@else<span class="text-muted">aucune</span>@endif</td>
                        <td class="small">{{ $publiee ? $publiee->phases->map(fn ($p) => $p->libelle.($p->validation_requise ? ' (validée)' : ''))->implode(' → ') : '—' }}</td>
                        <td>@if ($brouillon)<span class="badge text-bg-warning">v{{ $brouillon->numero }}</span>@else — @endif</td></tr>
                @empty
                    <tr><td colspan="6" class="text-muted">Aucun circuit.</td></tr>
                @endforelse
                </tbody>
            </table>
        </x-carte>
    @endforeach

    @can('gerer', Circuit::class)
        <x-modale modale-id="nouveau-circuit" titre="Nouveau circuit" icone="plus-circle" :action="route('circuits.store')" bouton="Créer le circuit" ajax>
            <div class="col-12"><h3 class="h6 text-muted">Identification</h3></div>
            <x-champ nom="code" libelle="Code" requis aide="Lettres, chiffres, tirets." />
            <x-champ nom="portee" libelle="Portée" :options="Circuit::PORTEES" requis />
            <x-champ nom="libelle" libelle="Libellé" requis col="col-12" />
            <x-champ nom="description" libelle="Description" type="textarea" col="col-12" />
        </x-modale>
    @endcan
</x-layouts.app>
