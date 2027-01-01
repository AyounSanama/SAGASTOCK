<?php

namespace Tests\Feature\Web;

use App\Models\Patient;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Notifications\NewAccountNotification;
use App\Services\AccountCredentials;
use App\Support\ListPages;
use App\Support\PasswordPolicy;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Demandes du porteur du 29/12/2026 : mot de passe généré, pages, référence du bailleur. */
class SiteImprovementsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('SAGASTOCK_TEST_PASSWORD=Essai-Secret#2026');
        $_ENV['SAGASTOCK_TEST_PASSWORD'] = $_SERVER['SAGASTOCK_TEST_PASSWORD'] = 'Essai-Secret#2026';
        $this->seed(DatabaseSeeder::class);
        $this->seed(TestAccountsSeeder::class);
        User::query()->update(['must_change_password' => false]);
        $this->project = Project::findOrFail($this->person('projet')->roles->first()->pivot->scope_id);
        $this->giveDonor($this->project);
    }

    private function person(string $username): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    /** Ce que la fenêtre « Créer un Admin Projet » envoie. */
    private function form(): array
    {
        return [
            'form_context' => 'project-admin-sheet', 'role_id' => Role::where('code', 'project_admin')->value('id'),
            'organization_id' => $this->project->organization_id, 'mission_id' => $this->project->mission_id, 'project_id' => $this->project->id,
            'first_name' => 'Awa', 'last_name' => 'Essai', 'email' => 'awa.essai@pharmacare.test', 'username' => 'awa.essai',
        ];
    }

    public function test_the_password_is_made_by_the_server_and_mailed(): void
    {
        Notification::fake();
        // Un mot de passe choisi par l'administrateur est ignoré.
        $this->actingAs($this->person('coord'))
            ->post(route('users.store'), [...$this->form(), 'password' => 'Choisi-Par#26', 'password_confirmation' => 'Choisi-Par#26'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($text) => str_contains($text, 'awa.essai@pharmacare.test'));

        $user = $this->person('awa.essai');
        $this->assertTrue($user->must_change_password);
        $this->assertFalse(Hash::check('Choisi-Par#26', $user->password));
        Notification::assertSentTo($user, NewAccountNotification::class, function (NewAccountNotification $mail) use ($user): bool {
            $lines = implode("\n", $mail->toMail($user)->introLines);
            preg_match('/provisoire : (\S+)/', $lines, $found);

            return str_contains($lines, 'awa.essai') && Hash::check($found[1], $user->password);
        });
        // Le mot de passe n'est écrit ni dans la page, ni dans le journal.
        Notification::assertSentTimes(NewAccountNotification::class, 1);
        $this->assertStringNotContainsString('password', (string) \App\Models\AuditLog::where('event', 'user.created')->latest('id')->first()?->toJson());
    }

    /** L'e-mail lui-même montre le mot de passe sans le déformer. */
    public function test_the_mail_shows_the_password_as_it_is(): void
    {
        $html = html_entity_decode((string) (new NewAccountNotification('Ab3%+=!?xY9z'))->toMail($this->person('fosa'))->render());
        $this->assertStringContainsString('Ab3%+=!?xY9z', $html);
        $this->assertStringContainsString('Identifiant : fosa', $html);
    }

    public function test_a_mail_failure_keeps_the_account_and_says_so(): void
    {
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('panne'));
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('panne'));
        $this->actingAs($this->person('coord'))->post(route('users.store'), $this->form())
            ->assertSessionHas('status', fn ($text) => str_contains($text, 'n’a pas pu partir'));
        $this->assertTrue(User::where('username', 'awa.essai')->exists());
    }

    public function test_every_generated_password_follows_the_rules(): void
    {
        $passwords = collect(range(1, 200))->map(fn () => AccountCredentials::password());
        $this->assertCount(200, $passwords->unique());
        $passwords->each(fn (string $password) => $this->assertTrue(
            Validator::make(['password' => $password], ['password' => PasswordPolicy::rule()])->passes(),
        ));
    }

    public function test_the_account_forms_have_no_password_field(): void
    {
        $pages = [
            'coord' => [route('modules.projects'), route('organizations.missions.show', [$this->project->organization_id, $this->project->mission_id, 'tab' => 'accounts'])],
            'projet' => [route('users.index', ['create' => 1])],
        ];
        foreach (collect($pages)->flatMap(fn ($urls, $who) => array_map(fn ($url) => [$who, $url], $urls)) as [$who, $page]) {
            $this->flushSession()->actingAs($this->person($who))->get($page)->assertOk()->assertSee('Mot de passe généré automatiquement')->assertDontSee('name="password"', false);
        }
    }

    public function test_long_lists_are_cut_into_pages(): void
    {
        $site = Site::findOrFail($this->person('fosa')->roles->first()->pivot->scope_id);
        foreach (range(1, 45) as $number) {
            Patient::create(['organization_id' => $site->organization_id, 'site_id' => $site->id, 'code' => 'PAGE-'.$number, 'last_name' => sprintf('Zpage%02d', $number), 'first_name' => 'Essai', 'sex' => 'female', 'date_of_birth' => '1990-01-01', 'is_active' => true]);
        }
        $total = Patient::where('site_id', $site->id)->count();
        $this->actingAs($this->person('fosa'));
        $page = $this->get(route('modules.dispensing'))->assertOk();
        $rows = $page->viewData('patientRows');
        $this->assertCount(ListPages::SIZE, $rows);
        $this->assertSame($total, $rows->total());
        $page->assertSee('patients=2', false);
        // Après la dernière page : la dernière, jamais une page vide.
        $last = $this->get(route('modules.dispensing', ['patients' => 999]))->assertOk()->viewData('patientRows');
        $this->assertSame($last->lastPage(), $last->currentPage());
        $this->assertNotEmpty($last->items());
    }

    public function test_the_donor_reference_is_chosen_in_a_list(): void
    {
        $donor = $this->project->donors()->firstOrFail();
        $this->project->update(['donor_reference_code' => 'CONV-2026']);
        $attach = route('organizations.projects.donors.attach', [$this->project->organization_id, $this->project]);
        $page = route('modules.funding', ['project_id' => $this->project->id]);
        $this->actingAs($this->person('coord'))->get($page)->assertOk()
            ->assertSee('<option value="CONV-2026" data-donor="'.$donor->id.'">', false)->assertSee('Autre référence…');

        $this->post($attach, ['donor_id' => $donor->id, 'agreement_reference' => 'CONV-2026'])->assertSessionHasNoErrors();
        $this->assertSame('CONV-2026', $this->project->donors()->firstOrFail()->pivot->agreement_reference);
        $this->post($attach, ['donor_id' => $donor->id, 'agreement_reference' => 'other'])->assertSessionHasErrors('new_reference');
        $this->post($attach, ['donor_id' => $donor->id, 'agreement_reference' => 'other', 'new_reference' => 'NEUVE-1'])->assertSessionHasNoErrors();
        // La nouvelle référence est proposée la fois suivante.
        $this->get($page)->assertSee('<option value="NEUVE-1"', false);
    }
}
