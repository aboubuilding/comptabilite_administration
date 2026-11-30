<x-layouts.app titre="Utilisateurs">
    <x-slot:actions><a class="btn btn-primary btn-sm" href="{{ route('admin.utilisateurs.create') }}"><i aria-hidden="true" class="bi bi-plus-lg"></i> Nouvel utilisateur</a></x-slot:actions>
    <x-filtres><x-champ nom="q" libelle="Recherche" :valeur="request('q')" col="col-md-4" /></x-filtres>
    <x-carte :corps="false">
        <table class="table table-hover align-middle">
            <thead><tr><th>Nom</th><th>Courriel</th><th>Direction</th><th>Profil</th><th>État</th><th></th></tr></thead>
            <tbody>
            @foreach ($utilisateurs as $u)
                <tr><td>{{ $u->name }}<div class="small text-muted">{{ $u->fonction }}</div></td><td>{{ $u->email }}</td><td>{{ $u->direction?->code }}</td>
                    <td>@foreach ($u->affectations as $a)<span class="badge text-bg-light border">{{ $a->role->libelle }}</span> @endforeach</td>
                    <td>{!! $u->actif ? '<span class="badge text-bg-success">Actif</span>' : '<span class="badge text-bg-secondary">Inactif</span>' !!}</td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.utilisateurs.edit', $u) }}"><i aria-hidden="true" class="bi bi-pencil"></i> Modifier</a></td></tr>
            @endforeach
            </tbody>
        </table>
    </x-carte>
    {{ $utilisateurs->links() }}
</x-layouts.app>
