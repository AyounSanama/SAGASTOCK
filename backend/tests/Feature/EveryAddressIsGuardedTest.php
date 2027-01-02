<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * On frappe à toutes les portes de l'application.
 * Une nouvelle adresse oubliée sans protection fait échouer ce test.
 */
class EveryAddressIsGuardedTest extends TestCase
{
    use RefreshDatabase;

    /** Les seules portes ouvertes à tous : se connecter, retrouver son mot de passe, l'état du service. */
    private const OPEN = [
        '/', 'up', 'setup', 'login', 'forgot-password', 'reset-password', 'reset-password/{token}',
        'two-factor-challenge', 'langue/en', 'sanctum/csrf-cookie',
        'api/v1/health', 'api/v1/auth/login', 'api/v1/auth/forgot-password', 'api/v1/auth/reset-password',
    ];

    /** Ces champs sont remplis : sinon on lirait « champ vide » au lieu du refus. */
    private const FORM = ['enabled' => 1, 'prescription_id' => '0198c0de-0000-7000-8000-000000000000'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_sans_connexion_toutes_les_adresses_sont_fermees(): void
    {
        $open = [];
        foreach (Routes::getRoutes() as $route) {
            if (in_array($route->uri(), self::OPEN, true)) {
                continue;
            }
            $status = $this->knock($route, []);
            if (! in_array($status, [401, 'login'], true)) {
                $open[] = $route->methods()[0].' '.$route->uri().' : '.$status;
            }
        }

        $this->assertSame([], $open);
    }

    public function test_une_autre_organisation_ne_peut_rien_ouvrir_ni_changer(): void
    {
        $mine = $this->place('ONG-A');
        $other = $this->place('ONG-B');
        $open = [];
        foreach (['coordination_admin' => 'mission', 'project_admin' => 'project', 'site_admin' => 'site', 'site_user' => 'site'] as $role => $scope) {
            $stranger = User::factory()->create(['organization_id' => $other['organization']->id, 'is_active' => true, 'must_change_password' => false]);
            $stranger->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scope, 'scope_id' => $other[$scope]->id]);

            foreach (Routes::getRoutes() as $route) {
                // Seulement les adresses qui parlent d'un lieu précis.
                if (array_intersect($route->parameterNames(), ['organization', 'o', 'project', 'mission', 'facility', 'site']) === []) {
                    continue;
                }
                $status = $this->knock($route, $mine, $stranger);
                if (! in_array($status, [403, 404], true)) {
                    $open[] = "$role ".$route->methods()[0].' '.$route->uri().' : '.$status;
                }
            }
        }

        $this->assertSame([], $open);
    }

    /** Frappe à une porte, et dit ce qu'elle répond. */
    private function knock(Route $route, array $place, ?User $who = null): int|string
    {
        $values = [];
        foreach ($route->parameterNames() as $name) {
            $values[$name] = ($place[$name === 'o' ? 'organization' : $name] ?? null)?->id ?? $this->firstChoice($route, $name);
        }
        $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($found) => $values[$found[1]], $route->uri());

        // Chaque visite repart de zéro, comme sur le vrai site.
        $this->app['auth']->forgetGuards();
        $api = str_starts_with($uri, 'api/');
        if ($who) {
            $this->actingAs($who, $api ? 'sanctum' : 'web');
        }
        $headers = $api ? ['Accept' => 'application/json', 'Idempotency-Key' => (string) Str::uuid()] : [];
        $answer = $this->withHeaders($headers)->call($route->methods()[0], '/'.$uri, self::FORM);

        return $answer->isRedirect(url('/login')) ? 'login' : $answer->getStatusCode();
    }

    /** La première valeur permise dans l'adresse, sinon un numéro au hasard. */
    private function firstChoice(Route $route, string $name): string
    {
        // Un vrai bouton de droit : sinon l'adresse serait refusée pour une autre raison.
        if ($name === 'key' && str_contains($route->uri(), 'rights')) {
            return 'accounts';
        }
        $choices = $route->wheres[$name] ?? '';

        return preg_match('/^[\w-]+(\|[\w-]+)+$/', $choices) ? explode('|', $choices)[0] : (string) Str::uuid();
    }

    /** Une organisation inventée, avec une mission, un projet, une FOSA et un site. */
    private function place(string $code): array
    {
        $organization = Organization::create(['code' => $code, 'name' => $code, 'is_active' => true]);
        $common = ['organization_id' => $organization->id];
        $mission = Mission::create([...$common, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => "M-$code", 'name' => "Mission $code", 'is_active' => true]);
        $project = Project::create([...$common, 'mission_id' => $mission->id, 'code' => "P-$code", 'name' => "Projet $code", 'status' => 'active']);
        $facility = HealthFacility::create([...$common, 'mission_id' => $mission->id, 'code' => "F-$code", 'name' => "FOSA $code", 'facility_type' => 'health_center', 'is_active' => true, 'validation_status' => 'validated']);
        $facility->projects()->attach($project);
        $site = Site::create([...$common, 'health_facility_id' => $facility->id, 'code' => "S-$code", 'name' => "Site $code", 'site_type' => 'pharmacy', 'is_active' => true]);

        return compact('organization', 'mission', 'project', 'facility', 'site');
    }
}
