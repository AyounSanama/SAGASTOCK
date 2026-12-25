<?php

namespace Tests\Feature\Web;

use App\Models\Country;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Page des projets : créer le compte d'un Admin Projet pour un projet qui existe déjà. */
class ProjectAdminFromProjectsPageTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Premier-Acces#26';

    private Organization $organization;

    private Mission $mission;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ONG-T', 'name' => 'ONG Essai']);
        $this->mission = $this->mission('MIS-1');
        $this->project = $this->project($this->mission, 'PRJ-1');
    }

    /** Une coordination de l'organisation. */
    private function mission(string $code): Mission
    {
        return Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => $code, 'name' => "Coordination $code", 'is_active' => true]);
    }

    /** Un projet sans Admin Projet. */
    private function project(Mission $mission, string $code): Project
    {
        return Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => $code, 'name' => "Projet $code"]);
    }

    /** Un compte avec ce rôle, sur ce périmètre. */
    private function account(string $role, string $type, string $id, array $extra = []): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false, ...$extra]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $type, 'scope_id' => $id]);

        return $user;
    }

    /** Ce que la fenêtre envoie. */
    private function form(array $extra = []): array
    {
        return [
            'form_context' => 'project-admin-sheet', 'role_id' => Role::where('code', 'project_admin')->value('id'),
            'organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'project_id' => $this->project->id,
            'first_name' => 'Awa', 'last_name' => 'Essai', 'email' => 'awa.essai@pharmacare.test', 'username' => 'awa.essai',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'is_active' => '1',
            ...$extra,
        ];
    }

    public function test_the_coordination_creates_and_attaches_a_project_admin(): void
    {
        $this->actingAs($this->account('coordination_admin', 'mission', $this->mission->id));
        $this->get(route('modules.projects'))->assertOk()
            ->assertSee('Non affecté')
            ->assertSee('data-admin-for="'.$this->project->id.'"', false)
            ->assertSee('id="project-admin-sheet"', false);

        $this->post(route('users.store'), $this->form())
            ->assertSessionHasNoErrors()->assertRedirect(route('modules.projects'));

        $admin = User::where('email', 'awa.essai@pharmacare.test')->firstOrFail();
        $this->assertTrue($admin->must_change_password);
        $this->assertTrue(Hash::check(self::PASSWORD, $admin->password));
        $this->assertDatabaseHas('role_user', ['user_id' => $admin->id, 'scope_type' => 'project', 'scope_id' => $this->project->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.created', 'auditable_id' => (string) $admin->id]);
        $this->get(route('modules.projects'))->assertSee('Awa Essai')->assertDontSee('Non affecté');
    }

    public function test_the_password_is_mandatory_and_the_email_must_be_free(): void
    {
        $this->actingAs($this->account('coordination_admin', 'mission', $this->mission->id));
        $this->from(route('modules.projects'))
            ->post(route('users.store'), $this->form(['password' => '', 'password_confirmation' => '']))
            ->assertSessionHasErrors('password');
        $this->post(route('users.store'), $this->form())->assertSessionHasNoErrors();
        $this->post(route('users.store'), $this->form(['username' => 'autre.nom']))->assertSessionHasErrors('email');
        // L'erreur est écrite dans la fenêtre, pas seulement derrière elle.
        $sheet = explode('id="project-admin-sheet"', $this->get(route('modules.projects'))->getContent(), 2)[1];
        $this->assertStringContainsString('Le formulaire contient des erreurs.', explode('</dialog>', $sheet, 2)[0]);
        $this->assertSame(1, User::where('email', 'awa.essai@pharmacare.test')->count());
    }

    public function test_a_project_of_another_coordination_is_refused(): void
    {
        $other = $this->mission('MIS-2');
        $foreign = $this->project($other, 'PRJ-2');
        $this->actingAs($this->account('coordination_admin', 'mission', $this->mission->id));
        $this->get(route('modules.projects'))->assertDontSee($foreign->id);
        $this->post(route('users.store'), $this->form(['mission_id' => $other->id, 'project_id' => $foreign->id]))->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'awa.essai@pharmacare.test']);
    }

    public function test_read_only_coordination_and_project_admin_have_no_button_and_are_refused(): void
    {
        $reader = $this->account('coordination_admin', 'mission', $this->mission->id, ['read_only' => true]);
        $projectAdmin = $this->account('project_admin', 'project', $this->project->id);
        foreach ([$reader, $projectAdmin] as $user) {
            $this->actingAs($user);
            $this->get(route('modules.projects'))->assertOk()->assertDontSee('project-admin-sheet', false);
            $this->assertContains($this->post(route('users.store'), $this->form())->status(), [403, 404]);
        }
        $this->assertDatabaseMissing('users', ['email' => 'awa.essai@pharmacare.test']);
    }
}
