<?php

namespace Tests\Feature\Web;

use App\Models\Country;
use App\Models\Donor;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Program;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Lot E2 : le formulaire projet propose des listes au lieu de cases à écrire. */
class ProjectFormListsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Mission $mission;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ONG-T', 'name' => 'ONG Essai']);
        $this->mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'MIS-1', 'name' => 'Coordination', 'is_active' => true]);
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', 'coordination_admin')->firstOrFail(), ['scope_type' => 'mission', 'scope_id' => $this->mission->id]);
        $this->actingAs($user);
    }

    /** Un projet déjà enregistré. */
    private function project(array $more = []): Project
    {
        return Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'PRJ', 'name' => 'Projet', ...$more]);
    }

    /** La fenêtre qui porte ce numéro, dans la page des projets. */
    private function sheet(string $id): string
    {
        $page = $this->get(route('modules.projects'))->assertOk()->getContent();

        return explode('</dialog>', explode('id="'.$id.'"', $page, 2)[1], 2)[0];
    }

    public function test_the_lists_show_only_the_registered_choices_of_the_organization(): void
    {
        $other = Organization::create(['code' => 'AUTRE', 'name' => 'Autre ONG']);
        Donor::create(['organization_id' => $this->organization->id, 'code' => 'GFFO5', 'name' => 'Allemagne', 'is_active' => true]);
        Donor::create(['organization_id' => $this->organization->id, 'code' => 'PAUSE', 'name' => 'En pause', 'is_active' => false]);
        Donor::create(['organization_id' => $other->id, 'code' => 'CACHE', 'name' => 'Ailleurs', 'is_active' => true]);
        Program::create(['organization_id' => $this->organization->id, 'code' => 'PNLT', 'name' => 'Programme tuberculose', 'is_active' => true]);

        $sheet = $this->sheet('project-create-sheet');
        foreach (['<option value="GFFO5"', 'data-code="GFFO5"', '<option value="PNLT"', '<option value="ONG Essai"', '<option value="Ministère de la Santé"', '<option value="Programme tuberculose"'] as $expected) {
            $this->assertStringContainsString($expected, $sheet);
        }
        $this->assertStringNotContainsString('PAUSE', $sheet);
        $this->assertStringNotContainsString('CACHE', $sheet);
    }

    public function test_an_old_value_and_a_paused_donor_are_kept(): void
    {
        $paused = Donor::create(['organization_id' => $this->organization->id, 'code' => 'PAUSE', 'name' => 'En pause', 'is_active' => false]);
        $project = $this->project(['donor_reference_code' => 'CH4', 'moh_program_code' => 'DS', 'implementing_partner' => 'ONGF']);
        $project->donors()->attach($paused);

        $sheet = $this->sheet('edit-project-'.$project->id);
        foreach (['CH4', 'DS', 'ONGF'] as $old) {
            $this->assertStringContainsString('<option value="'.$old.'" selected>'.$old.' (ancienne valeur)', $sheet);
        }
        $this->assertMatchesRegularExpression('/value="'.$paused->id.'" data-code="PAUSE"\s+checked/', $sheet);

        // On enregistre sans rien toucher : tout reste.
        $this->put(route('organizations.projects.update', [$this->organization, $project]), [
            'mission_id' => $this->mission->id, 'code' => 'PRJ', 'name' => 'Projet', 'status' => 'draft',
            'donor_reference_code' => 'CH4', 'moh_program_code' => 'DS', 'implementing_partner' => 'ONGF', 'donor_ids' => [$paused->id],
        ])->assertSessionHasNoErrors();
        $project->refresh();
        $this->assertSame(['CH4', 'DS', 'ONGF'], [$project->donor_reference_code, $project->moh_program_code, $project->implementing_partner]);
        $this->assertSame([$paused->id], $project->donors->pluck('id')->all());
    }

    public function test_only_a_form_that_shows_the_boxes_can_empty_them(): void
    {
        $donor = Donor::create(['organization_id' => $this->organization->id, 'code' => 'GFFO5', 'name' => 'Allemagne', 'is_active' => true]);
        $program = Program::create(['organization_id' => $this->organization->id, 'code' => 'PNLT', 'name' => 'Programme tuberculose', 'is_active' => true]);
        $project = $this->project();
        $project->donors()->attach($donor);
        $project->programs()->attach($program);
        $route = route('organizations.projects.update', [$this->organization, $project]);
        $old = ['mission_id' => $this->mission->id, 'code' => 'PRJ', 'name' => 'Nouveau nom', 'status' => 'draft'];

        // Un ancien formulaire, sans les cases : le bailleur et le programme restent.
        $this->put($route, $old)->assertSessionHasNoErrors();
        $this->assertSame('Nouveau nom', $project->refresh()->name);
        $this->assertSame([1, 1], [$project->donors()->count(), $project->programs()->count()]);

        // Le nouveau formulaire, tout décoché : on enlève vraiment.
        $this->put($route, [...$old, 'donor_ids' => '', 'program_ids' => ''])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$project->donors()->count(), $project->programs()->count()]);
    }

    public function test_a_project_is_created_with_the_chosen_codes(): void
    {
        $donor = Donor::create(['organization_id' => $this->organization->id, 'code' => 'GFFO5', 'name' => 'Allemagne', 'is_active' => true]);
        $program = Program::create(['organization_id' => $this->organization->id, 'code' => 'PNLT', 'name' => 'Programme tuberculose', 'is_active' => true]);
        $this->post(route('organizations.projects.store', $this->organization), [
            'mission_id' => $this->mission->id, 'code' => 'NEUF', 'name' => 'Projet neuf', 'status' => 'draft', 'implementing_partner' => 'Ministère de la Santé',
            'donor_reference_code' => 'GFFO5', 'donor_ids' => [$donor->id], 'moh_program_code' => 'PNLT', 'program_ids' => [$program->id],
        ])->assertSessionHasNoErrors();
        $project = Project::where('code', 'NEUF')->firstOrFail();
        $sheet = $this->sheet('edit-project-'.$project->id);
        $this->assertMatchesRegularExpression('/<option value="GFFO5"\s+selected/', $sheet);
        $this->assertMatchesRegularExpression('/<option value="PNLT"\s+selected/', $sheet);
        $this->assertMatchesRegularExpression('/<option value="Ministère de la Santé"\s+selected/', $sheet);
        $this->assertStringNotContainsString('ancienne valeur', $sheet);
    }
}
