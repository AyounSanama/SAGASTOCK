<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CatalogReference;
use App\Models\Country;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\ProductSpreadsheetService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** La Coordination crée ses produits, les relie aux niveaux de soins et les importe depuis Excel. */
class CoordinationProductsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $coordination;

    private Mission $mission;

    private CatalogReference $adults;

    private CatalogReference $malaria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        [$this->organization, $this->mission, $this->coordination] = $this->ngo('ALIMA');
        $this->adults = $this->ref($this->organization, 'target_population', 'ADULT', 'Adultes');
        $this->malaria = $this->ref($this->organization, 'pathology', 'PALU', 'Paludisme');
    }

    /** @return array{Organization, Mission, User} */
    private function ngo(string $code): array
    {
        $organization = Organization::create(['code' => $code, 'name' => $code]);
        $mission = Mission::create(['organization_id' => $organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => "M-$code", 'name' => "Mission $code"]);

        return [$organization, $mission, $this->user($organization, 'coordination_admin', 'mission', $mission->id)];
    }

    private function user(Organization $organization, string $role, string $scope, string $scopeId, array $more = []): User
    {
        $user = User::factory()->create(['organization_id' => $organization->id, 'is_active' => true, 'must_change_password' => false, ...$more]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $scope, 'scope_id' => $scopeId]);

        return $user;
    }

    private function ref(Organization $organization, string $type, string $code, string $name): CatalogReference
    {
        return CatalogReference::create(['organization_id' => $organization->id, 'reference_type' => $type, 'code' => $code, 'name' => $name]);
    }

    private function level(string $code): string
    {
        return CatalogReference::whereNull('organization_id')->where('reference_type', 'care_level')->where('code', $code)->value('id');
    }

    private function form(array $more = []): array
    {
        return ['code' => 'ACT-20', 'name' => 'Artéméther', 'product_type' => 'medicine', 'is_active' => '1', 'barcodes' => "111\n222",
            'links' => [['care_level_id' => $this->level('SSP'), 'target_population_id' => $this->adults->id, 'pathology_id' => $this->malaria->id]], ...$more];
    }

    /** Fabrique un vrai fichier Excel à partir de lignes. */
    private function excel(array $rows, ?array $titles = null): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([$titles ?? array_values(ProductSpreadsheetService::COLUMNS), ...$rows], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'essai');
        (new Xlsx($book))->setPreCalculateFormulas(false)->save($path);

        return new UploadedFile($path, 'produits.xlsx', null, null, true);
    }

    public function test_coordination_creates_links_changes_and_archives_a_product(): void
    {
        $this->actingAs($this->coordination)->post(route('projects.products.store'), $this->form())->assertSessionHasNoErrors()->assertRedirect(route('projects.products.index'));
        $product = $this->organization->products()->firstOrFail();
        $this->assertSame(['111', '222'], $product->codes()->orderBy('value')->pluck('value')->all());
        $this->get(route('projects.products.index'))->assertOk()->assertSee('Artéméther')->assertSee('Soins de santé primaire')->assertSee('Adultes');
        $this->get(route('projects.products.index', ['edit' => $product->id]))->assertOk()->assertSee('Modifier le produit');

        // Un lien inchangé garde sa fiche, le retiré disparaît, le nouveau arrive.
        $first = $product->standardLinks()->firstOrFail();
        $this->put(route('projects.products.update', $product), $this->form(['name' => 'Artéméther 20', 'links' => [
            3 => ['care_level_id' => $first->care_level_id, 'target_population_id' => $first->target_population_id, 'pathology_id' => $first->pathology_id],
            7 => ['care_level_id' => $this->level('PROG-LABO'), 'target_population_id' => '', 'pathology_id' => ''],
        ]]))->assertSessionHasNoErrors();
        $this->assertSame('Artéméther 20', $product->fresh()->name);
        $this->assertSame(2, $product->standardLinks()->count());
        $this->assertTrue($product->standardLinks()->whereKey($first->id)->exists());
        $this->assertTrue(AuditLog::where('event', 'product.updated')->exists());

        $this->delete(route('projects.products.archive', $product))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($product);
        $this->post(route('projects.products.restore', $product->id))->assertSessionHasNoErrors();
        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_wrong_choices_are_refused_and_organisations_stay_separate(): void
    {
        [$other, , $otherCoordination] = $this->ngo('MSF');
        $foreign = $this->ref($other, 'pathology', 'X', 'Étrangère');
        $this->actingAs($this->coordination);
        $this->post(route('projects.products.store'), $this->form(['links' => [['care_level_id' => $this->level('SSP'), 'pathology_id' => $foreign->id]]]))->assertSessionHasErrors('links');
        $this->post(route('projects.products.store'), $this->form(['links' => [['care_level_id' => '']]]))->assertSessionHasErrors();
        $this->assertSame(0, Product::count());

        $this->post(route('projects.products.store'), $this->form())->assertSessionHasNoErrors();
        $this->post(route('projects.products.store'), $this->form(['code' => 'AUTRE']))->assertSessionHasErrors('codes');
        $product = Product::firstOrFail();

        // L'autre ONG a le droit au même code-barres, mais ne touche pas à ce produit.
        $this->actingAs($otherCoordination)->post(route('projects.products.store'), $this->form(['links' => []]))->assertSessionHasNoErrors();
        $this->put(route('projects.products.update', $product), $this->form())->assertNotFound();
        $this->delete(route('projects.products.archive', $product))->assertNotFound();
        $this->get(route('projects.products.index', ['edit' => $product->id]))->assertNotFound();
    }

    public function test_only_a_writing_coordination_manages_products(): void
    {
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $this->mission->id, 'code' => 'P', 'name' => 'Projet']);
        $admin = $this->user($this->organization, 'project_admin', 'project', $project->id);
        $this->assertFalse($admin->hasPermission('products.manage'));
        $this->actingAs($admin)->get(route('projects.products.index'))->assertForbidden();
        $this->post(route('projects.products.store'), $this->form())->assertForbidden();

        $reader = $this->user($this->organization, 'coordination_admin', 'mission', $this->mission->id, ['read_only' => true]);
        $this->actingAs($reader)->get(route('projects.products.index'))->assertOk()->assertDontSee('Ajouter un produit');
        $this->post(route('projects.products.store'), $this->form())->assertForbidden();
        $this->post(route('projects.products.import.preview'), ['file' => $this->excel([])])->assertForbidden();
        $this->assertSame(0, Product::count());
    }

    public function test_excel_shows_a_preview_then_saves_everything_on_confirmation(): void
    {
        $known = Product::create(['organization_id' => $this->organization->id, 'code' => 'PARA', 'name' => 'Paracétamol', 'product_type' => 'medicine', 'strength' => '500 mg']);
        $known->standardLinks()->create(['organization_id' => $this->organization->id, 'care_level_id' => $this->level('SSS')]);
        $file = $this->excel([
            ['ACT-20', 'Artéméther', 'Boîte de 24', 'AL', 'medicament', '20/120', 6111234567890, 'Soins de santé primaire', 'adultes', 'PALU'],
            ['ACT-20', null, null, null, null, null, null, 'PEC-PALU', null, null],
            ['para', null, 'Boîte de 100', null, null, null, null, 'SSP', null, null],
        ]);
        $this->actingAs($this->coordination)->post(route('projects.products.import.preview'), ['file' => $file])->assertSessionHasNoErrors()->assertRedirect(route('projects.products.import'));
        $this->get(route('projects.products.import'))->assertOk()->assertSee('Confirmer l’import')->assertSee('Mise à jour');
        $this->assertSame(1, Product::count(), 'L’aperçu n’enregistre rien.');

        $this->post(route('projects.products.import.confirm'))->assertSessionHasNoErrors()->assertRedirect(route('projects.products.index'));
        $new = Product::where('code', 'ACT-20')->firstOrFail();
        $this->assertSame('6111234567890', $new->codes()->value('value'));
        $this->assertSame(2, $new->standardLinks()->count());
        $known->refresh();
        // Une case vide n'efface rien, et l'ancien lien reste.
        $this->assertSame(['Paracétamol', '500 mg', 'Boîte de 100', 2], [$known->name, $known->strength, $known->packaging, $known->standardLinks()->count()]);
        $this->assertSame([], Storage::disk('local')->allFiles('imports-produits'));
        $this->assertTrue(AuditLog::where('event', 'products.imported')->exists());
        $this->post(route('projects.products.import.confirm'))->assertSessionHasErrors('file');
    }

    public function test_one_wrong_line_blocks_the_whole_file_and_each_problem_is_named(): void
    {
        $this->actingAs($this->coordination)->post(route('projects.products.import.preview'), ['file' => $this->excel([
            ['BON', 'Produit juste', null, null, 'Médicament', null, null, 'SSP', null, null],
            ['FAUX', 'Produit faux', null, null, 'Bonbon', null, null, 'Niveau inventé', null, null],
            ['FORMULE', '=1+1', null, null, 'Médicament', null, null, null, 'Adultes', null],
        ])])->assertSessionHasNoErrors();
        $this->get(route('projects.products.import'))->assertOk()->assertSee('Bonbon')->assertSee('Niveau inventé')->assertSee('contient une formule')
            ->assertSee('Indiquez aussi le niveau de soins')->assertDontSee('Confirmer l’import');
        $this->post(route('projects.products.import.confirm'))->assertSessionHasErrors('file');
        $this->assertSame(0, Product::count());

        $this->post(route('projects.products.import.preview'), ['file' => $this->excel([['x']], ['Colonne'])])->assertSessionHasErrors('file');
        $this->post(route('projects.products.import.preview'), ['file' => UploadedFile::fake()->createWithContent('faux.xlsx', 'du texte')])->assertSessionHasErrors('file');
        $tooLong = array_map(fn ($i) => ["P$i", "Produit $i", null, null, 'Autre'], range(1, ProductSpreadsheetService::MAX_ROWS + 1));
        $this->post(route('projects.products.import.preview'), ['file' => $this->excel($tooLong)])->assertSessionHasErrors('file');
    }

    public function test_the_downloaded_file_can_be_imported_again_and_never_holds_a_formula(): void
    {
        $this->actingAs($this->coordination)->post(route('projects.products.store'), $this->form(['name' => '=SOMME(A1)', 'barcodes' => '111']));
        $path = app(ProductSpreadsheetService::class)->export($this->organization, true);
        $this->assertSame('=SOMME(A1)', IOFactory::load($path)->getSheet(0)->getCell('B2')->getValue());
        $this->assertSame('s', IOFactory::load($path)->getSheet(0)->getCell('B2')->getDataType());
        $preview = app(ProductSpreadsheetService::class)->preview($this->organization, $path);
        $this->assertSame([[], 0, 1, 1], [$preview['errors'], $preview['created'], $preview['updated'], $preview['links']]);
        $this->get(route('projects.products.export', ['modele' => 1]))->assertOk()->assertDownload('modele-produits-ALIMA.xlsx');
    }

    public function test_the_phone_saves_the_product_and_its_links_together(): void
    {
        Sanctum::actingAs($this->coordination);
        $url = "/api/v1/organizations/{$this->organization->id}/catalog/products";
        $data = ['code' => 'TDR', 'name' => 'Test rapide', 'product_type' => 'reagent', 'codes' => [['code_type' => 'barcode', 'value' => '333']], 'links' => [['care_level_id' => $this->level('PROG-LABO')]]];
        $id = $this->postJson($url, $data)->assertCreated()->json('product.id');
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.standard_links.0.care_level.name', 'Programme Laboratoire');
        // Un ancien téléphone n'envoie pas les liens : ils ne sont pas effacés.
        $this->putJson("$url/$id", array_diff_key([...$data, 'name' => 'Test rapide palu'], ['links' => 1]))->assertOk();
        $this->assertSame(1, Product::findOrFail($id)->standardLinks()->count());
        $this->putJson("$url/$id", [...$data, 'links' => []])->assertOk();
        $this->assertSame(0, Product::findOrFail($id)->standardLinks()->count());
    }

    public function test_the_phone_opens_the_products_page_with_the_addresses_it_really_uses(): void
    {
        Product::create(['organization_id' => $this->organization->id, 'code' => 'AMX', 'name' => 'Amoxicilline', 'product_type' => 'medicine', 'strength' => '500 mg']);
        Sanctum::actingAs($this->coordination);
        // La liste des organisations est fermée à la Coordination : la page ne doit pas en dépendre.
        $this->getJson('/api/v1/organizations')->assertForbidden();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.organization.id', $this->organization->id)->assertJsonFragment(['role' => 'coordination_admin']);
        $base = "/api/v1/organizations/{$this->organization->id}/catalog";
        foreach (['products', 'references', 'lists'] as $part) {
            $this->getJson("$base/$part?search=&type=&status=active")->assertOk();
        }
        // Les mots se cherchent un par un ; « % » reste une simple lettre.
        $this->getJson("$base/products?search=amoxi%20500")->assertJsonCount(1, 'data');
        $this->getJson("$base/products?search=amoxi%20250")->assertJsonCount(0, 'data');
        $this->getJson("$base/products?search=%25")->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/suggestions/products?q=amoxi%20500')->assertOk()->assertSee('Amoxicilline');
        $this->actingAs($this->coordination)->get(route('projects.products.index', ['search' => 'amoxi 500']))->assertSee('AMX');
    }
}
