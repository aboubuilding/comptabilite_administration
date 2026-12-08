<x-layouts.app titre="Import Excel d'un PTBA">
    <x-slot:actions>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('imports.modele') }}"><i aria-hidden="true" class="bi bi-download"></i> Modèle PTBA (format ministère)</a>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('imports.modele', ['format' => 'detaille']) }}"><i aria-hidden="true" class="bi bi-download"></i> Modèle détaillé</a>
        @if ($cibles->isNotEmpty())<x-bouton-modale cible="televerser-import" icone="file-earmark-arrow-up">Téléverser un fichier</x-bouton-modale>@endif
    </x-slot:actions>
    @if ($cibles->isEmpty())
        <div class="alert alert-light border">Aucun PTBA en cours : créez d'abord un PTBA.</div>
    @else
        <div class="alert alert-light border small"><i aria-hidden="true" class="bi bi-info-circle"></i> Deux formats sont reconnus automatiquement : le <strong>format ministère</strong> (composantes, résultats, activités, une colonne par source de financement, indicateurs, mois, acteurs : voir le modèle et sa feuille « Aide ») et le <strong>format détaillé</strong> de l'export d'un PTBA (répartitions par source, lignes budgétaires, programmation financière, TDR). Rien n'est enregistré avant « Importer ».<br><strong>Le fichier décrit tout le PTBA :</strong> chaque élément est reconnu par son code (créé, mis à jour ou inchangé, jamais en double) ; un élément du PTBA absent du fichier est retiré, sauf s'il porte déjà une exécution (l'import est alors refusé). Pour corriger un PTBA, partez de son export Excel.</div>
        <x-modale modale-id="televerser-import" titre="Téléverser un fichier" icone="file-earmark-arrow-up" :action="route('imports.store')" fichiers bouton="Contrôler le fichier" icone-bouton="search">
            <x-champ nom="ptba_id" libelle="PTBA destinataire" :options="$cibles" :valeur="$cible" requis />
            <x-champ nom="fichier" libelle="Classeur .xlsx (5 Mo)" type="file" requis accept=".xlsx" />
            <x-champ nom="maj_budget" libelle="Aligner le budget total et les contributions sur le fichier" type="checkbox" :valeur="1" />
        </x-modale>
    @endif
    <x-carte titre="Historique" :corps="false"><table class="table table-sm"><thead><tr><th>Date</th><th>Fichier</th><th>PTBA</th><th>Statut</th></tr></thead><tbody>
        @forelse ($imports as $i)<tr><td>{{ $i->created_at->format('d/m/Y H:i') }}</td><td><a href="{{ route('imports.show', $i) }}">{{ $i->nom_fichier }}</a></td><td>{{ $i->ptba->code }}</td><td><x-statut :statut="$i->statut" :libelles="['televerse' => 'À analyser', 'en_erreur' => 'En erreur', 'pret' => 'Prêt', 'importe' => 'Importé']" /></td></tr>@empty<tr><td colspan="4" class="text-muted">Aucun import.</td></tr>@endforelse
    </tbody></table></x-carte>
    {{ $imports->links() }}
</x-layouts.app>
