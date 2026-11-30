@if (session('succes'))
    <div class="alert alert-success" role="status" data-testid="succes"><i aria-hidden="true" class="bi bi-check-circle"></i> {{ session('succes') }}</div>
@endif
@if (session('erreur'))
    <div class="alert alert-danger" role="alert" data-testid="erreur">
        <i aria-hidden="true" class="bi bi-exclamation-triangle"></i> {{ session('erreur') }}
        @if (session('erreur_details'))<ul class="mb-0 mt-2">@foreach (session('erreur_details') as $d)<li>{{ $d }}</li>@endforeach</ul>@endif
    </div>
@endif
@if ($errors->any())
    <div class="alert alert-danger" role="alert" data-testid="erreurs-saisie"><ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
