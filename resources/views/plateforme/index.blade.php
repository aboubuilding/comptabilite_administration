<x-layouts.app titre="Organisations">
    <x-filtres>
        <x-champ nom="statut" libelle="Statut" :options="\App\Models\Organisation::STATUTS" :valeur="request('statut')" vide="Tous" col="col-md-3" />
    </x-filtres>
    <x-carte :corps="false">
        <table class="table table-hover align-middle">
            <thead><tr><th>Organisation</th><th>Sigle</th><th>Demande</th><th>Comptes</th><th>Statut</th><th></th></tr></thead>
            <tbody>
            @forelse ($organisations as $o)
                <tr><td>{{ $o->nom }}</td><td>{{ $o->sigle }}</td><td>{{ $o->type_demande === 'demonstration' ? 'Démonstration' : 'Inscription' }} · {{ $o->created_at->format('d/m/Y') }}</td><td>{{ $o->users_count }}</td>
                    <td><x-statut :statut="$o->statut" :libelles="\App\Models\Organisation::STATUTS" /></td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('plateforme.organisations.show', $o->id) }}"><i aria-hidden="true" class="bi bi-folder2-open"></i> Ouvrir</a></td></tr>
            @empty
                <tr><td colspan="6" class="text-muted">Aucune organisation.</td></tr>
            @endforelse
            </tbody>
        </table>
    </x-carte>
    {{ $organisations->links() }}
</x-layouts.app>
