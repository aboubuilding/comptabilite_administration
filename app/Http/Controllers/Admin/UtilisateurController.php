<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UtilisateurRequest;
use App\Models\Direction;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Services\UtilisateurService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UtilisateurController extends Controller
{
    public function __construct(private readonly UtilisateurService $service) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', User::class);

        return view('admin.utilisateurs.index', [
            'utilisateurs' => User::query()->deLOrganisation()->with(['direction', 'affectations.role', 'affectations.direction'])
                ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))
                ->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    private function formulaire(User $utilisateur)
    {
        return view('admin.utilisateurs.form', [
            'utilisateur' => $utilisateur,
            'roles' => Role::orderBy('libelle')->pluck('libelle', 'id'),
            'directions' => Direction::orderBy('code')->pluck('libelle', 'id'),
            'services' => Service::orderBy('code')->pluck('libelle', 'id'),
            'profil' => $utilisateur->exists ? $utilisateur->affectations()->value('role_id') : null,
        ]);
    }

    public function create()
    {
        Gate::authorize('create', User::class);

        return $this->formulaire(new User(['actif' => true]));
    }

    public function store(UtilisateurRequest $request)
    {
        $this->service->enregistrer($request->validated(), $request->user());

        return $this->succes('Utilisateur créé.', route('admin.utilisateurs.index'));
    }

    public function edit(User $utilisateur)
    {
        Gate::authorize('update', $utilisateur);

        return $this->formulaire($utilisateur);
    }

    public function update(UtilisateurRequest $request, User $utilisateur)
    {
        $this->service->enregistrer($request->validated(), $request->user(), $utilisateur);

        return $this->succes('Utilisateur mis à jour.', route('admin.utilisateurs.index'));
    }
}
