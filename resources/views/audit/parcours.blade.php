<x-layouts.app titre="Parcours d'une dépense">
    <x-filtres :reset="route('audit.parcours')"><x-champ nom="q" libelle="Référence de la dépense ou de la transaction, objet ou bénéficiaire" :valeur="request('q')" col="col-md-8" /></x-filtres>
    <x-carte :corps="false"><table class="table table-hover"><thead><tr><th>Dépense</th><th>Objet</th><th>Rattachement</th><th>Source</th></tr></thead><tbody>
        @forelse ($operations as $o)<tr><td><a href="{{ route('audit.dossier', $o) }}">{{ $o->reference }}</a></td><td>{{ $o->objet }}</td><td>{{ $o->ptba?->code ?? 'Hors PTBA' }}</td><td>{{ $o->codesSources() }}</td></tr>@empty<tr><td colspan="4" class="text-muted">Aucun dossier.</td></tr>@endforelse
    </tbody></table></x-carte>
    {{ $operations->links() }}
</x-layouts.app>
