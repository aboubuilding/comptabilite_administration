@props(['objet', 'categories' => ['justificatif' => 'Pièce justificative'], 'ajout' => true, 'titre' => 'Pièces jointes'])
@php
    $type = class_basename($objet);
    $service = app(\App\Services\PieceJointeService::class);
    $peutAjouter = $ajout && ! \App\Support\Tenancy\Tenant::lectureSeule() && auth()->user()->peut(\App\Services\PieceJointeService::OBJETS[$type][1], $service->direction($objet));
    $retirable = $peutAjouter && $service->retirable($objet, $objet->getAttributes()['statut'] ?? null);
    $modale = 'joindre-'.strtolower($type).'-'.$objet->getKey();
@endphp
<x-carte :titre="$titre">
    @if ($peutAjouter)
        <x-slot:actions><x-bouton-modale :cible="$modale" icone="paperclip" classe="btn btn-sm btn-outline-primary" data-joindre="1">Joindre une pièce</x-bouton-modale></x-slot:actions>
    @endif
    @forelse ($objet->pieces()->get() as $p)
        <div class="d-flex justify-content-between align-items-center border-bottom py-1 gap-2">
            <div><a href="{{ route('pieces.show', $p) }}"><i aria-hidden="true" class="bi bi-file-earmark-arrow-down"></i> {{ $p->nom_original }}</a>
                <span class="badge text-bg-light border">{{ $categories[$p->categorie] ?? $p->categorie }}</span>
                <span class="small text-muted">{{ number_format($p->taille / 1024, 0, ',', ' ') }} Ko · {{ $p->created_at->format('d/m/Y H:i') }}</span></div>
            @if ($retirable)
                <form method="POST" action="{{ route('pieces.destroy', $p) }}" data-confirm="Retirer cette pièce ?">@csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger" aria-label="Retirer {{ $p->nom_original }}" title="Retirer"><i aria-hidden="true" class="bi bi-trash"></i></button></form>
            @endif
        </div>
    @empty
        <p class="text-muted small mb-0">Aucune pièce.</p>
    @endforelse
</x-carte>
@if ($peutAjouter)
    <x-modale :modale-id="$modale" titre="Joindre une pièce" icone="paperclip" :action="route('pieces.store', [$type, $objet->getKey()])" fichiers bouton="Joindre" icone-bouton="upload">
        <x-champ nom="categorie" libelle="Nature de la pièce" :options="$categories" :vide="false" requis />
        <x-champ nom="fichier" libelle="Fichier (PDF, image, DOCX, XLSX — 10 Mo)" type="file" accept=".pdf,.jpg,.jpeg,.png,.docx,.xlsx" requis />
    </x-modale>
@endif
