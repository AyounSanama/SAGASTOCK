<?php

namespace Tests\Feature;

use App\Models\HealthFacility;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Les messages d'erreur des formulaires doivent être en français.
 * Avant, l'utilisateur voyait « validation.unique » sur son téléphone.
 */
class FrenchValidationMessagesTest extends TestCase
{
    use RefreshDatabase;

    /** Le message « déjà utilisé » est une vraie phrase, pas une clé. */
    public function test_unique_message_is_a_french_sentence(): void
    {
        app()->setLocale('fr');
        $message = __('validation.unique', ['attribute' => 'code']);

        $this->assertNotSame('validation.unique', $message);
        $this->assertSame('Cette valeur du champ code est déjà utilisée.', $message);
    }

    /** Un compte déjà pris : jamais le nom technique « admin.email » à l'écran. */
    public function test_taken_account_message_is_simple(): void
    {
        app()->setLocale('fr');
        \App\Models\User::factory()->create(['email' => 'pris@exemple.org', 'username' => 'pris']);
        $account = ['email' => 'pris@exemple.org', 'username' => 'pris'];
        $errors = validator(
            [...$account, 'admin_email' => 'pris@exemple.org', 'admin' => $account],
            [
                'email' => 'unique:users,email', 'admin_email' => 'unique:users,email', 'admin.email' => 'unique:users,email',
                'username' => 'unique:users,username', 'admin.username' => 'unique:users,username',
                'admin.first_name' => 'required',
            ],
        )->errors();

        foreach (['email', 'admin_email', 'admin.email'] as $field) {
            $this->assertSame('Cette adresse e-mail est déjà utilisée.', $errors->first($field));
        }
        foreach (['username', 'admin.username'] as $field) {
            $this->assertSame('Cet identifiant est déjà utilisé.', $errors->first($field));
        }
        $this->assertStringNotContainsString('admin.', $errors->first('admin.first_name'));
    }

    /** Les autres règles courantes ont aussi leur phrase en français. */
    public function test_common_rules_are_translated(): void
    {
        app()->setLocale('fr');
        foreach (['required', 'date', 'numeric', 'uuid', 'max.string', 'min.numeric', 'in', 'email', 'before_or_equal', 'gt.numeric', 'exists', 'confirmed', 'password.mixed', 'password.symbols'] as $key) {
            $this->assertNotSame("validation.$key", __("validation.$key"), "Il manque la traduction de validation.$key");
        }
        $this->assertSame('prénom', __('validation.attributes.first_name'));
        $this->assertNotSame('pagination.previous', __('pagination.previous'));
    }

    /** Créer deux patients avec le même code : la réponse est en français. */
    public function test_duplicate_patient_code_returns_a_french_message(): void
    {
        $organization = Organization::create(['code' => 'CARE', 'name' => 'PharmaCare ONG']);
        $facility = HealthFacility::create(['organization_id' => $organization->id, 'code' => 'FOSA', 'name' => 'Centre de santé', 'facility_type' => 'clinic']);
        Site::create(['organization_id' => $organization->id, 'health_facility_id' => $facility->id, 'code' => 'PHARMA', 'name' => 'Pharmacie', 'site_type' => 'stock_and_dispensing']);
        $permissions = collect(['patients.view', 'patients.manage'])->map(fn ($code) => Permission::firstOrCreate(['code' => $code], ['name' => $code]));
        $role = Role::create(['code' => 'care_test', 'name' => 'Soins']);
        $role->permissions()->attach($permissions);
        $user = User::factory()->create(['is_active' => true, 'organization_id' => $organization->id, 'preferred_locale' => 'fr']);
        $user->roles()->attach($role, ['scope_type' => 'organization', 'scope_id' => $organization->id]);
        Sanctum::actingAs($user);

        $url = "/api/v1/organizations/{$organization->id}/patients";
        $patient = ['code' => 'P001', 'first_name' => 'Marie', 'last_name' => 'Test', 'sex' => 'female', 'date_of_birth' => '1990-01-01'];
        $this->postJson($url, $patient)->assertCreated();

        $response = $this->postJson($url, $patient)->assertStatus(422)->assertJsonValidationErrors('code');
        $message = $response->json('errors.code.0');

        $this->assertStringNotContainsString('validation.', $message);
        $this->assertSame('Cette valeur du champ code est déjà utilisée.', $message);

        // Un champ obligatoire oublié : le nom lisible « prénom » apparaît.
        $missing = $this->postJson($url, ['code' => 'P002', 'last_name' => 'Test'])->assertStatus(422);
        $this->assertSame('Le champ prénom est obligatoire.', $missing->json('errors.first_name.0'));
    }
}
