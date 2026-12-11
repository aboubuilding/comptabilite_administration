@use('App\Support\Argent')
<x-layouts.app titre="Saisies à valider">
    <p class="text-muted">Saisies d'une phase du circuit qui exige une validation. Tant qu'elle n'est pas validée, une saisie réserve son montant mais ne compte pas. Vous ne pouvez pas valider vos propres saisies.</p>
    <x-carte titre="À valider" :corps="false">
        <form method="POST" action="{{ route('validations.lot') }}" data-ajax id="formulaire-lot">
            @csrf<input type="hidden" name="action" value="valider">
            <table class="table table-sm table-hover align-middle" data-testid="a-valider-liste">
                <thead><tr><th><input type="checkbox" class="form-check-input" data-tout-cocher="#formulaire-lot" aria-label="Tout sélectionner"></th><th>Dépense</th><th>Phase</th><th>Source(s)</th><th>Auteur</th><th>Date</th><th class="montant">Montant (FCFA)</th><th>Saisi</th><th></th></tr></thead>
                <tbody>
                @forelse ($aValider as $e)
                    <tr>
                        <td><input type="checkbox" class="form-check-input" name="ids[]" value="{{ $e->id }}" aria-label="Sélectionner {{ $e->operation->reference }}" data-testid="choix-{{ $e->id }}"></td>
                        <td><a href="{{ route('depenses.show', $e->operation_id) }}">{{ $e->operation->reference }}</a><div class="small text-muted">{{ $e->operation->objet }} — {{ $e->operation->beneficiaire }}</div></td>
                        <td>{{ $e->phase?->libelle }}@if ($e->nature !== 'realisation') <span class="badge text-bg-info">{{ \App\Models\Evenement::NATURES[$e->nature] }}</span>@endif</td>
                        <td class="small">{{ $e->codes }}</td><td>{{ $e->saisisseur?->name }}</td><td>@date($e->date_evenement)</td><td class="montant">@nombre($e->total)</td>
                        <td class="small">@if ($e->devise && $e->devise->code !== \App\Models\Devise::REFERENCE){{ Argent::formatDevise($e->total_devise, $e->devise->code) }}@endif</td>
                        <td><a class="btn btn-sm btn-outline-secondary" href="{{ route('depenses.show', $e->operation_id) }}"><i aria-hidden="true" class="bi bi-eye"></i> Examiner</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-muted">Aucune saisie en attente de votre validation.</td></tr>
                @endforelse
                </tbody>
            </table>
            @if ($aValider->isNotEmpty())
                <div class="p-3 d-flex flex-wrap gap-2 align-items-end border-top">
                    <button data-action-lot="valider" class="btn btn-success" data-confirm="Valider les saisies sélectionnées ? Elles compteront dès maintenant."><i aria-hidden="true" class="bi bi-check2-circle"></i> Valider la sélection</button>
                    <div class="d-flex gap-2 align-items-end">
                        <div><label for="motif-lot" class="form-label small mb-0">Motif du rejet</label><input id="motif-lot" name="motif" class="form-control form-control-sm" maxlength="255"></div>
                        <button data-action-lot="rejeter" class="btn btn-outline-danger"><i aria-hidden="true" class="bi bi-x-octagon"></i> Rejeter la sélection</button>
                    </div>
                </div>
            @endif
        </form>
    </x-carte>
    @if ($miennes->isNotEmpty())
        <x-carte titre="Mes saisies en attente (validées par une autre personne)" :corps="false" class="mt-3">
            <table class="table table-sm" data-testid="miennes"><tbody>
                @foreach ($miennes as $e)<tr><td><a href="{{ route('depenses.show', $e->operation_id) }}">{{ $e->operation->reference }}</a> <span class="small text-muted">{{ $e->phase?->libelle }}</span></td><td class="montant">@nombre($e->total)</td></tr>@endforeach
            </tbody></table>
        </x-carte>
    @endif
</x-layouts.app>
