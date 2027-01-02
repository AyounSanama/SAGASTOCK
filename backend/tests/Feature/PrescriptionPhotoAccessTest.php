<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Country;
use App\Models\Dispensation;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\PrescriptionPhotos;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** « Voir l'ordonnance » : qui peut voir la photo, et la trace laissée au journal. */
class PrescriptionPhotoAccessTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private array $places;

    private Prescription $prescription;

    private Dispensation $dispensation;

    private string $photo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake();
        $this->organization = Organization::create(['code' => 'ONG', 'name' => 'ONG Essai', 'is_active' => true]);
        $common = ['organization_id' => $this->organization->id];
        $mission = Mission::create([...$common, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'M', 'name' => 'Mission', 'is_active' => true]);
        $project = Project::create([...$common, 'mission_id' => $mission->id, 'code' => 'P', 'name' => 'Projet', 'status' => 'active']);
        $this->places = ['mission' => $mission->id, 'project' => $project->id];
        foreach (['site', 'autre'] as $name) {
            $facility = HealthFacility::create([...$common, 'mission_id' => $mission->id, 'code' => "F-$name", 'name' => "FOSA $name", 'facility_type' => 'health_center', 'is_active' => true, 'validation_status' => 'validated']);
            $facility->projects()->attach($project);
            $this->places[$name] = Site::create([...$common, 'health_facility_id' => $facility->id, 'code' => "S-$name", 'name' => "Site $name", 'site_type' => 'pharmacy', 'is_active' => true])->id;
        }
        $file = UploadedFile::fake()->image('ordonnance.jpg');
        $this->photo = $file->get();
        $keep = fn (string $folder) => app(PrescriptionPhotos::class)->keep($file, $folder);
        $patient = Patient::create([...$common, 'site_id' => $this->places['site'], 'code' => 'P1', 'first_name' => 'Awa', 'last_name' => 'ESSAI', 'sex' => 'female', 'is_active' => true]);
        $common += ['patient_id' => $patient->id, 'site_id' => $this->places['site']];
        $this->prescription = Prescription::create([...$common, 'reference' => 'ORD-1', 'prescribed_on' => today(), 'prescriber_name' => 'Dr Essai', 'status' => 'dispensed',
            'attachment_path' => $keep('prescriptions'), 'attachment_mime_type' => 'image/jpeg', 'attachment_captured_at' => now()]);
        $this->dispensation = Dispensation::create([...$common, 'reference' => 'DIS-1', 'dispensed_at' => now(), 'status' => 'validated', 'destination_type' => 'patient',
            'prescription_attachment_path' => $keep('dispensations'), 'prescription_attachment_mime_type' => 'image/jpeg', 'prescription_attachment_captured_at' => now()]);
    }

    /** Une personne avec son rôle, dans son lieu. */
    private function person(string $role, string $scope, string $place): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scope, 'scope_id' => $this->places[$place]]);

        return $user;
    }

    /** Les quatre adresses d'une photo : site et téléphone, ordonnance et remise. */
    private function addresses(): array
    {
        $start = "/organizations/{$this->organization->id}";

        return ["$start/prescriptions/{$this->prescription->id}/photo", "$start/dispensations/{$this->dispensation->id}/photo",
            "/api/v1$start/prescriptions/{$this->prescription->id}/photo", "/api/v1$start/dispensations/{$this->dispensation->id}/photo"];
    }

    /** Frappe aux quatre adresses avec ce compte. */
    private function look(User $user): array
    {
        return array_map(function (string $address) use ($user) {
            $this->app['auth']->forgetGuards();

            return $this->actingAs($user, str_starts_with($address, '/api') ? 'sanctum' : 'web')->get($address, ['Accept' => 'application/json']);
        }, $this->addresses());
    }

    public function test_the_facility_sees_its_photos_and_each_look_is_written_down(): void
    {
        foreach (['site_admin', 'site_user'] as $role) {
            AuditLog::query()->delete();
            $user = $this->person($role, 'site', 'site');
            foreach ($this->look($user) as $answer) {
                $answer->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
                $this->assertStringContainsString('no-store', $answer->headers->get('Cache-Control'));
                $this->assertSame($this->photo, $answer->getContent());
            }
            $lines = AuditLog::where('event', 'like', '%.photo_viewed')->get();
            $this->assertSame([2, 2], [$lines->where('event', 'prescription.photo_viewed')->count(), $lines->where('event', 'dispensation.photo_viewed')->count()]);
            $this->assertSame([$user->id], $lines->pluck('user_id')->unique()->values()->all());
            $this->assertContains($this->prescription->id, $lines->pluck('auditable_id'));
            // Ni nom de patient, ni adresse de fichier dans le journal.
            $this->assertSame([], $lines->pluck('new_values')->filter()->all());
        }
    }

    public function test_nobody_else_sees_them(): void
    {
        $sago = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $sago->roles()->attach(Role::where('code', 'sago_admin')->firstOrFail(), ['scope_type' => 'global']);
        $others = [$this->person('coordination_admin', 'mission', 'mission'), $this->person('project_admin', 'project', 'project'),
            $this->person('site_admin', 'site', 'autre'), $this->person('site_user', 'site', 'autre'), $sago];
        foreach ($others as $user) {
            foreach ($this->look($user) as $answer) {
                $this->assertContains($answer->getStatusCode(), [403, 404]);
            }
        }
        $this->assertSame(0, AuditLog::where('event', 'like', '%.photo_viewed')->count());
    }

    public function test_a_missing_photo_says_not_found(): void
    {
        Storage::delete($this->prescription->attachment_path);
        $this->dispensation->update(['prescription_attachment_path' => null]);
        foreach ($this->look($this->person('site_user', 'site', 'site')) as $answer) {
            $answer->assertNotFound();
        }
    }

    public function test_the_page_shows_the_button_only_when_there_is_a_photo(): void
    {
        $this->actingAs($this->person('site_user', 'site', 'site'));
        $page = $this->get(route('modules.dispensing'))->assertOk();
        foreach (array_slice($this->addresses(), 0, 2) as $address) {
            $page->assertSee('data-photo-url="'.url($address).'"', false);
        }
        $page->assertSee('ESSAI Awa')->assertDontSee('Sans photo');

        // La remise sans photo montre celle de son ordonnance.
        $this->dispensation->update(['prescription_attachment_path' => null, 'prescription_id' => $this->prescription->id]);
        $this->assertSame(2, substr_count($this->get(route('modules.dispensing'))->getContent(), 'data-photo-url="'.url($this->addresses()[0]).'"'));
        $this->prescription->update(['attachment_path' => null]);
        $this->get(route('modules.dispensing'))->assertSee('Sans photo')->assertDontSee('data-photo-url', false);
    }
}
