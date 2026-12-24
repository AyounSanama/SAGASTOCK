<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Country;
use App\Models\Dispensation;
use App\Models\DispensationItem;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Product;
use App\Models\Project;
use App\Models\Role;
use App\Models\Site;
use App\Models\User;
use App\Services\HealthFacilityConfigurationService;
use App\Services\StockLedgerService;
use App\Support\Display;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use ZipArchive;

/**
 * Les rapports par période (semaine, mois, année) et leurs fichiers
 * Excel, Word, CSV (22/12/2026). Voir docs/rapports-modele.md.
 */
class PeriodicReportsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Site $site;

    private Product $product;

    /** Une FOSA avec un produit : 500 entrés en janvier, 40 dispensés en décembre. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->organization = Organization::create(['code' => 'ALIMA', 'name' => 'ALIMA']);
        $mission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'CM')->firstOrFail()->id, 'code' => 'MAROUA', 'name' => 'Coordination Maroua', 'is_active' => true]);
        $project = Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'P-VIH', 'name' => 'Projet VIH', 'order_period_months' => 3, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 1]);
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => 'CSI-1', 'name' => 'CSI Un', 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$project->id]);
        $this->site = app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility);
        $this->product = Product::create(['organization_id' => $this->organization->id, 'code' => 'PARA', 'name' => 'Paracétamol 500 mg', 'product_type' => 'medicine']);
        $batch = Batch::create(['organization_id' => $this->organization->id, 'product_id' => $this->product->id, 'batch_number' => 'L1', 'expires_on' => '2027-01-31', 'status' => 'available', 'unit_cost' => 100]);
        $ledger = app(StockLedgerService::class);

        Carbon::setTestNow('2026-01-05 09:00:00');
        $ledger->record($this->organization, $this->site, $batch, 'opening', 12500, null);
        Carbon::setTestNow('2026-12-10 10:00:00');
        $patient = Patient::create(['organization_id' => $this->organization->id, 'site_id' => $this->site->id, 'code' => 'P001', 'first_name' => 'Fictif', 'last_name' => 'Patient', 'sex' => 'female', 'is_active' => true]);
        $dispensation = Dispensation::create(['organization_id' => $this->organization->id, 'patient_id' => $patient->id, 'site_id' => $this->site->id, 'reference' => 'DSP-1', 'dispensed_at' => now(), 'status' => 'validated', 'destination_type' => 'patient']);
        DispensationItem::create(['dispensation_id' => $dispensation->id, 'product_id' => $this->product->id, 'batch_id' => $batch->id, 'quantity_requested' => 40, 'quantity' => 40, 'quantity_shortage' => 0]);
        $ledger->record($this->organization, $this->site, $batch, 'issue', 40, null);
        Carbon::setTestNow('2026-12-22 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Un compte actif avec un rôle sur le site. */
    private function user(string $role): User
    {
        $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => 'site', 'scope_id' => $this->site->id]);

        return $user;
    }

    /** L'adresse API d'un rapport. */
    private function api(string $query): string
    {
        return "/api/v1/organizations/{$this->organization->id}/reports{$query}";
    }

    /** L'Admin Projet et la Coordination voient leurs FOSA, jamais celles des autres. */
    public function test_project_and_coordination_admins_read_reports_of_their_own_facilities_only(): void
    {
        $mission = Mission::firstOrFail();
        $project = Project::firstOrFail();
        $make = function (string $code, Mission $m, ?Project $p): Site {
            $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $m->id, 'code' => $code, 'name' => "CSI $code", 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
            $facility->projects()->sync($p ? [$p->id] : []);

            return app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility);
        };
        $second = $make('DEUX', $mission, $project);
        // Même coordination, autre projet ; puis une autre coordination.
        $otherProject = Project::create([...$project->only(['organization_id', 'mission_id', 'order_period_months', 'delivery_lead_time_months', 'safety_stock_months']), 'code' => 'P-NUT', 'name' => 'Nutrition']);
        $sameMission = $make('TROIS', $mission, $otherProject);
        $otherMission = Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', 'TD')->firstOrFail()->id, 'code' => 'TCHAD', 'name' => 'Coordination Tchad', 'is_active' => true]);
        $foreign = $make('LOIN', $otherMission, null);

        $actor = function (string $role, string $type, string $id, bool $readOnly = false): User {
            $user = User::factory()->create(['organization_id' => $this->organization->id, 'is_active' => true, 'must_change_password' => false, 'read_only' => $readOnly]);
            $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $type, 'scope_id' => $id]);

            return $user;
        };
        $expected = [
            [$actor('project_admin', 'project', $project->id), [$this->site, $second], [$sameMission, $foreign], 'Projet VIH (2 FOSA)', true],
            [$actor('coordination_admin', 'mission', $mission->id), [$this->site, $second, $sameMission], [$foreign], 'Coordination Maroua (3 FOSA)', true],
            [$actor('coordination_admin', 'mission', $mission->id, true), [$this->site, $second, $sameMission], [$foreign], 'Coordination Maroua (3 FOSA)', false],
        ];
        foreach ($expected as [$user, $mine, $others, $label, $canExport]) {
            $this->actingAs($user);
            $data = $this->getJson($this->api('?type=activity&period=month&date=2026-12-22'))->assertOk()->json('data');
            $this->assertSame($label, $data['scope']['label']);
            $this->assertEqualsCanonicalizing(collect($mine)->pluck('id')->all(), array_column($data['scope']['available_sites'], 'id'));
            // Un site à soi : oui, et la liste de choix reste entière. Un site des autres : introuvable.
            $one = $this->getJson($this->api("?type=stock&period=month&site_id={$second->id}"))->assertOk()->json('data');
            $this->assertSame('CSI DEUX', $one['scope']['label']);
            $this->assertCount(count($mine), $one['scope']['available_sites']);
            foreach ($others as $other) {
                $this->getJson($this->api("?type=stock&period=month&site_id={$other->id}"))->assertNotFound();
                $this->get(route('modules.reports', ['site_id' => $other->id]))->assertNotFound();
                $this->get(route('modules.reports'))->assertDontSee($other->healthFacility->name);
            }
            $page = $this->get(route('modules.reports'))->assertOk()->assertSee($label)->assertSee('Toutes mes FOSA');
            $this->get(route('dashboard'))->assertSee(route('modules.reports'), false);
            // Dans les tableaux, on lit le nom de la FOSA.
            $rows = $this->getJson($this->api('?type=stock&period=month&date=2026-12-22'))->json('data.sections.1');
            $this->assertContains('FOSA', array_column($rows['columns'], 'label'));
            $this->assertSame('CSI Un', $rows['rows'][0]['site']);
            $status = $canExport ? 200 : 403;
            $canExport ? $page->assertSee('Télécharger le rapport') : $page->assertDontSee('Télécharger le rapport');
            $this->get(route('modules.reports.print'))->assertStatus($status);
            foreach (['xlsx', 'docx', 'csv'] as $format) {
                $this->get(route('modules.reports.export', ['format' => $format]))->assertStatus($status);
                $this->getJson($this->api("/export?type=activity&period=month&format=$format"))->assertStatus($status);
            }
        }
    }

    /** 23 h 30 UTC, c'est déjà 0 h 30 le lendemain au Cameroun. */
    public function test_a_report_day_starts_at_midnight_in_cameroon(): void
    {
        $this->actingAs($this->user('site_admin'));
        Dispensation::firstOrFail()->update(['dispensed_at' => '2026-12-31 23:30:00']);
        Carbon::setTestNow('2026-12-31 23:45:00');

        // Sans date choisie : le rapport du jour est celui du 1er janvier.
        $data = $this->getJson($this->api('?type=dispensations&period=day'))->assertOk()->json('data');
        $this->assertSame('2027-01-01', $data['period']['start']);
        $this->assertSame('2027-01-01', $data['sections'][1]['rows'][0]['date']);

        // La remise compte en janvier, plus en décembre.
        $this->assertCount(1, $this->getJson($this->api('?type=dispensations&period=month&date=2027-01-10'))->json('data.sections.1.rows'));
        $this->assertCount(0, $this->getJson($this->api('?type=dispensations&period=month&date=2026-12-10'))->json('data.sections.1.rows'));
    }

    public function test_monthly_stock_report_adds_up_opening_entries_exits_and_closing(): void
    {
        $this->actingAs($this->user('site_admin'));

        $data = $this->getJson($this->api('?type=stock&period=month&date=2026-12-22'))->assertOk()->json('data');

        $this->assertSame('Décembre 2026', $data['period']['label']);
        $this->assertSame(['2026-12-01', '2026-12-31'], [$data['period']['start'], $data['period']['end']]);
        $line = $data['sections'][0]['rows'][0];
        $this->assertSame('Paracétamol 500 mg', $line['product']);
        // 12 500 au début du mois, 40 sorties, 12 460 à la fin.
        $this->assertEquals([12500, 0, 40, 0, 12460], [$line['opening'], $line['entries'], $line['exits'], $line['adjustments'], $line['closing']]);
        // Un seul site : pas de colonne « Site » qui répéterait son nom.
        $this->assertNotContains('site', array_column($data['sections'][1]['columns'], 'key'));
    }

    public function test_weekly_and_yearly_periods_have_the_right_dates(): void
    {
        $this->actingAs($this->user('site_admin'));

        // Le rapport journalier : un seul jour, de minuit à minuit.
        $day = $this->getJson($this->api('?type=dispensations&period=day&date=2026-12-10'))->assertOk()->json('data');
        $this->assertSame(['Jeudi 10/12/2026', '2026-12-10', '2026-12-10'], [$day['period']['label'], $day['period']['start'], $day['period']['end']]);
        $this->assertSame(1, $day['summary'][0]['value']);
        $this->assertSame(0, $this->getJson($this->api('?type=dispensations&period=day&date=2026-12-11'))->json('data.summary.0.value'));

        $week = $this->getJson($this->api('?type=dispensations&period=week&date=2026-12-10'))->assertOk()->json('data');
        $this->assertSame(['2026-12-07', '2026-12-13'], [$week['period']['start'], $week['period']['end']]);
        $this->assertSame(1, $week['summary'][0]['value']);

        $year = $this->getJson($this->api('?type=stock&period=year&date=2026-06-01'))->assertOk()->json('data');
        $this->assertSame('Année 2026', $year['period']['label']);
        // Sur l'année, le stock initial du 5 janvier compte comme une entrée.
        $this->assertEquals([0, 12500, 40], [$year['sections'][0]['rows'][0]['opening'], $year['sections'][0]['rows'][0]['entries'], $year['sections'][0]['rows'][0]['exits']]);
    }

    public function test_each_report_type_builds_for_each_period(): void
    {
        $this->actingAs($this->user('site_admin'));

        foreach (['activity', 'stock', 'dispensations', 'receipts', 'inventories', 'orders', 'expiries'] as $type) {
            foreach (['day', 'week', 'month', 'year'] as $period) {
                $data = $this->getJson($this->api("?type={$type}&period={$period}"))->assertOk()->json('data');
                $this->assertNotEmpty($data['summary'], "$type/$period");
                $this->assertNotEmpty($data['sections'], "$type/$period");
            }
        }
        $this->getJson($this->api('?type=inconnu&period=month'))->assertUnprocessable();
        $this->getJson($this->api('?type=stock&period=jour'))->assertUnprocessable();
    }

    public function test_site_admin_downloads_excel_word_and_csv_following_the_charter(): void
    {
        $this->actingAs($this->user('site_admin'));

        $xlsx = $this->get($this->api('/export?type=dispensations&period=month&date=2026-12-22&format=xlsx'))->assertOk();
        $this->assertStringContainsString('PharmaCare-dispensations-mensuel-2026-12-01.xlsx', $xlsx->headers->get('Content-Disposition'));
        $sheet = $this->unzip($xlsx->getContent(), 'xl/sharedStrings.xml');
        $this->assertStringContainsString('Dispensations', $sheet);
        $this->assertStringContainsString('Décembre 2026', $sheet);

        $docx = $this->get($this->api('/export?type=dispensations&period=month&date=2026-12-22&format=docx'))->assertOk();
        $document = $this->unzip($docx->getContent(), 'word/document.xml');
        // La période sous le titre, et le type de période dans la fiche à droite.
        $this->assertStringContainsString('>Décembre 2026<', $document);
        $this->assertStringContainsString('>Mensuel<', $document);
        $this->assertStringContainsString('Paracétamol 500 mg', $document);
        // Les couleurs de la charte : en-tête de tableau Bleu Soin, période Orange Pharma.
        $this->assertStringContainsString('w:fill="4872C9"', $document);
        $this->assertStringContainsString('w:val="A46224"', $document);
        // Les panneaux de chiffres clés sur fond clair, comme le modèle du porteur.
        $this->assertStringContainsString('w:fill="F2F5FA"', $document);
        $this->assertStringContainsString('Édité par', $document);
        // Le pied de page : texte gris et « Page x / y », plus de bandeau vert.
        $footer = $this->unzip($docx->getContent(), 'word/footer1.xml');
        $this->assertStringNotContainsString('w:fill="3F6A40"', $footer);
        $this->assertStringContainsString('NUMPAGES', $footer);
        // Le titre et la période sont en haut : le pied ne les répète pas.
        $this->assertStringContainsString('>PharmaCare<', $footer);
        $this->assertStringNotContainsString('Dispensations', $footer);
        $this->assertStringNotContainsString('2026', $footer);
        // « Mensuel » est le type du rapport, pas une deuxième « Période ».
        $this->assertStringContainsString('>Type<', $document);
        $this->assertStringNotContainsString('>Période<', $document);
        // Le logo comme la page de connexion : « Pharma » orange, « Care » vert.
        $header = $this->unzip($docx->getContent(), 'word/header1.xml');
        $this->assertMatchesRegularExpression('/A46224.{0,400}>Pharma</s', $header);
        $this->assertMatchesRegularExpression('/2E7D32.{0,400}>Care</s', $header);

        $csv = $this->get($this->api('/export?type=stock&period=year&date=2026-12-22&format=csv'))->assertOk()->getContent();
        $this->assertStringStartsWith("\u{FEFF}PharmaCare;", $csv);
        $this->assertStringContainsString('Paracétamol 500 mg', $csv);
    }

    /** « 2,50 » et « 12 457,50 » : la virgule décimale n'est jamais remplacée par une espace. */
    public function test_decimal_numbers_keep_their_comma(): void
    {
        $exporter = \App\Services\Reports\ReportFileExporter::class;
        $this->assertSame('2,50', $exporter::text(2.5, 'quantity'));
        $this->assertSame("12\u{00A0}457,50", $exporter::text(12457.5, 'quantity'));
        $this->assertSame("12\u{00A0}500", $exporter::text(12500, 'quantity'));
    }

    /** Un seul jour : la date est sous le titre, elle ne revient pas à chaque ligne. */
    public function test_a_daily_report_does_not_repeat_its_date_on_each_line(): void
    {
        $this->actingAs($this->user('site_admin'));
        foreach (array_keys(\App\Services\Reports\PeriodicReportService::TYPES) as $type) {
            $day = $this->getJson($this->api('?type='.$type.'&period=day&date=2026-12-10'))->assertOk()->json('data');
            foreach ($day['sections'] as $section) {
                $this->assertNotContains('date', array_column($section['columns'], 'key'), $type);
                // Le mot « Total » reste écrit au début de la dernière ligne.
                if ($section['totals']) {
                    $this->assertSame('Total', $section['totals'][$section['columns'][0]['key']] ?? null, $type);
                }
            }
        }
        // Sur un mois, la date de chaque ligne est utile : elle reste.
        $month = $this->getJson($this->api('?type=dispensations&period=month&date=2026-12-10'))->json('data');
        $this->assertContains('date', array_column($month['sections'][1]['columns'], 'key'));
    }

    /** Une réception a la même feuille que les autres rapports, à l'écran et à l'impression. */
    public function test_a_receipt_uses_the_same_sheet_as_other_reports(): void
    {
        $user = $this->user('site_admin');
        $receipt = \App\Models\Receipt::create(['organization_id' => $this->organization->id, 'site_id' => $this->site->id, 'reference' => 'REC-7', 'received_on' => '2026-12-20', 'status' => 'draft', 'notes' => 'Carton ouvert', 'created_by' => $user->id]);
        $receipt->items()->create(['product_id' => $this->product->id, 'batch_id' => Batch::firstOrFail()->id, 'quantity_ordered' => 20, 'quantity_received' => 17.5, 'quantity_accepted' => 17, 'quantity_rejected' => 0.5, 'discrepancy_reason' => 'Boîte abîmée']);
        $url = "/organizations/{$this->organization->id}/receipts/{$receipt->id}";
        foreach ([$url, $url.'?print=1'] as $page) {
            $this->actingAs($user)->get($page)->assertOk()
                ->assertSee('pharmacare-logo-rapport.png')->assertSee('REC-7')->assertSee('CSI Un')
                ->assertSeeInOrder(['État', 'Brouillon', 'Édité par', $user->name, 'Édité le', '22/12/2026'])
                ->assertSee('87,50 %')->assertSee('Justification des écarts')->assertSee('Boîte abîmée')->assertSee('Carton ouvert');
        }
        // La feuille à imprimer porte le numéro de page.
        $this->actingAs($user)->get($url.'?print=1')->assertSee('counter(pages)', false);
    }

    /** Le fichier d'un inventaire : accents justes, FOSA, date, état, auteur, virgules. */
    public function test_the_inventory_file_says_where_when_and_who(): void
    {
        $user = $this->user('site_admin');
        $inventory = \App\Models\Inventory::create(['organization_id' => $this->organization->id, 'site_id' => $this->site->id, 'reference' => 'INV-9', 'inventory_type' => 'monthly', 'period_date' => '2026-12-21', 'status' => 'submitted', 'created_by' => $user->id]);
        $inventory->lines()->create(['product_id' => $this->product->id, 'batch_id' => Batch::firstOrFail()->id, 'theoretical_quantity' => 12460, 'physical_quantity' => 12457.5, 'variance_quantity' => -2.5, 'unit_cost' => 100, 'variance_value' => -250, 'justification' => 'Périmé']);
        $csv = $this->actingAs($user)->get("/organizations/{$this->organization->id}/inventories/{$inventory->id}/export")->assertOk()->getContent();
        $this->assertStringStartsWith("\u{FEFF}PharmaCare;", $csv);
        foreach (['Référence;INV-9', 'Structure;"CSI Un"', '21/12/2026', Display::inventoryStatus('submitted'), $user->name, 'PARA;"Paracétamol 500 mg";L1;12460;12457,5;-2,5;100;-250;Périmé'] as $text) {
            $this->assertStringContainsString($text, $csv);
        }
    }

    public function test_site_user_reads_reports_but_cannot_download_them(): void
    {
        $this->actingAs($this->user('site_user'));

        $this->getJson($this->api('?type=stock&period=month'))->assertOk();
        $this->get($this->api('/export?type=stock&period=month&format=xlsx'))->assertForbidden();
        $this->get(route('modules.reports'))->assertOk()->assertDontSee('PDF / Imprimer');
        $this->get(route('modules.reports.export', ['format' => 'csv']))->assertForbidden();
        $this->get(route('modules.reports.print'))->assertForbidden();
    }

    public function test_reports_stay_inside_the_persons_scope(): void
    {
        $other = Organization::create(['code' => 'AUTRE', 'name' => 'Autre ONG']);
        $this->actingAs($this->user('site_admin'));

        $this->getJson("/api/v1/organizations/{$other->id}/reports?type=stock&period=month")->assertNotFound();
        $this->getJson($this->api('?type=stock&period=month&site_id=inconnu'))->assertNotFound();
    }

    public function test_web_page_shows_the_report_and_its_downloads(): void
    {
        $this->actingAs($this->user('site_admin'));

        $this->get(route('modules.reports', ['type' => 'dispensations', 'period' => 'month', 'date' => '2026-12-22']))->assertOk()
            ->assertSee('Dispensations')->assertSee('Décembre 2026')->assertSee('Consommation par produit')
            ->assertSee('Excel')->assertSee('Word')->assertSee('CSV')->assertSee('PDF / Imprimer')->assertSee('Choisir une date')->assertSee('Journalier');
        // Les nombres à la française : « 12 460 ».
        $this->get(route('modules.reports', ['type' => 'stock', 'period' => 'month', 'date' => '2026-12-22']))->assertOk()
            ->assertSee('12'.Display::THOUSANDS.'460', false);
        $this->get(route('modules.reports.print', ['type' => 'stock', 'period' => 'year']))->assertOk()->assertSee('Enregistrer au format PDF');
        $this->get(route('modules.reports.export', ['type' => 'stock', 'period' => 'week', 'format' => 'docx']))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    }

    /** Lit un fichier à l'intérieur d'un .xlsx ou .docx (ce sont des zip). */
    private function unzip(string $bytes, string $inner): string
    {
        $path = tempnam(sys_get_temp_dir(), 'pczip');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'Le fichier doit être un zip valide.');
        $content = (string) $zip->getFromName($inner);
        $zip->close();
        @unlink($path);
        $this->assertNotSame('', $content, "$inner manque dans le fichier.");

        return $content;
    }
}
