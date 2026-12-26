<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\PatientIdentity;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** L'âge et le sexe du patient sont obligatoires, sur le site et le téléphone. */
class PatientIdentityTest extends TestCase
{
    use RefreshDatabase;

    private User $chief;

    protected function setUp(): void
    {
        parent::setUp();
        putenv('SAGASTOCK_TEST_PASSWORD=Essai-Secret#2026');
        $_ENV['SAGASTOCK_TEST_PASSWORD'] = $_SERVER['SAGASTOCK_TEST_PASSWORD'] = 'Essai-Secret#2026';
        $this->seed(DatabaseSeeder::class);
        $this->seed(TestAccountsSeeder::class);
        User::query()->update(['must_change_password' => false]);
        $this->chief = User::where('username', 'fosa')->firstOrFail();
        $this->travelTo('2026-12-26 10:00:00');
    }

    /** Une fiche inventée. */
    private function form(array $more = []): array
    {
        return ['code' => 'PAT-'.Str::random(8), 'first_name' => 'Awa', 'last_name' => 'Essai', ...$more];
    }

    /** Envoie depuis le téléphone. */
    private function phone(string $path, array $data, array $headers = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Idempotency-Key' => (string) Str::uuid(), ...$headers])->withToken($this->chief->createToken('essai')->plainTextToken)
            ->postJson("/api/v1/organizations/{$this->chief->organization_id}/$path", $data);
    }

    public function test_age_and_sex_are_required(): void
    {
        $this->phone('patients', $this->form())->assertUnprocessable()->assertJsonValidationErrors(['sex', 'date_of_birth'])
            ->assertJsonPath('errors.date_of_birth.0', PatientIdentity::AGE_MESSAGE);
        foreach (['other', 'unknown', 'x'] as $sex) {
            $this->phone('patients', $this->form(['sex' => $sex, 'date_of_birth' => '1990-01-01']))->assertJsonValidationErrors('sex');
        }
        $this->phone('patients', $this->form(['sex' => 'male', 'date_of_birth' => '1990-05-10']))->assertCreated()
            ->assertJsonPath('patient.date_of_birth_estimated', false);
    }

    public function test_a_typed_age_becomes_an_approximate_date(): void
    {
        foreach ([[32, 'years', '1994-12-26', '32 ans'], [8, 'months', '2026-04-26', '8 mois'], [0, 'months', '2026-12-26', '0 mois'], [4, 'years', '2022-12-26', '48 mois']] as [$age, $unit, $date, $text]) {
            $id = $this->phone('patients', $this->form(['sex' => 'female', 'age' => $age, 'age_unit' => $unit]))->assertCreated()->json('patient.id');
            $patient = Patient::findOrFail($id);
            $this->assertSame([$date, true, $text], [$patient->date_of_birth->toDateString(), $patient->date_of_birth_estimated, $patient->ageText()]);
        }
        // Une vraie date passe avant l'âge, et n'est pas « environ ».
        $id = $this->phone('patients', $this->form(['sex' => 'female', 'age' => 5, 'date_of_birth' => '1980-01-02']))->json('patient.id');
        $this->assertSame(['1980-01-02', false], [Patient::find($id)->date_of_birth->toDateString(), Patient::find($id)->date_of_birth_estimated]);
        foreach ([[-1, 'years'], [121, 'years'], [60, 'months'], ['abc', 'years'], [2.5, 'years']] as [$age, $unit]) {
            $this->phone('patients', $this->form(['sex' => 'female', 'age' => $age, 'age_unit' => $unit]))->assertUnprocessable();
        }
    }

    /** Une fiche faite sans Internet avec une ancienne version n'est pas perdue : elle est à compléter. */
    public function test_a_waiting_old_record_is_kept_then_completed(): void
    {
        $id = $this->phone('patients', $this->form(['sex' => 'other']), ['X-Offline-Age' => '60'])->assertCreated()->json('patient.id');
        $this->assertTrue(Patient::find($id)->isIncomplete());
        $id = $this->phone('patients', $this->form(), ['X-Offline-Age' => '60'])->assertCreated()->json('patient.id');

        $this->phone('patients/complete', ['patient_id' => $id])->assertJsonValidationErrors(['sex', 'date_of_birth']);
        $this->phone('patients/complete', ['patient_id' => $id, 'sex' => 'male', 'age' => 40])->assertOk();
        $this->assertFalse(Patient::find($id)->isIncomplete());
        // Ce qui est déjà écrit n'est jamais remplacé.
        $this->phone('patients/complete', ['patient_id' => $id, 'sex' => 'female', 'date_of_birth' => '2000-01-01'])->assertOk();
        $this->assertSame(['male', '1986-12-26'], [Patient::find($id)->sex, Patient::find($id)->date_of_birth->toDateString()]);
        // Le journal ne recopie pas la donnée du patient.
        $this->assertStringNotContainsString('1986-12-26', AuditLog::where('event', 'patient.updated')->get()->toJson());
    }

    public function test_another_facility_cannot_complete_the_record(): void
    {
        $id = $this->phone('patients', $this->form(), ['X-Offline-Age' => '60'])->json('patient.id');
        $this->chief = User::where('username', 'agent.vie')->firstOrFail();
        $this->assertContains($this->phone('patients/complete', ['patient_id' => $id, 'sex' => 'male', 'age' => 40])->status(), [403, 404]);
        $this->assertTrue(Patient::find($id)->isIncomplete());
    }

    public function test_the_site_shows_and_completes_the_record(): void
    {
        $organization = $this->chief->organization_id;
        $this->actingAs($this->chief)->get(route('modules.dispensing'))->assertOk()->assertDontSee('À compléter')->assertSee('Ou l’âge, si la date n’est pas connue');
        $this->post(route('organizations.patients.store', $organization), $this->form(['form_context' => 'patient-create']))->assertSessionHasErrors(['sex', 'date_of_birth']);
        $this->post(route('organizations.patients.store', $organization), $this->form(['sex' => 'female', 'age' => 30, 'age_unit' => 'years']))->assertSessionHasNoErrors();
        $this->get(route('modules.dispensing'))->assertSee('30 ans')->assertSee('(environ)');

        $old = Patient::firstOrFail()->replicate(['code'])->fill(['code' => 'VIEUX', 'sex' => null, 'date_of_birth' => null]);
        $old->save();
        $this->get(route('modules.dispensing'))->assertSee('À compléter')->assertSee('Compléter une fiche (1)');
        $this->post(route('organizations.patients.complete', $organization), ['patient_id' => $old->id, 'sex' => 'male', 'age' => 3])->assertSessionHasNoErrors();
        $this->get(route('modules.dispensing'))->assertDontSee('À compléter');
    }

    public function test_a_past_prescription_is_accepted_and_an_old_one_is_pointed_out(): void
    {
        $patient = Patient::whereNotNull('site_id')->where('organization_id', $this->chief->organization_id)->firstOrFail();
        $product = app(\App\Services\SiteProductScope::class)->allowed(\App\Models\Organization::findOrFail($patient->organization_id), collect([$patient->site_id]))->firstOrFail();
        $send = fn (string $day) => $this->actingAs($this->chief)->post(route('organizations.prescriptions.store', $patient->organization_id), [
            'patient_id' => $patient->id, 'site_id' => $patient->site_id, 'reference' => 'ORD-'.Str::random(6), 'prescribed_on' => $day, 'prescriber_name' => 'Dr Essai',
            'items' => [['product_id' => $product->id, 'quantity_prescribed' => 2, 'dosage' => '1', 'frequency' => '2 fois', 'duration' => '5 jours']],
        ]);
        $today = LocalTime::today();
        $send($today->subMonths(3)->toDateString())->assertSessionHasNoErrors()->assertSessionHas('status', 'Ordonnance enregistrée et transmise pour validation clinique.');
        $send($today->subMonths(3)->subDay()->toDateString())->assertSessionHasNoErrors()->assertSessionHas('status', 'Ordonnance enregistrée. Attention : elle a plus de 3 mois.');
        $send($today->addDay()->toDateString())->assertSessionHasErrors('prescribed_on');
    }
}
