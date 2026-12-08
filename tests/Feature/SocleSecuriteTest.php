<?php

use App\Models as M;
use App\Services\Execution\DepenseService;
use App\Services\PieceJointeService;
use App\Services\UtilisateurService;
use App\Support\Droits;
use App\Support\Tenancy\Tenant;
use App\Support\Totp;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Monde;

function connecter($test, string $email, string $mdp = 'Secret@12345')
{
    Tenant::oublier();
    Auth::forgetUser();

    return $test->post('/connexion', ['email' => $email, 'password' => $mdp]);
}

it('inscrit une organisation inactive, activée seulement par le Super Administrateur', function () {
    $this->get('/')->assertOk()->assertSee('Pilotez vos budgets, maîtrisez vos dépenses, mesurez vos performances', false);
    $this->post('/inscription', ['type_demande' => 'inscription', 'nom' => 'Nouvelle Org', 'sigle' => 'NO1', 'admin_nom' => 'Chef', 'admin_email' => 'chef@no.tg', 'password' => 'Secret@12345', 'password_confirmation' => 'Secret@12345'])
        ->assertRedirect('/connexion');
    connecter($this, 'chef@no.tg')->assertSessionHasErrors('email');
    $this->assertGuest();
    $monde = Monde::creer();
    Tenant::oublier();
    $org = M\Organisation::where('sigle', 'NO1')->first();
    $this->actingAs($monde->u['admin'])->post("/plateforme/organisations/{$org->id}/approuver")->assertForbidden();
    Tenant::oublier();
    $this->actingAs($monde->u['super'])->post("/plateforme/organisations/{$org->id}/approuver")->assertRedirect();
    $this->post('/deconnexion');
    connecter($this, 'chef@no.tg')->assertRedirect('/tableau-de-bord');
    Tenant::definir($org->id);
    expect(M\Role::orderBy('code')->pluck('code')->all())->toBe(['administrateur', 'comptable', 'directeur']);
});

it('refuse un mot de passe faible à l\'inscription', function () {
    $this->post('/inscription', ['type_demande' => 'inscription', 'nom' => 'X', 'sigle' => 'X1', 'admin_nom' => 'X', 'admin_email' => 'x@x.tg', 'password' => 'motdepasse', 'password_confirmation' => 'motdepasse'])->assertSessionHasErrors('password');
});

it('limite les tentatives de connexion', function () {
    $m = Monde::creer();
    foreach (range(1, 5) as $i) {
        connecter($this, $m->u['admin']->email, 'mauvais')->assertSessionHasErrors('email');
    }
    connecter($this, $m->u['admin']->email, 'mauvais')->assertStatus(429);
});

it('exige le code à usage unique quand la double authentification est active', function () {
    $m = Monde::creer();
    $secret = Totp::secret();
    $m->u['compta']->forceFill(['totp_secret' => $secret, 'totp_active_le' => now()])->save();
    connecter($this, $m->u['compta']->email)->assertRedirect('/connexion/code');
    $this->assertGuest();
    $this->post('/connexion/code', ['code' => '000000x'])->assertSessionHasErrors('code');
    $code = Totp::code($secret, intdiv(time(), 30));
    $this->post('/connexion/code', ['code' => $code])->assertRedirect('/tableau-de-bord');
    $this->assertAuthenticated();
    expect(Totp::verifier($secret, $code, $m->u['compta']->id))->toBeFalse(); // pas de rejeu
});

it('calcule les codes TOTP conformément à la RFC 6238', function () {
    // Vecteur de test de la RFC : secret ASCII « 12345678901234567890 », t = 59 s.
    expect(Totp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1))->toBe('287082');
});

it('déconnecte un compte désactivé ou une organisation suspendue', function () {
    $m = Monde::creer();
    Tenant::oublier();
    $this->actingAs($m->u['admin'])->get('/tableau-de-bord')->assertOk();
    $m->org->update(['statut' => 'suspendue']);
    Tenant::oublier();
    Auth::forgetUser();
    $this->actingAs(M\User::find($m->u['admin']->id))->get('/tableau-de-bord')->assertRedirect('/connexion');
});

it('donne tout à l\'administrateur, la saisie sans paramètres au comptable et la seule consultation au directeur', function () {
    $m = Monde::creer();
    $page = function (string $profil, string $url) use ($m) {
        Tenant::oublier();
        Auth::forgetUser();

        return $this->actingAs(M\User::find($m->u[$profil]->id))->get($url);
    };
    $page('admin', '/tableau-de-bord')->assertOk()->assertSee('Utilisateurs')->assertSee('Journal d\'audit')->assertSee('Créer un PTBA');
    $page('compta', '/tableau-de-bord')->assertOk()->assertSee('Créer un PTBA')->assertDontSee('Utilisateurs')->assertDontSee('Journal d\'audit')->assertDontSee('Rôles et permissions');
    $page('directeur', '/tableau-de-bord')->assertOk()->assertSee('Plans de travail (PTBA)')->assertSee('Journal d\'audit')->assertDontSee('Créer un PTBA')->assertDontSee('Utilisateurs');
    $page('compta', '/administration/utilisateurs')->assertForbidden();
    $page('compta', '/audit')->assertForbidden();
    foreach (['/ptbas/creer', '/depenses/creer', '/imports', '/administration/utilisateurs', '/administration/organisation'] as $url) {
        expect($page('directeur', $url)->status())->toBe(403, $url);
        expect($page('admin', $url)->status())->toBe(200, $url);
    }
    $catalogue = array_keys(Droits::catalogue());
    Tenant::definir($m->org->id);
    $admin = M\User::find($m->u['admin']->id);
    $directeur = M\User::find($m->u['directeur']->id);
    expect(array_values(array_filter($catalogue, fn ($p) => ! $admin->peut($p))))->toBe([])
        ->and(array_values(array_filter($catalogue, fn ($p) => $directeur->peut($p) && ! preg_match('/\.(consulter|exporter)$/', $p))))->toBe([]);
});

it('attribue à chaque utilisateur un seul profil, que seul l\'administrateur change', function () {
    $m = Monde::creer();
    $roles = M\Role::pluck('id', 'code');
    $donnees = ['name' => 'Nouveau', 'email' => 'nouveau'.$m->org->id.'@test.tg', 'password' => 'Secret@12345', 'actif' => 1, 'role_id' => $roles['comptable']];
    Tenant::oublier();
    $this->actingAs($m->u['compta'])->post('/administration/utilisateurs', $donnees)->assertForbidden();
    Tenant::oublier();
    $this->actingAs($m->u['admin'])->post('/administration/utilisateurs', $donnees)->assertSessionHas('succes');
    $m->activer();
    $nouveau = M\User::where('email', $donnees['email'])->firstOrFail();
    app(UtilisateurService::class)->enregistrer(['role_id' => $roles['directeur']] + $donnees, $m->u['admin'], $nouveau);
    expect(M\AffectationRole::where('user_id', $nouveau->id)->pluck('role_id')->all())->toBe([$roles['directeur']])
        ->and(M\User::find($nouveau->id)->peut('engagements.saisir'))->toBeFalse();
});

it('ne teste jamais le nom d\'un rôle dans le code', function () {
    $fichiers = collect(File::allFiles(app_path()))->merge(File::allFiles(resource_path('views')));
    $roles = array_diff(array_keys(config('droits.profils')), ['administrateur']);
    foreach ($fichiers as $f) {
        foreach ($roles as $role) {
            expect(str_contains($f->getContents(), "'$role'"))->toBeFalse("Le code « $role » apparaît dans {$f->getFilename()}");
        }
    }
});

it('contrôle le type réel des pièces et les stocke hors du dossier public', function () {
    $m = Monde::creer();
    $ptba = $m->ptba();
    $e = M\Evenement::where('operation_id', $m->depense($ptba, '1000')->id)->firstOrFail();
    $u = $m->u['compta'];
    $service = app(PieceJointeService::class);
    $faux = tempnam(sys_get_temp_dir(), 'x');
    file_put_contents($faux, "<?php echo 'pirate';");
    refuse(fn () => $service->ajouter($e, new UploadedFile($faux, 'facture.pdf', 'application/pdf', null, true), 'justificatif', $u), 'ne correspond pas');
    refuse(fn () => $service->ajouter($e, new UploadedFile($faux, 'script.php', null, null, true), 'justificatif', $u), 'non autorisé');
    $m->piece($e, 'justificatif', $u);
    $piece = $e->pieces()->first();
    expect($piece->chemin)->toStartWith("organisations/{$m->org->id}/")->and(Storage::disk('local')->exists($piece->chemin))->toBeTrue()->and($piece->empreinte)->toHaveLength(64);
    $m->activer();
    app(DepenseService::class)->corriger($e, 'annulation', ['date_evenement' => $m->jour('05-01'), 'motif' => 'Erreur de saisie'], $u);
    refuse(fn () => $service->retirer($piece, $u), 'sont conservées');
});

it('envoie les en-têtes de sécurité', function () {
    $r = $this->get('/connexion');
    $r->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($r->headers->get('Content-Security-Policy'))->toContain("script-src 'self'");
});

it('interdit les données de démonstration en production', function () {
    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new DemoSeeder)->run())->toThrow(RuntimeException::class);
});

it('bloque le Super Administrateur hors de l\'espace d\'une organisation et protège l\'administrateur principal', function () {
    $m = Monde::creer();
    refuse(fn () => app(UtilisateurService::class)->enregistrer(['name' => 'A', 'email' => $m->u['admin']->email, 'actif' => false, 'role_id' => M\Role::value('id')], $m->u['admin'], $m->u['admin']), 'ne peut pas être désactivé');
    Tenant::oublier();
    $this->actingAs($m->u['super'])->get('/tableau-de-bord')->assertRedirect('/plateforme/organisations');
    expect(M\Operation::count())->toBe(0); // sans contexte : fermé par défaut
});

it('crée le premier Super Administrateur en ligne de commande, avec un mot de passe robuste', function () {
    $this->artisan('ptba:super-admin', ['email' => 'root@plateforme.tg', 'nom' => 'Racine'])->expectsQuestion('Mot de passe (10 caractères, majuscules, minuscules et chiffres)', 'faible')->assertExitCode(1);
    $this->artisan('ptba:super-admin', ['email' => 'root@plateforme.tg', 'nom' => 'Racine'])->expectsQuestion('Mot de passe (10 caractères, majuscules, minuscules et chiffres)', 'Secret@12345')->assertExitCode(0);
    $user = M\User::where('email', 'root@plateforme.tg')->first();
    expect($user->est_super_admin)->toBeTrue()->and($user->organisation_id)->toBeNull();
});
