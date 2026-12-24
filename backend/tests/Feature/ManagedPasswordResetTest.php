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
use App\Services\HealthFacilityConfigurationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Notifications\ChoosePasswordNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Décision du porteur (22/12/2026) : quand un responsable réinitialise un mot
 * de passe en ligne, personne ne fabrique le nouveau mot de passe à la place
 * de la personne. L'ancien ne marche plus et la personne reçoit un e-mail
 * (en français) pour choisir le sien. Sans Internet, la règle H-2 reste.
 */
class ManagedPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id,
            'code' => 'MAROUA', 'name' => 'Coordination Maroua', 'is_active' => true]);
    }

    /** Crée un projet avec une FOSA validée et son site principal. */
    private function projectWithSite(string $code): array
    {
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => "P-{$code}", 'name' => "Projet {$code}",
            'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1]);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => "CSI-{$code}", 'name' => "CSI {$code}",
            'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$project->id]);

        return [$project, app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility)];
    }

    /** Crée un compte actif avec un rôle sur un endroit. */
    private function user(string $role, string $scopeType, string $scopeId): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scopeType, 'scope_id' => $scopeId]);

        return $user;
    }

    public function test_the_phone_reset_mails_the_person_who_chooses_the_password(): void
    {
        Notification::fake();
        [$project, $site] = $this->projectWithSite('VIH');
        $admin = $this->user('project_admin', 'project', $project->id);
        $person = $this->user('site_user', 'site', $site->id);
        $person->update(['password' => 'Ancien#2026']);
        Sanctum::actingAs($admin);

        $this->postJson("/api/v1/users/{$person->id}/reset-password")->assertOk()
            ->assertJsonPath('email_sent', true)
            ->assertJsonPath('message', "Mot de passe réinitialisé. {$person->name} a reçu un e-mail pour choisir son nouveau mot de passe.");

        $this->assertFalse(Hash::check('Ancien#2026', $person->fresh()->password));
        Notification::assertSentTo($person, ChoosePasswordNotification::class, function ($notification) use ($person) {
            $mail = $notification->toMail($person);

            return $mail->subject === 'PharmaCare : choisissez votre nouveau mot de passe' && $mail->actionText === 'Choisir mon mot de passe';
        });
    }

    public function test_the_mailed_link_lets_the_person_choose_the_password(): void
    {
        Notification::fake();
        [$project, $site] = $this->projectWithSite('VIH');
        $person = $this->user('site_user', 'site', $site->id);
        app(\App\Services\ManagedPasswordReset::class)->reset($person);
        $token = null;
        Notification::assertSentTo($person, ChoosePasswordNotification::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->post(route('password.update'), ['email' => $person->email, 'token' => $token, 'password' => 'Choisi#2026', 'password_confirmation' => 'Choisi#2026'])
            ->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Choisi#2026', $person->fresh()->password));
        $this->assertFalse($person->fresh()->must_change_password);
    }

    public function test_offline_handed_password_sends_no_mail(): void
    {
        Notification::fake();
        [$project, $site] = $this->projectWithSite('VIH');
        $person = $this->user('site_user', 'site', $site->id);

        $this->assertSame(\App\Services\ManagedPasswordReset::HANDED,
            app(\App\Services\ManagedPasswordReset::class)->reset($person, Hash::make('Kp7m#Rx4')));
        Notification::assertNothingSent();
    }

    public function test_forgot_password_mail_is_in_french(): void
    {
        Notification::fake();
        [, $site] = $this->projectWithSite('VIH');
        $person = $this->user('site_user', 'site', $site->id);
        $this->post(route('password.email'), ['email' => $person->email])->assertSessionHasNoErrors();
        Notification::assertSentTo($person, ChoosePasswordNotification::class,
            fn ($notification) => $notification->toMail($person)->subject === 'PharmaCare : mot de passe oublié');
    }
}
