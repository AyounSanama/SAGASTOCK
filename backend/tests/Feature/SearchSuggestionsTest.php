<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\SuggestionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Les barres de recherche proposent dès la première lettre, sans rien montrer d'interdit. */
class SearchSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    private function coordination(string $code): User
    {
        $organization = Organization::create(['code' => $code, 'name' => "ONG $code"]);
        $mission = Mission::create(['organization_id' => $organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => "M$code", 'name' => "Mission $code"]);
        Project::create(['organization_id' => $organization->id, 'mission_id' => $mission->id, 'code' => "P$code", 'name' => "Projet $code"]);
        Product::create(['organization_id' => $organization->id, 'code' => "PARA-$code", 'name' => "Paracétamol $code", 'product_type' => 'medicine']);
        $user = User::factory()->create(['organization_id' => $organization->id, 'name' => "Personne $code", 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', 'coordination_admin')->firstOrFail(), ['scope_type' => 'mission', 'scope_id' => $mission->id]);

        return $user;
    }

    public function test_suggestions_start_at_the_first_letter_and_stay_in_the_organisation(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->coordination('UN');
        $this->coordination('DEUX');

        // Une seule lettre suffit. Les noms qui commencent par elle passent en premier.
        Product::create(['organization_id' => $user->organization_id, 'code' => 'AMP', 'name' => 'Ampicilline', 'product_type' => 'medicine']);
        $this->actingAs($user)->getJson('/suggestions/products?q=p')->assertOk()->assertJsonPath('data.*.label', ['Paracétamol UN', 'Ampicilline']);
        // Une case vide, ou seulement des espaces, ne propose rien.
        $this->getJson('/suggestions/products?q=%20')->assertUnprocessable();
        $this->getJson('/suggestions/products?q=par')->assertOk()->assertExactJson(['data' => [['label' => 'Paracétamol UN', 'detail' => 'PARA-UN']]]);
        $this->getJson('/suggestions/projects?q=projet')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.label', 'Projet UN');
        $this->getJson('/suggestions/missions?q=mission')->assertOk()->assertJsonCount(1, 'data');
        // Le signe % n'est pas un joker : il ne montre pas toute la liste.
        $this->getJson('/suggestions/products?q='.urlencode('%%%'))->assertOk()->assertJsonCount(0, 'data');

        // Droit absent, liste inconnue, ou case vide.
        $this->getJson('/suggestions/organizations?q=ong')->assertForbidden();
        $this->getJson('/suggestions/patients?q=abc')->assertNotFound();
        $this->getJson('/suggestions/products')->assertUnprocessable();
    }

    public function test_every_source_works_on_the_phone_and_needs_a_login(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->getJson('/api/v1/suggestions/products?q=par')->assertUnauthorized();
        $user = $this->coordination('UN');
        Sanctum::actingAs($user);
        foreach (array_keys(SuggestionService::SOURCES) as $source) {
            // On pose vraiment chaque question à la base, même sans le droit de l'écran.
            $this->assertNotNull(app(SuggestionService::class)->search($user, $source, 'abc'), $source);
        }
        $this->getJson('/api/v1/suggestions/products?q=PARA')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/suggestions/team?q=personne')->assertOk()->assertJsonPath('data.0.label', 'Personne UN');
    }
}
