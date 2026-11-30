<x-layouts.app :titre="$ligne->code.' — '.$ligne->libelle" :fil="['Lignes hors PTBA' => route('lignes-hors.index')]">
    <div class="carte"><div class="carte-corps d-flex gap-3 flex-wrap align-items-center">
        <x-statut :statut="$ligne->statut" :libelles="\App\Models\LigneBudgetaire::STATUTS_HORS" /><span>Exercice {{ $ligne->exercice->annee }}</span><span>{{ $ligne->categorie?->libelle }}</span>
    </div></div>
    <x-carte titre="Exécution par source" :corps="false"><table class="table table-sm"><thead><tr><th>Source</th><th class="montant">Crédits</th><th class="montant">Engagé</th><th class="montant">Disponible</th></tr></thead><tbody>
        @foreach ($sources->filter(fn ($s) => isset($vigueur[$s->id])) as $s)
            @php $x = $parSource[$s->id] ?? null; @endphp
            <tr><td>{{ $s->code }}</td><td class="montant">@nombre($vigueur[$s->id] ?? '0')</td><td class="montant">@nombre($x['engage'] ?? '0')</td><td class="montant">@nombre($x['disponible'] ?? '0')</td></tr>
        @endforeach
    </tbody></table></x-carte>
    @if (! \App\Support\Tenancy\Tenant::lectureSeule())
        @can('hors_ptba.gerer', $ligne)
            <x-carte titre="Modifier la ligne et ses crédits"><form method="POST" action="{{ route('lignes-hors.update', $ligne->id) }}" class="row g-3">@csrf @method('PUT') @include('hors.champs')<div class="col-12"><button class="btn btn-outline-primary"><i aria-hidden="true" class="bi bi-check-lg"></i> Enregistrer les modifications</button></div></form></x-carte>
        @endcan
    @endif
</x-layouts.app>
