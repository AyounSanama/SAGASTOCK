<?php

namespace Tests\Feature\Web;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mode sombre ouvert le 21/12/2026 ; un réglage permet encore de le cacher partout. */
class DarkModeHiddenInV1Test extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', 'sago_admin')->firstOrFail(), ['scope_type' => 'platform', 'scope_id' => null]);

        return $user;
    }

    public function test_everything_stays_light_when_the_feature_is_turned_off(): void
    {
        config(['pharmacare_v1.features.dark_mode' => false]);
        $user = $this->user();
        $user->update(['theme_preference' => 'dark']);

        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertDontSee('data-theme-toggle', false)
            ->assertSee('window.PC_THEME = "light"', false);
    }

    public function test_the_toggle_is_visible_by_default(): void
    {
        $this->actingAs($this->user())->get('/profile')->assertOk()->assertSee('data-theme-toggle', false);
    }
}
