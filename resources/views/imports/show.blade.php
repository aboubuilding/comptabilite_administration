@use('App\Imports\ImportPtbaService')
<x-layouts.app :titre="'Import : '.$import->nom_fichier" :fil="['Import Excel' => route('imports.index'), $import->ptba->code => route('ptbas.show', $import->ptba)]">
    @php $r = $import->rapport; @endphp
    @if ($r)
        <x-carte titre="Contrôle du fichier">
            @if ($import->format === \App\Imports\FormatMinistere::FORMAT)<p class="small text-muted mb-2"><i aria-hidden="true" class="bi bi-info-circle"></i> Format ministère : chaque ligne Excel est traduite ci-dessous en composantes, activités, lignes budgétaires (une par activité, un crédit par source) et résultats attendus. Les lignes « Résultat » servent à la présentation et ne sont pas importées.</p>@endif
            <p class="mb-2">@foreach ($r['compte'] ?? [] as $type => $n)<span class="badge text-bg-light border">{{ ImportPtbaService::NIVEAUX[$type] ?? 'Niveau inconnu' }} : {{ $n }}</span> @endforeach</p>
            <div class="row g-2 mb-2">
                <x-kpi libelle="Total financé" :valeur="\App\Support\Argent::format($r['total_finance'])" /><x-kpi libelle="Coût total des lignes" :valeur="\App\Support\Argent::format($r['total_cout'])" />
                <x-kpi libelle="Budget total actuel" :valeur="\App\Support\Argent::format($r['budget_actuel'])" /><x-kpi libelle="Erreurs" :valeur="$r['nombre_erreurs']" />
            </div>
            <table class="table table-sm w-auto"><thead><tr><th>Source</th><th class="montant">Montant</th></tr></thead><tbody>@foreach ($r['par_source'] as $s => $m)<tr><td>{{ $s }}</td><td class="montant">@nombre($m)</td></tr>@endforeach</tbody></table>
            @if (! empty($r['etats']))<p class="mb-2" data-testid="etats-import">@foreach (ImportPtbaService::ETATS as $cle => $libelle)@if ($r['etats'][$cle] ?? 0)<span class="badge {{ $cle === 'nouvelle' ? 'text-bg-success' : ($cle === 'maj' ? 'text-bg-warning' : 'text-bg-light border') }}">{{ $libelle }} : {{ $r['etats'][$cle] }}</span> @endif @endforeach</p>@endif
            @foreach ($r['erreurs_globales'] as $e)<div class="alert alert-danger py-1 small">{{ $e }}</div>@endforeach
        </x-carte>
        @if (! empty($r['retraits']) || ! empty($r['resultats_retires']))
            <x-carte titre="Retirés du PTBA (absents du fichier)" :corps="false">
                <table class="table table-sm mb-0" data-testid="retraits"><thead><tr><th>Niveau</th><th>Code</th><th>Intitulé</th></tr></thead><tbody>
                    @foreach ($r['retraits'] ?? [] as $x)<tr class="table-secondary"><td>{{ $x['niveau'] }}</td><td>{{ $x['code'] }}</td><td>{{ $x['libelle'] }}</td></tr>@endforeach
                    @foreach ($r['resultats_retires'] ?? [] as $x)<tr class="table-secondary"><td>Résultat attendu</td><td>{{ $x['activite'] }}</td><td>{{ $x['libelle'] }}</td></tr>@endforeach
                </tbody></table>
            </x-carte>
        @endif
        <x-carte titre="Prévisualisation ligne par ligne" :corps="false">
            <table class="table table-sm" data-testid="previsualisation"><thead><tr><th>Ligne Excel</th><th>Niveau</th><th>Code</th><th>Code parent</th><th>Intitulé</th><th>Source</th><th class="montant">Budget / montant / cible</th><th>Effet</th><th>Contrôle</th></tr></thead><tbody>
                @foreach ($lignes as $l)
                    @php $d = $l->donnees ?? []; @endphp
                    <tr class="{{ $l->erreurs ? 'table-danger' : '' }}"><td>{{ $l->numero }}</td><td>{{ $d['niveau'] ?? '' }}</td><td>{{ $d['code'] ?? '' }}</td><td>{{ $d['parent'] ?? '' }}</td><td>{{ $d['libelle'] ?? '' }}</td><td>{{ $d['source'] ?? '' }}</td>
                        <td class="montant">{{ ($d['montant'] ?? '') ?: (($d['budget'] ?? '') ?: ($d['cible'] ?? '')) }}</td>
                        <td class="small">@if (isset(ImportPtbaService::ETATS[$d['etat'] ?? '']))<span class="badge {{ $d['etat'] === 'nouvelle' ? 'text-bg-success' : ($d['etat'] === 'maj' ? 'text-bg-warning' : 'text-bg-light border') }}">{{ ImportPtbaService::ETATS[$d['etat']] }}</span>@foreach ($d['changements'] ?? [] as $c)<div class="text-muted">{{ $c }}</div>@endforeach @endif</td>
                        <td class="small">@if ($l->erreurs){{ implode(' ', $l->erreurs) }}@elseif (($d['type'] ?? '') === 'marche')<span class="text-muted">Information : non importé</span>@else<i aria-hidden="true" class="bi bi-check-circle text-success"></i> Correcte @endif</td></tr>
                @endforeach
            </tbody></table>
        </x-carte>
    @endif
    @if ($import->statut === 'pret')
        <form method="POST" action="{{ route('imports.valider', $import) }}" data-confirm="{{ empty($r['retraits']) ? 'Importer ces éléments dans le PTBA ?' : 'Importer ces éléments et retirer du PTBA les '.count($r['retraits']).' élément(s) absent(s) du fichier ?' }}">@csrf<button class="btn btn-success btn-lg"><i aria-hidden="true" class="bi bi-check2-all"></i> Importer dans le PTBA</button></form>
    @elseif ($import->statut === 'en_erreur')
        <div class="alert alert-warning">L'import est impossible tant qu'il reste des erreurs. Aucune donnée n'a été écrite dans le PTBA.</div>
    @elseif ($import->statut === 'importe')
        <div class="alert alert-success">Importé le {{ $import->importe_le->format('d/m/Y H:i') }}.</div>
    @endif
</x-layouts.app>
