@use('App\Support\Argent')
<x-layouts.app titre="Tableau de bord de la plateforme">
    <div class="row g-2 mb-3">
        <x-kpi libelle="Organisations actives" :valeur="$par_statut['active']" :detail="$par_statut['suspendue'].' suspendue(s) · '.$par_statut['refusee'].' refusée(s)'" :lien="route('plateforme.organisations.index', ['statut' => 'active'])" />
        <x-kpi libelle="En attente d'approbation" :valeur="$par_statut['en_attente']" :lien="route('plateforme.organisations.index', ['statut' => 'en_attente'])" />
        <x-kpi libelle="Connexions (7 jours)" :valeur="$activite['connexions']" :detail="$activite['echecs'].' échec(s)'" />
        <x-kpi libelle="Actions de l'administrateur général (7 jours)" :valeur="$activite['actions_administrateur']" :detail="$activite['entrees'].' entrée(s) dans une organisation'" :lien="route('plateforme.journal', ['administrateur_general' => 1])" />
    </div>
    <div class="row g-2 mb-3">
        <x-kpi libelle="Crédits (toutes organisations)" :valeur="Argent::format($totaux['credit'])" col="col-6 col-lg-3" />
        <x-kpi libelle="Engagé" :valeur="Argent::format($totaux['engage'])" col="col-6 col-lg-3" />
        <x-kpi libelle="Décaissé" :valeur="Argent::format($totaux['paye'])" :detail="'Taux de décaissement : '.Argent::formatTaux($totaux['taux_decaissement'])" col="col-6 col-lg-3" />
        <x-kpi libelle="Saisies en attente" :valeur="Argent::format($totaux['attente'])" detail="Réservé, hors cumul" col="col-6 col-lg-3" />
    </div>
    @if ($a_approuver->isNotEmpty())
        <x-carte titre="Demandes à traiter" :corps="false">
            <table class="table table-sm" data-testid="a-approuver"><tbody>
                @foreach ($a_approuver as $o)<tr><td>{{ $o->nom }} <span class="small text-muted">{{ $o->sigle }} · {{ $o->created_at->format('d/m/Y') }}</span></td><td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('plateforme.organisations.show', $o->id) }}"><i aria-hidden="true" class="bi bi-folder2-open"></i> Examiner</a></td></tr>@endforeach
            </tbody></table>
        </x-carte>
    @endif
    <x-carte titre="Exécution par organisation (tous exercices)" :corps="false" class="mt-3">
        <table class="table table-sm table-hover" data-testid="par-organisation">
            <thead><tr><th>Organisation</th><th class="montant">PTBA</th><th class="montant">Dépenses</th><th class="montant">Utilisateurs actifs</th><th class="montant">Crédits</th><th class="montant">Engagé</th><th class="montant">Décaissé</th><th class="montant">Tx décais.</th><th class="montant">En attente</th><th></th></tr></thead>
            <tbody>
            @forelse ($organisations as $r)
                <tr><td>{{ $r['organisation']->nom }} <span class="small text-muted">{{ $r['organisation']->sigle }}</span></td><td class="montant">{{ $r['ptbas'] }}</td><td class="montant">{{ $r['depenses'] }}</td><td class="montant">{{ $r['utilisateurs_actifs'] }}</td>
                    <td class="montant">@nombre($r['totaux']['credit'])</td><td class="montant">@nombre($r['totaux']['engage'])</td><td class="montant">@nombre($r['totaux']['paye'])</td><td class="montant">@taux($r['totaux']['taux_decaissement'])</td><td class="montant">{{ $r['en_attente'] }}</td>
                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('plateforme.organisations.show', $r['organisation']->id) }}"><i aria-hidden="true" class="bi bi-folder2-open"></i> Ouvrir</a></td></tr>
            @empty
                <tr><td colspan="10" class="text-muted">Aucune organisation active.</td></tr>
            @endforelse
            <tr class="total"><td>TOTAL</td><td></td><td></td><td></td><td class="montant" data-testid="total-credit">@nombre($totaux['credit'])</td><td class="montant" data-testid="total-engage">@nombre($totaux['engage'])</td><td class="montant" data-testid="total-paye">@nombre($totaux['paye'])</td><td class="montant">@taux($totaux['taux_decaissement'])</td><td></td><td></td></tr>
            </tbody>
        </table>
    </x-carte>
    <x-carte titre="Dernières actions de l'administrateur général" :corps="false" class="mt-3">
        <table class="table table-sm"><tbody>
            @forelse ($recent as $e)<tr><td class="text-nowrap small">{{ $e->created_at->format('d/m/Y H:i') }}</td><td>{{ $e->utilisateur?->name }}</td><td>{{ $e->action }}</td><td class="small text-muted">{{ $e->organisation?->sigle }}</td></tr>@empty<tr><td class="text-muted">Aucune action.</td></tr>@endforelse
        </tbody></table>
    </x-carte>
    <p class="small text-muted">Les taux de l'ensemble sont calculés sur les montants cumulés des organisations, jamais en moyenne de taux. Chaque consultation de cette page est journalisée.</p>
</x-layouts.app>
