<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_clears_previous_authenticated_session_state(): void
    {
        $user = User::factory()->create([
            'email' => 'alice@example.com',
            'password' => Hash::make('Tabouret123!'),
            'is_active' => true,
        ]);

        $response = $this->withSession([
            'currentUser' => ['name' => 'Old user'],
            'visibleModules' => ['old-module'],
            'configurationState' => 'draft',
        ])->post('/login', [
            'login' => 'alice@example.com',
            'password' => 'Tabouret123!',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse(session()->has('currentUser'));
        $this->assertFalse(session()->has('visibleModules'));
        $this->assertFalse(session()->has('configurationState'));
    }

    public function test_authenticated_user_is_redirected_to_dashboard_from_root_and_login_page(): void
    {
        $user = User::factory()->create([
            'email' => 'bob@example.com',
            'password' => Hash::make('Tabouret123!'),
            'is_active' => true,
        ]);

        $this->actingAs($user)->get('/')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/login')->assertRedirect('/dashboard');
    }

    public function test_authenticated_user_without_dashboard_permission_can_still_access_dashboard(): void
    {
        $user = User::factory()->create([
            'email' => 'carol@example.com',
            'password' => Hash::make('Tabouret123!'),
            'is_active' => true,
        ]);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('Tableau de bord')
            ->assertSee('href="'.route('dashboard').'"', false)
            ->assertSee('Vue d’ensemble opérationnelle')
            ->assertDontSee('Alertes de stock')
            ->assertDontSee('<button class="topbar-back"', false);
    }

    // Règle du porteur (21/12/2026) : à la connexion, le mot de passe est toujours caché.
    public function test_login_page_never_shows_the_password(): void
    {
        // On ouvre la page de connexion.
        $page = $this->get('/login')->assertOk();
        // La case cache les lettres : type="password".
        $page->assertSee('id="password" name="password" type="password"', false);
        // Il n'y a aucun bouton « œil » pour les montrer.
        $page->assertDontSee('toggle-password', false)->assertDontSee('Afficher le mot de passe');
    }

    // Après une erreur, le mot de passe tapé ne doit jamais revenir dans la page.
    public function test_wrong_password_is_never_sent_back_to_the_page(): void
    {
        // On se trompe exprès de mot de passe.
        $this->from('/login')->post('/login', ['login' => 'inconnu@example.com', 'password' => 'Secret-Tape-1!'])
            // On revient sur la page de connexion.
            ->assertRedirect('/login')
            // Le mot de passe n'a pas été gardé en mémoire.
            ->assertSessionMissing('_old_input.password');
        // Il n'est pas non plus écrit dans la page.
        $this->get('/login')->assertDontSee('Secret-Tape-1!');
    }
}
