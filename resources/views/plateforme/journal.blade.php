<x-layouts.app titre="Journal de la plateforme">
    <x-carte :corps="false">
        <table class="table table-sm">
            <thead><tr><th>Date</th><th>Utilisateur</th><th>Organisation</th><th>Action</th><th>Motif</th></tr></thead>
            <tbody>@foreach ($entrees as $j)<tr><td>{{ $j->created_at->format('d/m/Y H:i') }}</td><td>{{ $j->utilisateur?->name ?? '—' }}</td><td>{{ $j->organisation?->sigle }}</td><td>{{ str_replace('_', ' ', $j->action) }}</td><td>{{ $j->motif }}</td></tr>@endforeach</tbody>
        </table>
    </x-carte>
    {{ $entrees->links() }}
</x-layouts.app>
