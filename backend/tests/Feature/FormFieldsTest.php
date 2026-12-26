<?php

namespace Tests\Feature;

use App\Http\Middleware\CleanFormInput;
use App\Models\Batch;
use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Lot F3 : les mêmes règles pour patients, ordonnances, stock et fichiers joints. */
class FormFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Site $site;

    private Product $product;

    private Batch $batch;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organization = Organization::create(['code' => 'F3', 'name' => 'ONG F3']);
        $this->organization->countries()->sync([Country::firstOrCreate(['iso2' => 'CM'], ['iso3' => 'CMR', 'name' => 'Cameroun'])->id]);
        $owner = ['organization_id' => $this->organization->id];
        $facility = HealthFacility::create([...$owner, 'code' => 'FOSA', 'name' => 'Centre', 'facility_type' => 'clinic']);
        $this->site = Site::create([...$owner, 'health_facility_id' => $facility->id, 'code' => 'PH', 'name' => 'Pharmacie', 'site_type' => 'stock_and_dispensing']);
        $this->product = Product::create([...$owner, 'code' => 'PARA', 'name' => 'Paracétamol', 'product_type' => 'medicine']);
        $this->batch = Batch::create([...$owner, 'product_id' => $this->product->id, 'batch_number' => 'L1', 'expires_on' => now()->addYear(), 'status' => 'available']);
        StockBalance::create([...$owner, 'site_id' => $this->site->id, 'product_id' => $this->product->id, 'batch_id' => $this->batch->id, 'theoretical_quantity' => 50, 'reserved_quantity' => 0]);
        $this->patient = Patient::create([...$owner, 'site_id' => $this->site->id, 'health_facility_id' => $facility->id, 'code' => 'P1', 'first_name' => 'Marie', 'last_name' => 'Test', 'phone' => 'ancien 12']);
        $codes = ['patients.view', 'patients.manage', 'prescriptions.view', 'prescriptions.manage', 'stocks.view', 'stocks.manage', 'stocks.adjust', 'receipts.manage'];
        $role = Role::create(['code' => 'f3_test', 'name' => 'Essai F3']);
        $role->permissions()->attach(collect($codes)->map(fn ($code) => Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'essai'])->id));
        $user = User::factory()->create(['is_active' => true, 'organization_id' => $this->organization->id]);
        $user->roles()->attach($role, ['scope_type' => 'organization', 'scope_id' => $this->organization->id]);
        Sanctum::actingAs($user);
    }

    private function url(string $path): string
    {
        return "/api/v1/organizations/{$this->organization->id}/$path";
    }

    private function sendPatient(array $changes = [])
    {
        return $this->postJson($this->url('patients'), ['code' => 'N'.fake()->unique()->numberBetween(1, 99999), 'first_name' => 'Awa', 'last_name' => "N'Diaye", 'site_id' => $this->site->id, 'sex' => 'female', 'date_of_birth' => '1990-01-01', ...$changes]);
    }

    private function prescriptionData(array $changes = [], array $line = []): array
    {
        return ['patient_id' => $this->patient->id, 'site_id' => $this->site->id, 'reference' => 'R'.fake()->unique()->numberBetween(1, 99999), 'prescribed_on' => today()->toDateString(), 'prescriber_name' => 'Dr Test',
            'items' => [['product_id' => $this->product->id, 'quantity_prescribed' => 2, 'dosage' => '500 mg', 'frequency' => '2 fois', 'duration' => '5 jours', ...$line]], ...$changes];
    }

    private function movement(array $changes)
    {
        return $this->postJson($this->url('stocks/movements'), ['site_id' => $this->site->id, 'product_id' => $this->product->id, 'batch_id' => $this->batch->id, 'movement_type' => 'issue', 'quantity' => 1, ...$changes]);
    }

    /** Espaces, signes invisibles et téléphone : la fiche est rangée au propre. */
    public function test_patient_is_cleaned_before_being_saved(): void
    {
        $this->sendPatient(['first_name' => '  Awa   Marie ', 'last_name' => "N'Dia\u{200B}ye", 'phone' => '699 11 22 33', 'clinical_notes' => "Fièvre  > 38\nRevoir   lundi"])
            ->assertCreated()
            ->assertJsonPath('patient.first_name', 'Awa Marie')->assertJsonPath('patient.last_name', "N'Diaye")
            ->assertJsonPath('patient.phone', '+237 699112233')
            // Une note garde ses lignes, et le signe > y reste permis.
            ->assertJsonPath('patient.clinical_notes', "Fièvre > 38\nRevoir lundi");
    }

    /** Un faux nom, un faux numéro ou une date d'un autre siècle sont refusés. */
    public function test_patient_refuses_impossible_values(): void
    {
        foreach (['first_name' => '123', 'last_name' => '<b>x</b>', 'phone' => 'pas un numero', 'date_of_birth' => '1700-01-01'] as $field => $value) {
            $this->sendPatient([$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    /** Un ancien numéro mal écrit ne bloque pas une autre correction. */
    public function test_old_phone_does_not_block_another_change(): void
    {
        $this->putJson($this->url("patients/{$this->patient->id}"), ['code' => 'P1', 'first_name' => 'Marie', 'last_name' => 'Nouveau', 'phone' => 'ancien 12'])
            ->assertOk()->assertJsonPath('patient.last_name', 'Nouveau');
    }

    /** « % » et « _ » sont de simples lettres, et « search[]= » ne fait pas planter. */
    public function test_search_does_not_treat_percent_as_a_joker(): void
    {
        $this->getJson($this->url('patients?search=%25'))->assertOk()->assertJsonPath('total', 0);
        $this->getJson($this->url('patients?search=_'))->assertOk()->assertJsonPath('total', 0);
        $this->getJson($this->url('patients?search=mari'))->assertOk()->assertJsonPath('total', 1);
        $this->getJson($this->url('patients?search[]=a'))->assertOk();
    }

    /** Une ordonnance : référence, prescripteur, date et quantités possibles. */
    public function test_prescription_refuses_impossible_values(): void
    {
        foreach (['reference' => ['a'], 'prescriber_name' => '123', 'prescribed_on' => '1700-01-01'] as $field => $value) {
            $this->postJson($this->url('prescriptions'), $this->prescriptionData([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        foreach ([1e300, 0.00001, '1e5', 0, -1] as $quantity) {
            $this->postJson($this->url('prescriptions'), $this->prescriptionData([], ['quantity_prescribed' => $quantity]))->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity_prescribed');
        }
        $this->postJson($this->url('prescriptions'), $this->prescriptionData([], ['quantity_prescribed' => 0.5]))->assertCreated();
    }

    /** Le fichier joint : une vraie photo passe, un fichier piégé ou abîmé non. */
    public function test_attachment_must_be_a_readable_document(): void
    {
        Storage::fake('local');
        $send = fn (UploadedFile $file) => $this->post($this->url('prescriptions'), [...$this->prescriptionData(), 'attachment' => $file], ['Accept' => 'application/json']);
        $png = fn (int $side) => "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNCCCCC', $side, $side, 8, 2, 0, 0, 0).pack('N', 0);

        $send(UploadedFile::fake()->createWithContent('photo.png', $png(800)))->assertCreated();
        $send(UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF"))->assertCreated();
        foreach ([
            'photo.jpg' => '<?php echo 1;', 'photo.php' => $png(800), 'geante.png' => $png(60000),
            'cassee.jpg' => "\xff\xd8\xff\xe0\x00\x10JFIF\x00zzzz", 'piege.pdf' => "%PDF-1.4\n1 0 obj<</S/JavaScript/JS(x)>>endobj\n%%EOF",
        ] as $name => $content) {
            $send(UploadedFile::fake()->createWithContent($name, $content))->assertUnprocessable()->assertJsonValidationErrors('attachment');
        }
    }

    /** Le stock : une quantité absurde ou nulle n'entre jamais, une perte s'explique avec des mots. */
    public function test_stock_movement_refuses_absurd_quantities_and_empty_reasons(): void
    {
        foreach ([1e300, 0.00001, '1e2', -5] as $quantity) {
            $this->movement(['quantity' => $quantity])->assertUnprocessable()->assertJsonValidationErrors('quantity');
        }
        foreach ([null, '.', '.....'] as $reason) {
            $this->movement(['movement_type' => 'loss', 'reason' => $reason])->assertUnprocessable()->assertJsonValidationErrors('reason');
        }
        $this->movement(['movement_type' => 'loss', 'reason' => 'Boîte tombée', 'quantity' => 1.5])->assertCreated();
        $this->assertDatabaseHas('stock_balances', ['batch_id' => $this->batch->id, 'theoretical_quantity' => 48.5]);
    }

    /** Un nouveau lot a un vrai numéro et une date possible. */
    public function test_new_batch_needs_a_real_number_and_date(): void
    {
        $entry = ['movement_type' => 'entry', 'batch_id' => 'new'];
        $this->movement([...$entry, 'new_batch_number' => '<b>L</b>', 'new_batch_expires_on' => '2030-01-01'])->assertJsonValidationErrors('new_batch_number');
        $this->movement([...$entry, 'new_batch_number' => 'L2', 'new_batch_expires_on' => '1900-01-01'])->assertJsonValidationErrors('new_batch_expires_on');
        $this->movement([...$entry, 'new_batch_number' => null, 'new_batch_expires_on' => null])->assertJsonValidationErrors(['new_batch_number', 'new_batch_expires_on']);
    }

    /** Le nettoyage ne touche jamais un mot de passe. */
    public function test_cleaning_never_changes_a_password(): void
    {
        $request = Request::create('/x', 'POST', ['name' => '  a   b ', 'password' => '  a   b ', 'admin' => ['password' => ' c  d ']]);
        (new CleanFormInput)->handle($request, fn ($request) => response(''));

        $this->assertSame(['a b', '  a   b ', ' c  d '], [$request->input('name'), $request->input('password'), $request->input('admin.password')]);
    }
}
