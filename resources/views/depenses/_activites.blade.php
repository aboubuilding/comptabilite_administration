{{-- Activités budgétées du PTBA choisi, puis, pour l'activité cochée, le tableau par source de financement. --}}
@if ($lignes->isEmpty())
    <div class="col-12"><div class="alert alert-warning mb-0">Aucun crédit disponible : les activités d'un PTBA en cours doivent d'abord être budgétées.</div></div>
@else
    <div class="col-12">
        <div class="table-responsive" style="max-height: 20rem">
            <table class="table table-sm table-hover align-middle mb-0" data-testid="activites">
                <thead class="sticky-top"><tr><th></th><th>Activité</th><th>Composante</th><th class="montant">Budget</th><th class="montant">Disponible</th></tr></thead>
                <tbody>
                @foreach ($lignes as $l)
                    <tr>
                        <td><input class="form-check-input" type="radio" name="ligne_budgetaire_id" value="{{ $l['id'] }}" id="ligne-{{ $l['id'] }}" data-activite="{{ $l['activite'] }}"
                                   data-libelle="{{ $l['code'] }} — {{ $l['libelle'] }}" data-testid="activite-{{ $l['code'] }}" @checked($ligneChoisie === $l['id'])></td>
                        <td><label class="d-block" for="ligne-{{ $l['id'] }}"><strong>{{ $l['code'] }}</strong> — {{ $l['libelle'] }}</label></td>
                        <td class="small text-muted">{{ $l['composante'] }}</td>
                        <td class="montant">@nombre($l['affecte'])</td><td class="montant fw-bold">@nombre($l['disponible'])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @foreach ($lignes as $l)
        <div class="col-12" data-ventilation="{{ $l['id'] }}">
            <p class="small fw-bold mb-1"><i aria-hidden="true" class="bi bi-cash-coin"></i> Financement de {{ $l['code'] }} — saisissez le montant pris sur chaque source</p>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0" data-testid="sources-{{ $l['code'] }}">
                    <thead><tr><th>Source / bailleur</th><th class="montant">Affecté</th><th class="montant">Décaissé</th><th class="montant">En attente</th>
                        <th class="montant" title="Information : ne réduit pas le disponible">Engagé non décaissé</th><th class="montant">Disponible</th><th style="width: 12rem">Montant pris</th></tr></thead>
                    <tbody>
                    @foreach ($l['sources'] as $s)
                        <tr>
                            <td><strong>{{ $s['code'] }}</strong> <span class="small text-muted">{{ $s['libelle'] }}</span></td>
                            <td class="montant">@nombre($s['affecte'])</td><td class="montant">@nombre($s['decaisse'])</td><td class="montant">@nombre($s['attente'])</td>
                            <td class="montant text-muted">@nombre($s['engage'])</td><td class="montant fw-bold">@nombre($s['disponible'])</td>
                            <td><input class="form-control form-control-sm text-end" inputmode="decimal" name="montants[{{ $s['source_id'] }}]" data-part data-source="{{ $s['code'] }}"
                                       data-disponible="{{ $s['disponible'] }}" aria-label="Montant pris sur {{ $s['code'] }}" data-testid="part-{{ $l['code'] }}-{{ $s['code'] }}">
                                <div class="small text-danger" data-depassement hidden>Dépasse le disponible</div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
@endif
