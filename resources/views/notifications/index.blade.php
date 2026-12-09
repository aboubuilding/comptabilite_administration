<x-layouts.app titre="Notifications">
    <x-slot:actions>
        @if (auth()->user()->unreadNotifications()->count())
            <form method="POST" action="{{ route('notifications.lues') }}" data-ajax>@csrf<button class="btn btn-sm btn-outline-primary"><i aria-hidden="true" class="bi bi-check2-all"></i> Tout marquer comme lu</button></form>
        @endif
    </x-slot:actions>
    <x-carte :corps="false">
        <ul class="list-group list-group-flush" data-testid="notifications">
            @forelse ($notifications as $n)
                @php $d = $n->data; @endphp
                <li class="list-group-item d-flex justify-content-between gap-2 {{ $n->read_at ? 'text-muted' : 'fw-semibold' }}">
                    <span><span class="badge text-bg-{{ ($d['genre'] ?? '') === 'rejetee' ? 'danger' : (($d['genre'] ?? '') === 'validee' ? 'success' : 'warning') }}">{{ \App\Notifications\SaisieNotification::TYPES[$d['genre'] ?? ''] ?? 'Information' }}</span>
                        {{ $d['message'] ?? '' }}@if (isset($d['operation_id'])) <a href="{{ route('depenses.show', $d['operation_id']) }}">{{ $d['reference'] ?? 'Voir' }}</a>@endif</span>
                    <span class="small text-muted text-nowrap">{{ $n->created_at->format('d/m/Y H:i') }}</span>
                </li>
            @empty
                <li class="list-group-item text-muted">Aucune notification.</li>
            @endforelse
        </ul>
    </x-carte>
    {{ $notifications->links() }}
</x-layouts.app>
