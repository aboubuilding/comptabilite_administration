<x-layouts.app titre="Choisir l'engagement à mandater" :fil="['Mandatements' => route('mandatements.index')]">
    <x-carte :corps="false"><table class="table table-hover"><thead><tr><th>Engagement</th><th>Objet</th><th>Bénéficiaire</th><th class="montant">Reste à mandater</th><th></th></tr></thead><tbody>
        @forelse ($candidats as $c)<tr><td>{{ $c['e']->reference }}</td><td>{{ $c['e']->objet }}</td><td>{{ $c['e']->beneficiaire }}</td><td class="montant">@montant($c['reste'])</td><td><a class="btn btn-sm btn-primary" href="{{ route('mandatements.create', ['engagement_id' => $c['e']->id]) }}"><i aria-hidden="true" class="bi bi-file-earmark-check"></i> Mandater</a></td></tr>
        @empty<tr><td colspan="5" class="text-muted">Aucun engagement n'a de reste à mandater.</td></tr>@endforelse
    </tbody></table></x-carte>
</x-layouts.app>
