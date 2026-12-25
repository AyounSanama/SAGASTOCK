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
use App\Services\ApplicationNavigationService;
use App\Services\HealthFacilityConfigurationService;
use App\Services\StockAnalysisService;
use App\Services\StockLedgerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Les analyses du stock (lots A1 à A5, 25/12/2026). Tous les résultats attendus ont
 * été calculés à la main. Aujourd'hui est le 22/12/2026 : les trois mois finis
 * sont septembre, octobre et novembre.
 */
class StockAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-12-22 12:00:00';

    private Organization $organization;

    private Mission $mission;

    private Project $project;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow(self::TODAY);
        $this->organization = Organization::create(['code' => 'ONG', 'name' => 'ONG Essai']);
        $this->mission = $this->mission('CM', 'NORD');
        $this->project = $this->project($this->mission, 'P1');
        $this->site = $this->facility('UN', $this->mission, $this->project);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mission(string $country, string $code): Mission
    {
        return Mission::create(['organization_id' => $this->organization->id, 'country_id' => Country::where('iso2', $country)->firstOrFail()->id, 'code' => $code, 'name' => "Coordination $code", 'is_active' => true]);
    }

    private function project(Mission $mission, string $code): Project
    {
        return Project::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => $code, 'name' => "Projet $code", 'order_period_months' => 1, 'delivery_lead_time_months' => 1, 'safety_stock_months' => 0.5]);
    }

    private function facility(string $code, Mission $mission, Project $project): Site
    {
        $facility = HealthFacility::create(['organization_id' => $this->organization->id, 'mission_id' => $mission->id, 'code' => $code, 'name' => "CSI $code", 'facility_type' => 'health_center', 'validation_status' => HealthFacility::STATUS_VALIDATED, 'is_active' => true]);
        $facility->projects()->sync([$project->id]);

        return app(HealthFacilityConfigurationService::class)->ensurePrimarySite($facility);
    }

    /** Un produit et son lot. */
    private function lot(string $code, string $expires = '2028-12-31'): Batch
    {
        $product = Product::firstOrCreate(['organization_id' => $this->organization->id, 'code' => $code], ['name' => "Produit $code", 'product_type' => 'medicine']);

        return Batch::create(['organization_id' => $this->organization->id, 'product_id' => $product->id, 'batch_number' => $code.'-'.Batch::count(), 'expires_on' => $expires, 'status' => 'available', 'unit_cost' => 1]);
    }

    /** Une entrée ou une sortie, un jour choisi. */
    private function move(Batch $lot, string $type, float $quantity, string $at, ?Site $site = null): void
    {
        Carbon::setTestNow($at);
        app(StockLedgerService::class)->record($this->organization, $site ?? $this->site, $lot, $type, $quantity, null);
        Carbon::setTestNow(self::TODAY);
    }

    /** Une remise, avec sa sortie de stock. « $sentAt » : le jour où le serveur l'a reçue. */
    private function give(Batch $lot, float $quantity, string $at, string $to = 'patient', float $returned = 0, ?string $sentAt = null, ?Site $site = null): void
    {
        $site ??= $this->site;
        $patient = Patient::firstOrCreate(['organization_id' => $this->organization->id, 'site_id' => $site->id, 'code' => 'P-'.$site->id], ['first_name' => 'Fictif', 'last_name' => 'Patient', 'sex' => 'female', 'is_active' => true]);
        Carbon::setTestNow($sentAt ?? $at);
        $dispensation = Dispensation::create(['organization_id' => $this->organization->id, 'patient_id' => $patient->id, 'site_id' => $site->id, 'reference' => 'D-'.Dispensation::count(), 'dispensed_at' => $at, 'status' => 'validated', 'destination_type' => $to]);
        DispensationItem::create(['dispensation_id' => $dispensation->id, 'product_id' => $lot->product_id, 'batch_id' => $lot->id, 'quantity_requested' => $quantity, 'quantity' => $quantity, 'quantity_shortage' => 0, 'quantity_returned' => $returned]);
        $ledger = app(StockLedgerService::class);
        $ledger->record($this->organization, $site, $lot, 'issue', $quantity, null, ['reference_type' => 'dispensation', 'reference_id' => $dispensation->id]);
        if ($returned > 0) {
            $ledger->record($this->organization, $site, $lot, 'return_in', $returned, null, ['reference_type' => 'dispensation_return', 'reference_id' => $dispensation->id]);
        }
        Carbon::setTestNow(self::TODAY);
    }

    /** La ligne d'un produit. */
    private function row(string $code, ?Site $site = null): array
    {
        $row = app(StockAnalysisService::class)->rows(collect([($site ?? $this->site)->id]))->firstWhere('code', $code);
        $this->assertNotNull($row);

        return $row;
    }

    private function user(string $role, string $type, ?string $id, bool $readOnly = false): User
    {
        $user = User::factory()->create(['organization_id' => $role === 'sago_admin' ? null : $this->organization->id, 'is_active' => true, 'must_change_password' => false, 'read_only' => $readOnly]);
        $user->roles()->attach(Role::where('code', $role)->firstOrFail(), ['scope_type' => $type, 'scope_id' => $id]);

        return $user;
    }

    /** L'exemple du porteur : 900 + 1 100 + 1 000 = 1 000 par mois ; 1 200 en stock = 1,2 mois. */
    public function test_average_and_months_of_stock_match_the_hand_made_example(): void
    {
        $lot = $this->lot('PARA');
        $this->move($lot, 'opening', 4700, '2026-01-05 09:00:00');
        $this->give($lot, 300, '2026-08-20 09:00:00'); // trop ancien
        $this->give($lot, 900, '2026-09-10 09:00:00');
        $this->give($lot, 1100, '2026-10-10 09:00:00', 'hospital_service');
        $this->give($lot, 1000, '2026-11-10 09:00:00');
        $this->give($lot, 200, '2026-12-10 09:00:00'); // mois pas fini

        $row = $this->row('PARA');
        $this->assertEquals([1000, 1200, 1.2, 3, 0, 'ok'], [$row['average'], $row['stock'], $row['coverage'], $row['months'], $row['stockout_days'], $row['status']]);
    }

    /** Une sortie à la main et une perte ne sont pas de la consommation ; un retour est enlevé. */
    public function test_only_patients_and_services_count_and_returns_are_removed(): void
    {
        $lot = $this->lot('AMOX');
        $this->move($lot, 'opening', 1000, '2026-01-05 09:00:00');
        $this->give($lot, 90, '2026-10-10 09:00:00', 'patient', 30);
        $this->give($lot, 50, '2026-10-11 09:00:00', 'community');
        $this->move($lot, 'issue', 100, '2026-10-12 09:00:00');
        $this->move($lot, 'loss', 10, '2026-10-13 09:00:00');

        // (90 − 30) ÷ 3 = 20. Stock : 1000 − 90 + 30 − 50 − 100 − 10 = 780 ; 780 ÷ 20 = 39 mois.
        $row = $this->row('AMOX');
        $this->assertEquals([20, 780, 39.0], [$row['average'], $row['stock'], $row['coverage']]);
    }

    /** Vide le 10, livré le 18 : 8 jours. Vide encore le 05/12 : rupture depuis 17 jours. */
    public function test_stockout_and_its_days(): void
    {
        $lot = $this->lot('RUPT');
        $this->move($lot, 'opening', 300, '2026-01-05 09:00:00');
        $this->give($lot, 300, '2026-11-10 09:00:00');
        $this->move($lot, 'receipt', 150, '2026-11-18 15:00:00');
        $this->give($lot, 150, '2026-12-05 09:00:00');

        $row = $this->row('RUPT');
        $this->assertEquals([100, 0, 0.0, 8, 'stockout', '2026-12-05', 17], [$row['average'], $row['stock'], $row['coverage'], $row['stockout_days'], $row['status'], $row['since'], $row['since_days']]);
    }

    /** On ne compte que les jours des mois finis, et rien pour un produit vidé et livré le même jour. */
    public function test_stockout_days_stay_inside_the_closed_months(): void
    {
        $long = $this->lot('LONG');
        $this->move($long, 'opening', 60, '2026-01-05 09:00:00');
        $this->give($long, 30, '2026-10-01 09:00:00');
        $this->give($long, 30, '2026-11-21 09:00:00'); // vide depuis le 21/11, encore aujourd'hui
        $same = $this->lot('MEME');
        $this->move($same, 'opening', 30, '2026-01-05 09:00:00');
        $this->give($same, 30, '2026-10-05 08:00:00');
        $this->move($same, 'receipt', 30, '2026-10-05 16:00:00');
        $early = $this->lot('AVANT');
        $this->move($early, 'opening', 30, '2026-01-05 09:00:00');
        $this->give($early, 30, '2026-08-20 09:00:00');
        $this->move($early, 'receipt', 30, '2026-09-06 09:00:00');

        // Du 21/11 au 01/12 : 10 jours. Depuis le 21/11 jusqu'au 22/12 : 31 jours.
        $row = $this->row('LONG');
        $this->assertEquals([10, 31], [$row['stockout_days'], $row['since_days']]);
        $this->assertSame(0, $this->row('MEME')['stockout_days']);
        // Du 01/09 au 06/09 : 5 jours (août n'est pas compté).
        $this->assertSame(5, $this->row('AVANT')['stockout_days']);
    }

    /** Des boîtes périmées ou bloquées ne peuvent pas être données : elles ne comptent pas. */
    public function test_expired_and_blocked_boxes_are_not_usable_stock(): void
    {
        $lot = $this->lot('PERIM', '2026-11-28');
        $this->move($lot, 'opening', 100, '2026-01-05 09:00:00');
        $this->give($lot, 30, '2026-10-10 09:00:00');
        // Encore bon le 28/11, plus le 29 : 2 jours jusqu'au 01/12, 23 jours jusqu'à aujourd'hui.
        $row = $this->row('PERIM');
        $this->assertEquals([10, 0, 'stockout', 2, '2026-11-29', 23], [$row['average'], $row['stock'], $row['status'], $row['stockout_days'], $row['since'], $row['since_days']]);

        // Une nouvelle boîte bonne : seule elle compte.
        $this->move($this->lot('PERIM'), 'receipt', 40, '2026-12-20 09:00:00');
        $this->assertEquals([40, 4.0, 'ok'], [$this->row('PERIM')['stock'], $this->row('PERIM')['coverage'], $this->row('PERIM')['status']]);

        // Un lot qui périme aujourd'hui est encore bon.
        $today = $this->lot('JOUR', '2026-12-22');
        $this->move($today, 'opening', 5, '2026-01-05 09:00:00');
        $this->assertEquals(5, $this->row('JOUR')['stock']);
        $today->update(['status' => 'blocked']);
        $this->assertEquals(0, $this->row('JOUR')['stock']);
    }

    /** Une FOSA récente : on divise par ses mois entiers ; aucun mois entier : pas de chiffre inventé. */
    public function test_a_young_facility_uses_its_own_full_months(): void
    {
        foreach ([['OCT01', '2026-10-01 09:00:00', 2, 45.0], ['OCT10', '2026-10-10 09:00:00', 1, 60.0], ['DEC', '2026-12-02 09:00:00', 0, null]] as [$code, $start, $months, $average]) {
            $site = $this->facility($code, $this->mission, $this->project);
            $lot = $this->lot("Y$code");
            $this->move($lot, 'opening', 500, $start, $site);
            if ($months > 0) {
                $this->give($lot, 30, '2026-10-15 09:00:00', site: $site);
                $this->give($lot, 60, '2026-11-15 09:00:00', site: $site);
            }
            $row = $this->row("Y$code", $site);
            $this->assertEquals([$months, $average], [$row['months'], $row['average']], $code);
        }
        $this->assertSame(['waiting', null, null], [$row['status'], $row['coverage'], $row['stockout_days']]);
        // Vide, mais sans moyenne : « Stock vide », pas « Rupture ».
        $this->give($lot, 500, '2026-12-10 09:00:00', site: $site);
        $this->assertSame('empty', $this->row('YDEC', $site)['status']);
    }

    /** Une remise hors ligne compte à sa vraie date, à l'heure du pays. */
    public function test_an_offline_dispensation_counts_on_its_real_day(): void
    {
        $lot = $this->lot('LIGNE');
        $this->move($lot, 'opening', 60, '2026-01-05 09:00:00');
        $this->give($lot, 30, '2026-11-20 09:00:00', sentAt: '2026-12-03 09:00:00');
        // 23 h 30 en temps universel = 1er décembre à 0 h 30 au Cameroun : pas novembre.
        $this->give($lot, 30, '2026-11-30 23:30:00', sentAt: '2026-12-04 09:00:00');
        $row = $this->row('LIGNE');
        $this->assertEquals([10, 'stockout', '2026-12-01'], [$row['average'], $row['status'], $row['since']]);
    }

    /** Une entrée écrite en retard ne crée pas une fausse rupture. */
    public function test_a_late_receipt_does_not_create_a_false_stockout(): void
    {
        $lot = $this->lot('TARD');
        $this->move($lot, 'opening', 10, '2026-01-05 09:00:00');
        $this->move($lot, 'receipt', 100, '2026-11-20 09:00:00');
        $this->give($lot, 50, '2026-11-10 09:00:00', sentAt: '2026-11-21 09:00:00');
        $this->assertSame(0, $this->row('TARD')['stockout_days']);
    }

    /** Les réglages de commande de la FOSA. */
    private function supply(?int $period, ?int $lead, ?float $safety, ?string $ordered, ?string $received = null): array
    {
        $facility = $this->site->healthFacility;
        $facility->update(['order_period_months' => $period, 'delivery_lead_time_months' => $lead, 'safety_stock_months' => $safety, 'order_submission_date' => $ordered, 'order_receipt_date' => $received]);

        return app(StockAnalysisService::class)->plans(collect([$this->site->id]))[$this->site->id];
    }

    /** Un produit donné 1 000 fois par mois, avec le stock qu'on veut aujourd'hui. */
    private function thousandPerMonth(string $code, float $left): void
    {
        $lot = $this->lot($code);
        $this->move($lot, 'opening', 3000 + $left, '2026-01-05 09:00:00');
        foreach (['09', '10', '11'] as $month) {
            $this->give($lot, 1000, "2026-$month-10 09:00:00");
        }
    }

    /** L'exemple du porteur : commande dans 15 jours, livraison en 1 mois, 1 200 en stock. */
    public function test_low_stock_and_exceptional_order_match_the_hand_made_example(): void
    {
        $this->thousandPerMonth('PARA', 1200);
        $plan = $this->supply(1, 1, 0.5, '2027-01-06');
        $this->assertEquals(['planned', 1.5, '2027-02-06', 2.5], [$plan['state'], $plan['wait'], $plan['expected_on'], $plan['maximum']]);
        // 1,2 mois < 1,5 mois : alerte. 1 000 × (1,5 + 0,5) − 1 200 = 800.
        $this->assertEquals(['low', 800], [$this->row('PARA')['status'], $this->row('PARA')['exceptional_order']]);
    }

    /** Une commande en route est attendue à sa date, on ne saute pas à la suivante. */
    public function test_an_order_on_its_way_is_never_skipped(): void
    {
        $this->thousandPerMonth('PARA', 1200);
        // Faite le 19/12, attendue le 19/01 : 28 jours, soit 0,933 mois.
        $plan = $this->supply(1, 1, 0.5, '2026-12-19');
        $this->assertSame(['waiting', '2027-01-19', 0], [$plan['state'], $plan['expected_on'], $plan['late_days']]);
        $this->assertEqualsWithDelta(28 / 30, $plan['wait'], 0.0001);
        // 1 000 × (0,933 + 0,5) − 1 200 = 233,3 : on arrondit à 234.
        $this->assertEquals(['ok', 234], [$this->row('PARA')['status'], $this->row('PARA')['exceptional_order']]);
        // Attendue aujourd'hui : pas encore en retard.
        $plan = $this->supply(1, 1, 0.5, '2026-11-22');
        $this->assertEquals(['waiting', 0, 0], [$plan['state'], $plan['late_days'], $plan['wait']]);
        // Une réception d'avant la commande, ou écrite pour plus tard, ne compte pas.
        $this->assertSame('waiting', $this->supply(1, 1, 0.5, '2026-12-19', '2026-12-01')['state']);
        $this->assertSame('waiting', $this->supply(1, 1, 0.5, '2026-12-19', '2027-01-10')['state']);
    }

    /** En retard : on attend toujours, et on alerte sous le stock de sécurité. */
    public function test_a_late_order_stays_expected_and_watches_the_safety_stock(): void
    {
        $this->thousandPerMonth('ASSEZ', 500);
        $this->thousandPerMonth('PEU', 300);
        $empty = $this->lot('VIDE');
        $this->move($empty, 'opening', 300, '2026-01-05 09:00:00');
        $this->give($empty, 300, '2026-11-10 09:00:00');
        // Attendue le 12/11 (délai 1 mois), même si plus d'une période est passée : 40 jours de retard.
        $plan = $this->supply(1, 1, 0.5, '2026-10-12');
        $this->assertEquals(['late', '2026-11-12', 40, 0], [$plan['state'], $plan['expected_on'], $plan['late_days'], $plan['wait']]);
        // Stock de sécurité : 500. Pile 500 : pas d'alerte. 300 : il en manque 200. Vide : 100 × 0,5 = 50.
        $this->assertEquals(['ok', null], [$this->row('ASSEZ')['status'], $this->row('ASSEZ')['exceptional_order']]);
        $this->assertEquals(['low', 200], [$this->row('PEU')['status'], $this->row('PEU')['exceptional_order']]);
        $this->assertEquals(['stockout', 50], [$this->row('VIDE')['status'], $this->row('VIDE')['exceptional_order']]);
    }

    /** Commande arrivée : la suivante part une période après. */
    public function test_after_arrival_the_next_order_is_one_period_later(): void
    {
        // Faite le 22/11, arrivée le 20/12, commande tous les 2 mois : suivante le 22/01 (31 jours).
        $plan = $this->supply(2, 1, 0.5, '2026-11-22', '2026-12-20');
        $this->assertSame(['received', '2027-01-22', '2027-02-22', 0], [$plan['state'], $plan['next_order_on'], $plan['expected_on'], $plan['order_overdue_days']]);
        $this->assertEqualsWithDelta(31 / 30 + 1, $plan['wait'], 0.0001);
        // Tous les mois, faite le 12/11 : la suivante devait partir le 12/12, il y a 10 jours.
        $plan = $this->supply(1, 1, 0.5, '2026-11-12', '2026-12-12');
        $this->assertEquals(['2026-12-12', 10, 1, '2027-01-22'], [$plan['next_order_on'], $plan['order_overdue_days'], $plan['wait'], $plan['expected_on']]);
    }

    /** Trop de stock : plus que livraison + période + sécurité (2,5 mois ici). */
    public function test_overstock_starts_above_the_maximum(): void
    {
        $this->thousandPerMonth('PILE', 2500);
        $this->thousandPerMonth('TROP', 2510);
        $this->supply(1, 1, 0.5, '2026-12-19');
        $this->assertSame(['ok', 'overstock'], [$this->row('PILE')['status'], $this->row('TROP')['status']]);
    }

    /** Une case vide : aucun chiffre inventé, et la page dit quoi remplir. */
    public function test_missing_settings_give_no_invented_figure(): void
    {
        $this->thousandPerMonth('PARA', 100);
        $plan = $this->supply(null, null, null, null);
        $this->assertSame(['Date de soumission de commande', 'Périodicité de commande', 'Délai de livraison', 'Stock de sécurité'], $plan['missing']);
        $this->assertSame(['unknown', null, null, null], [$plan['state'], $plan['wait'], $plan['maximum'], $plan['expected_on']]);
        $this->assertSame(['ok', null], [$this->row('PARA')['status'], $this->row('PARA')['exceptional_order']]);
        // Sans stock de sécurité : l'alerte marche, pas la quantité.
        $this->assertSame(['Stock de sécurité'], $this->supply(1, 1, null, '2026-12-19')['missing']);
        $this->assertSame(['low', null], [$this->row('PARA')['status'], $this->row('PARA')['exceptional_order']]);
    }

    /** Oublié sur l'étagère : en stock depuis 3 mois, sans aucune remise. */
    public function test_dormant_products(): void
    {
        $this->move($this->lot('DORT'), 'opening', 10, '2026-09-22 09:00:00');
        $this->move($this->lot('NEUF'), 'opening', 10, '2026-09-23 09:00:00');
        $this->move($this->lot('DEBUT'), 'opening', 10, '2026-01-05 09:00:00');
        // Remis ce mois-ci : sa moyenne est encore à 0, mais il sert.
        $used = $this->lot('SERT');
        $this->move($used, 'opening', 10, '2026-01-05 09:00:00');
        $this->give($used, 2, '2026-12-10 09:00:00');
        // Tout a été rendu : ce n'est pas une remise.
        $back = $this->lot('RENDU');
        $this->move($back, 'opening', 10, '2026-01-05 09:00:00');
        $this->give($back, 2, '2026-11-10 09:00:00', 'patient', 2);
        // Vide puis livré il y a peu : pas encore 3 mois en stock.
        $refill = $this->lot('RELIVRE');
        $this->move($refill, 'opening', 10, '2026-01-05 09:00:00');
        $this->move($refill, 'loss', 10, '2026-02-05 09:00:00');
        $this->move($refill, 'receipt', 10, '2026-12-01 09:00:00');

        foreach (['DORT' => 'dormant', 'NEUF' => 'unused', 'DEBUT' => 'dormant', 'SERT' => 'ok', 'RENDU' => 'dormant', 'RELIVRE' => 'unused'] as $code => $status) {
            $this->assertSame($status, $this->row($code)['status'], $code);
        }
        // 3 dormants sur 6 produits en stock : 50 %.
        $this->actingAs($this->user('site_admin', 'site', $this->site->id))->get(route('modules.analyses'))->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['dormant'] === 3 && $stats['dormant_share'] === 50.0);
    }

    /** Vide depuis longtemps : reste en rupture s'il servait encore quand il s'est vidé. */
    public function test_a_long_stockout_stays_a_stockout(): void
    {
        $long = $this->lot('LONGUE');
        $this->move($long, 'opening', 30, '2026-01-05 09:00:00');
        $this->give($long, 30, '2026-02-10 09:00:00');
        // Déjà oublié depuis longtemps quand il a périmé : simple stock vide.
        $old = $this->lot('OUBLIE', '2026-07-31');
        $this->move($old, 'opening', 30, '2025-01-05 09:00:00');
        $this->give($old, 10, '2025-02-10 09:00:00');

        $row = $this->row('LONGUE');
        $this->assertEquals(['stockout', '2026-02-10', 0, null, null], [$row['status'], $row['since'], $row['average'], $row['coverage'], $row['exceptional_order']]);
        $this->assertSame('empty', $this->row('OUBLIE')['status']);
        // Livré de nouveau : la rupture est finie.
        $this->move($long, 'receipt', 5, '2026-12-20 09:00:00');
        $this->assertSame('unused', $this->row('LONGUE')['status']);
    }

    /** La page montre le retard ; seul le Projet reçoit le lien pour compléter la fiche. */
    public function test_the_page_shows_deliveries_and_what_to_fill_in(): void
    {
        $this->thousandPerMonth('PARA', 300);
        $this->supply(1, 1, 0.5, '2026-11-12');
        $agent = $this->user('site_user', 'site', $this->site->id);
        $this->actingAs($agent)->get(route('modules.analyses'))->assertOk()
            ->assertSee('Livraison en retard')->assertSee('12/12/2026')->assertSee('Pré-rupture')->assertSee('Rien à compléter');
        $this->supply(null, 1, 0.5, null);
        $this->get(route('modules.analyses'))->assertOk()->assertSee('Date de commande à renseigner')->assertDontSee('Ouvrir les FOSA');
        $this->actingAs($this->user('project_admin', 'project', $this->project->id))->get(route('modules.analyses'))->assertOk()->assertSee('Ouvrir les FOSA');
        // Le bouton ne mène jamais à une page refusée.
        $this->get(route('modules.health-facilities'))->assertOk();
        $this->get(route('modules.analyses', ['status' => 'low']))->assertOk()->assertSee('Aucun produit trouvé');
        $this->actingAs($this->user('coordination_admin', 'mission', $this->mission->id))->get(route('modules.analyses'))->assertOk()->assertSee('Le Projet les remplit')->assertDontSee('Ouvrir les FOSA');
    }

    /** Un lot de plus, d'un produit donné 1 000 fois par mois. Aujourd'hui + 30 jours = 21/01/2027. */
    private function expiring(string $code): \Illuminate\Support\Collection
    {
        return app(StockAnalysisService::class)->expiringLots(collect([$this->site->id]))->where('code', $code)->values();
    }

    /** L'exemple du porteur : 1 500 dans 1 mois et 3 000 dans 3 mois, 1 000 par mois. */
    public function test_expiry_risk_matches_the_hand_made_example(): void
    {
        $this->thousandPerMonth('PARA', 0);
        // Entrés dans le désordre : c'est la date qui compte, pas l'ordre d'arrivée.
        $this->move($this->lot('PARA', '2027-03-22'), 'receipt', 3000, '2026-12-01 09:00:00');
        $this->move($this->lot('PARA', '2027-01-21'), 'receipt', 1500, '2026-12-02 09:00:00');

        $lots = $this->expiring('PARA');
        // A : 1 500 − 1 000 = 500. B : il reste 2 mois, 3 000 − 2 000 = 1 000.
        $this->assertSame([['2027-01-21', 30, 500], ['2027-03-22', 90, 1000]], $lots->map(fn (array $lot) => [$lot['expires_on'], $lot['days'], $lot['at_risk']])->all());
        $this->assertTrue($lots[1]['soon']);
    }

    /** Un petit lot utilisé à temps laisse sa place au suivant. */
    public function test_a_batch_used_in_time_is_not_at_risk(): void
    {
        $this->thousandPerMonth('PARA', 0);
        $this->move($this->lot('PARA', '2027-01-21'), 'receipt', 400, '2026-12-01 09:00:00');
        $this->move($this->lot('PARA', '2027-02-20'), 'receipt', 1650, '2026-12-01 09:00:00');
        // Bon pour 4 mois : 4 000 possibles, 400 + 1 600 déjà pris, 2 000 encore utilisables sur 1 000 : rien à risque.
        $this->move($this->lot('PARA', '2027-04-21'), 'receipt', 1000, '2026-12-01 09:00:00');
        // 2 mois : 2 000 − 400 = 1 600 utilisables sur 1 650 : 50 à risque. Le 3e lot, loin et sans risque, n'est pas montré.
        $this->assertSame([[400.0, 0], [1650.0, 50]], $this->expiring('PARA')->map(fn (array $lot) => [$lot['quantity'], $lot['at_risk']])->all());
    }

    /** Les limites : aujourd'hui, 90 jours, 91 jours, déjà périmé, mis de côté. */
    public function test_expiry_window_and_blocked_lots(): void
    {
        foreach (['JOUR' => '2026-12-22', 'J90' => '2027-03-22', 'J91' => '2027-03-23', 'PASSE' => '2026-12-21', 'BLOQUE' => '2027-01-10'] as $code => $date) {
            $lot = $this->lot($code, $date);
            $this->move($lot, 'opening', 5, '2026-12-01 09:00:00');
            if ($code === 'BLOQUE') {
                $lot->update(['status' => 'blocked']);
            }
        }
        $this->assertCount(1, $this->expiring('JOUR'));
        $this->assertCount(1, $this->expiring('J90'));
        $this->assertCount(0, $this->expiring('J91'));
        $this->assertCount(0, $this->expiring('PASSE'));
        $this->assertSame([true, false, null], [$this->expiring('BLOQUE')[0]['soon'], $this->expiring('BLOQUE')[0]['usable'], $this->expiring('BLOQUE')[0]['at_risk']]);
        // Le même nombre que la carte « Péremptions proches » de l'accueil.
        $user = $this->user('site_admin', 'site', $this->site->id);
        $this->assertSame(3, app(\App\Services\DashboardService::class)->build($user)['stats']['expiring_batches']);
        $this->actingAs($user)->get(route('modules.analyses.expiries'))->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats['soon'] === 3 && $stats['risk'] === 0)->assertSee('Mis de côté');
        // Le rapport n'oublie plus le dernier jour : 22/12 + 90 jours = 22/03.
        $report = $this->getJson("/api/v1/organizations/{$this->organization->id}/reports?type=expiries&period=day&date=2026-12-22")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['Produit JOUR', 'Produit J90', 'Produit PASSE', 'Produit BLOQUE'], array_column($report['sections'][0]['rows'], 'product'));
    }

    /** Un dormant ne sera pas utilisé : tout est à risque. Un produit trop récent : on ne sait pas. */
    public function test_expiry_risk_without_consumption(): void
    {
        $this->move($this->lot('DORT', '2028-12-31'), 'opening', 10, '2026-01-05 09:00:00');
        $this->move($this->lot('NEUF', '2027-01-31'), 'opening', 10, '2026-12-01 09:00:00');
        $this->assertSame([10, false], [$this->expiring('DORT')[0]['at_risk'], $this->expiring('DORT')[0]['soon']]);
        $this->assertNull($this->expiring('NEUF')[0]['at_risk']);
    }

    /** L'onglet « Péremptions » : filtres, recherche et droits. */
    public function test_expiry_page_filters_and_access(): void
    {
        $other = $this->facility('AUTRE', $this->mission, $this->project($this->mission, 'P2'));
        $this->move($this->lot('DORT', '2028-12-31'), 'opening', 10, '2026-01-05 09:00:00');
        $this->move($this->lot('PROCHE', '2027-01-31'), 'opening', 10, '2026-12-01 09:00:00');
        $this->move($this->lot('VOISIN', '2027-01-31'), 'opening', 10, '2026-12-01 09:00:00', $other);

        foreach ([['site_admin', 'site', $this->site->id], ['site_user', 'site', $this->site->id], ['project_admin', 'project', $this->project->id]] as $account) {
            $this->actingAs($this->user(...$account));
            $this->get(route('modules.analyses.expiries'))->assertOk()->assertSee('Produit DORT')->assertSee('Produit PROCHE')->assertDontSee('Produit VOISIN');
            $this->get(route('modules.analyses.expiries', ['site_id' => $other->id]))->assertNotFound();
        }
        $this->get(route('modules.analyses.expiries', ['status' => 'soon']))->assertSee('Produit PROCHE')->assertDontSee('Produit DORT');
        $this->get(route('modules.analyses.expiries', ['status' => 'risk']))->assertSee('Produit DORT')->assertDontSee('Produit PROCHE');
        $this->get(route('modules.analyses.expiries', ['search' => 'proche-']))->assertSee('Produit PROCHE')->assertDontSee('Produit DORT');
        $this->get(route('modules.analyses.expiries', ['search' => 'zzz']))->assertSee('Aucun lot trouvé');
        $this->actingAs($this->user('coordination_admin', 'mission', $this->mission->id, true))->get(route('modules.analyses.expiries'))->assertOk()->assertSee('Produit VOISIN');
        $this->actingAs($this->user('sago_admin', 'platform', null))->get(route('modules.analyses.expiries'))->assertForbidden();
    }

    /** Chacun voit ses FOSA, jamais celles des autres ; l'Admin Sago ne voit rien. */
    public function test_each_account_sees_only_its_facilities(): void
    {
        $other = $this->facility('AUTRE', $this->mission, $this->project($this->mission, 'P2'));
        $away = $this->mission('TD', 'TCHAD');
        $foreign = $this->facility('LOIN', $away, $this->project($away, 'P3'));
        foreach ([[$this->site, 'ICI'], [$other, 'VOISIN'], [$foreign, 'TCHAD']] as [$site, $code]) {
            $this->move($this->lot($code), 'opening', 10, '2026-01-05 09:00:00', $site);
        }
        $cases = [
            [$this->user('site_admin', 'site', $this->site->id), ['ICI'], ['VOISIN', 'TCHAD'], $other],
            [$this->user('site_user', 'site', $this->site->id), ['ICI'], ['VOISIN', 'TCHAD'], $other],
            [$this->user('project_admin', 'project', $this->project->id), ['ICI'], ['VOISIN', 'TCHAD'], $other],
            [$this->user('coordination_admin', 'mission', $this->mission->id), ['ICI', 'VOISIN'], ['TCHAD'], $foreign],
            [$this->user('coordination_admin', 'mission', $this->mission->id, true), ['ICI', 'VOISIN'], ['TCHAD'], $foreign],
        ];
        foreach ($cases as [$user, $seen, $hidden, $refused]) {
            $this->actingAs($user);
            $page = $this->get(route('modules.analyses'))->assertOk();
            foreach ($seen as $code) {
                $page->assertSee("Produit $code");
            }
            foreach ($hidden as $code) {
                $page->assertDontSee("Produit $code");
            }
            $this->get(route('modules.analyses', ['site_id' => $refused->id]))->assertNotFound();
            $navigation = app(ApplicationNavigationService::class);
            $this->assertContains('analyses', array_column($navigation->items($user), 'key'));
            // La même page est dans le menu du téléphone (lot A5).
            $this->assertContains('analyses', array_column($navigation->mobileItems($user), 'key'));
        }
        $sago = $this->user('sago_admin', 'platform', null);
        $this->actingAs($sago)->get(route('modules.analyses'))->assertForbidden();
        $this->assertNotContains('analyses', array_column(app(ApplicationNavigationService::class)->items($sago), 'key'));
    }

    /** Les filtres et la recherche sans accents. */
    public function test_filters_and_search(): void
    {
        $lot = $this->lot('RUPT');
        $lot->product->update(['name' => 'Étoile 500 mg']);
        $this->move($lot, 'opening', 30, '2026-01-05 09:00:00');
        $this->give($lot, 30, '2026-10-05 09:00:00');
        $this->move($this->lot('CALME'), 'opening', 10, '2026-01-05 09:00:00');
        $this->actingAs($this->user('site_admin', 'site', $this->site->id));
        $this->get(route('modules.analyses', ['status' => 'stockout']))->assertOk()->assertSee('Étoile 500 mg')->assertDontSee('Produit CALME');
        $this->get(route('modules.analyses', ['search' => 'etoile']))->assertOk()->assertSee('Étoile 500 mg')->assertDontSee('Produit CALME');
        $this->get(route('modules.analyses', ['search' => 'zzz']))->assertOk()->assertSee('Aucun produit trouvé');
        $this->get(route('modules.analyses', ['status' => 'inconnu', 'page' => 'abc']))->assertOk()->assertSee('Produit CALME');
    }

    /** Page, rapport et accueil de la FOSA donnent le même nombre de ruptures. */
    public function test_page_report_and_home_agree(): void
    {
        $used = $this->lot('UTILE');
        $this->move($used, 'opening', 30, '2026-01-05 09:00:00');
        $this->give($used, 30, '2026-10-05 09:00:00');
        // Un vieux produit, jamais remis : vide, mais pas en rupture.
        $old = $this->lot('VIEUX');
        $this->move($old, 'opening', 30, '2026-01-05 09:00:00');
        $this->move($old, 'loss', 30, '2026-02-05 09:00:00');

        $user = $this->user('site_admin', 'site', $this->site->id);
        $this->actingAs($user);
        $report = $this->getJson("/api/v1/organizations/{$this->organization->id}/reports?type=expiries&period=month&date=2026-12-22")->assertOk()->json('data');
        $sections = collect($report['sections'])->keyBy('title');
        $this->assertSame(['UTILE'], array_column($sections['Produits en rupture']['rows'], 'code'));
        $this->assertSame('2026-10-05', $sections['Produits en rupture']['rows'][0]['since']);
        $this->assertSame(['VIEUX'], array_column($sections['Autres stocks vides (sans consommation moyenne)']['rows'], 'code'));
        $this->assertSame(1, collect($report['summary'])->firstWhere('label', 'Produits en rupture')['value']);
        $this->assertSame(1, app(\App\Services\DashboardService::class)->build($user)['stats']['stockouts']);
        $this->assertCount(1, app(StockAnalysisService::class)->stockouts(collect([$this->site->id])));
    }

    /** La période change la moyenne : 1, 3, 6 ou 12 mois finis, jamais un mois incomplet. */
    public function test_the_period_changes_the_average(): void
    {
        $lot = $this->lot('PARA');
        $this->move($lot, 'opening', 10000, '2026-01-05 09:00:00');
        foreach (['06' => 600, '09' => 900, '10' => 1100, '11' => 700] as $month => $quantity) {
            $this->give($lot, $quantity, "2026-$month-10 09:00:00");
        }
        $average = fn (int $period) => app(StockAnalysisService::class)->rows(collect([$this->site->id]), $period)->map(fn (array $row) => [$row['months'], $row['average']])->first();
        $this->assertSame([1, 700.0], $average(1));
        $this->assertSame([3, 900.0], $average(3));
        $this->assertSame([6, 550.0], $average(6)); // 3 300 sur juin à novembre
        $this->assertSame([10, 330.0], $average(12)); // ouvert le 5 janvier : février à novembre
    }

    /** La période ne change pas les ruptures ni les dormants (règle des 3 mois). */
    public function test_the_period_keeps_stockouts_and_dormant_products(): void
    {
        $this->supply(1, 1, 0.5, '2027-01-06');
        $sleeping = $this->lot('DORT', '2027-06-30');
        $this->move($sleeping, 'opening', 300, '2026-01-05 09:00:00');
        $this->give($sleeping, 250, '2026-04-10 09:00:00');
        $empty = $this->lot('VIDE');
        $this->move($empty, 'opening', 30, '2026-01-05 09:00:00');
        $this->give($empty, 30, '2026-09-10 09:00:00');
        // Vidé par une perte, longtemps après sa dernière remise.
        $lost = $this->lot('PERTE');
        $this->move($lost, 'opening', 30, '2026-01-05 09:00:00');
        $this->give($lost, 10, '2026-03-10 09:00:00');
        $this->move($lost, 'loss', 20, '2026-10-10 09:00:00');

        foreach (StockAnalysisService::PERIODS as $period) {
            $rows = app(StockAnalysisService::class)->rows(collect([$this->site->id]), $period)->keyBy('code');
            $this->assertSame(['dormant', 'stockout', 'empty'], [$rows['DORT']['status'], $rows['VIDE']['status'], $rows['PERTE']['status']], "Sur $period mois");
            // On ne recommande pas ce qui ne sert plus.
            $this->assertNull($rows['DORT']['exceptional_order']);
            $this->assertNull($rows['PERTE']['exceptional_order']);
            $this->assertSame(50, app(StockAnalysisService::class)->expiringLots(collect([$this->site->id]), $period)->firstWhere('code', 'DORT')['at_risk']);
        }
    }

    /** Les filtres projet et période de la page. */
    public function test_project_and_period_filters(): void
    {
        $second = $this->project($this->mission, 'P2');
        $other = $this->facility('AUTRE', $this->mission, $second);
        $away = $this->project($this->mission('TD', 'TCHAD'), 'P3');
        $this->move($this->lot('ICI', '2027-01-21'), 'opening', 10, '2026-01-05 09:00:00');
        $this->move($this->lot('VOISIN', '2027-01-21'), 'opening', 10, '2026-01-05 09:00:00', $other);

        $this->actingAs($this->user('coordination_admin', 'mission', $this->mission->id));
        foreach (['modules.analyses', 'modules.analyses.expiries'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('Tous mes projets')->assertSee('Produit ICI')->assertSee('Produit VOISIN');
            $this->get(route($page, ['project_id' => $second->id]))->assertOk()->assertDontSee('Produit ICI')->assertSee('Produit VOISIN');
            // La FOSA d'un autre projet : on montre tout le projet choisi.
            $this->get(route($page, ['project_id' => $second->id, 'site_id' => $this->site->id]))->assertOk()->assertDontSee('Produit ICI')->assertSee('Produit VOISIN');
            $this->get(route($page, ['project_id' => $away->id]))->assertNotFound();
            // Une période inconnue : on garde 3 mois. Le choix suit d'un onglet à l'autre.
            $this->get(route($page, ['months' => '5']))->assertOk()->assertSee('<option value="3" selected', false);
            $this->get(route($page, ['months' => '12']))->assertOk()->assertSee('<option value="12" selected', false)->assertSee('peremptions?months=12', false);
        }
        $this->get(route('modules.analyses', ['months' => '12']))->assertSee('décembre 2025 – novembre 2026');
        // La FOSA n'a pas de filtre projet, et ne peut pas en ajouter un.
        $this->actingAs($this->user('site_admin', 'site', $this->site->id));
        $this->get(route('modules.analyses'))->assertOk()->assertDontSee('Tous mes projets')->assertSee('Période de la moyenne');
        $this->get(route('modules.analyses', ['project_id' => $this->project->id]))->assertNotFound();
    }

    /** Les accueils Projet et Coordination : mêmes chiffres que la page, une FOSA partagée comptée une fois au total. */
    public function test_project_and_coordination_homes_show_the_same_figures(): void
    {
        $second = $this->project($this->mission, 'P2');
        $shared = $this->facility('PARTAGE', $this->mission, $second);
        $shared->healthFacility->projects()->sync([$this->project->id, $second->id]);
        $foreign = $this->mission('TD', 'TCHAD');
        $far = $this->facility('LOIN', $foreign, $this->project($foreign, 'P3'));
        foreach ([$this->site, $shared, $far] as $site) {
            $lot = $this->lot('RUPT'.$site->code);
            $this->move($lot, 'opening', 30, '2026-01-05 09:00:00', $site);
            $this->give($lot, 30, '2026-10-05 09:00:00', site: $site);
        }
        // Un dormant qui périme bientôt : à risque.
        $this->move($this->lot('DORT', '2027-01-21'), 'opening', 10, '2026-01-05 09:00:00', $shared);

        $coordination = $this->user('coordination_admin', 'mission', $this->mission->id);
        $page = $this->actingAs($coordination)->get('/dashboard')->assertOk()->assertDontSee('Disponible avec les analyses de base');
        $stock = $page->viewData('stock');
        $this->assertSame([2, 0, 1, 1], [$stock['total']['stockouts'], $stock['total']['low'], $stock['total']['risk'], $stock['total']['soon']]);
        $this->assertSame([2, 1], [$stock['projects'][$this->project->id]['stockouts'], $stock['projects'][$second->id]['stockouts']]);
        $this->assertSame(2, $this->get(route('modules.analyses'))->viewData('stats')['stockouts']);
        $this->assertSame(1, $this->get(route('modules.analyses', ['project_id' => $second->id]))->viewData('stats')['stockouts']);
        $page->assertSee(e(route('modules.analyses', ['status' => 'stockout', 'project_id' => $second->id])), false);

        // Le Projet voit une ligne par FOSA, et rien des autres projets.
        $page = $this->actingAs($this->user('project_admin', 'project', $second->id))->get('/dashboard')->assertOk()->assertSee('Stock par FOSA');
        $this->assertSame(['CSI PARTAGE'], $page->viewData('stock')['sites'][$second->id]->pluck('site')->all());
        $this->assertSame([1, 1], [$page->viewData('stock')['projects'][$second->id]['stockouts'], $page->viewData('stock')['projects'][$second->id]['risk']]);

        // Droit de voir les rapports éteint : pas de chiffres du stock.
        Role::where('code', 'project_admin')->firstOrFail()->permissions()->detach(\App\Models\Permission::where('code', 'reports.view')->pluck('id'));
        $this->actingAs($this->user('project_admin', 'project', $second->id))->get('/dashboard')->assertOk()->assertDontSee('Stock par FOSA')->assertDontSee('Produits en rupture');
    }

    /** Une moyenne ou une date de livraison qui manque est dite, pas cachée derrière un zéro. */
    public function test_homes_say_what_is_not_known_yet(): void
    {
        $this->move($this->lot('NEUF'), 'opening', 10, '2026-12-05 09:00:00');
        $user = $this->user('project_admin', 'project', $this->project->id);
        $page = $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Moyenne pas encore connue :');
        $this->assertSame([1, 1], [$page->viewData('stock')['projects'][$this->project->id]['waiting'], $page->viewData('stock')['projects'][$this->project->id]['unplanned']]);
        Carbon::setTestNow('2027-02-02 12:00:00');
        $this->get('/dashboard')->assertOk()->assertDontSee('Moyenne pas encore connue :')->assertSee('FOSA sans date de livraison :');
    }

    /** Le téléphone reçoit les mêmes chiffres que le site, et seulement les FOSA de la personne. */
    public function test_the_phone_receives_the_same_analyses(): void
    {
        $second = $this->project($this->mission, 'P2');
        $other = $this->facility('AUTRE', $this->mission, $second);
        $other->healthFacility->projects()->sync([$this->project->id, $second->id]);
        $away = $this->mission('TD', 'TCHAD');
        $far = $this->facility('LOIN', $away, $this->project($away, 'P3'));
        $this->supply(1, 1, 0.5, '2027-01-06');
        $this->thousandPerMonth('PARA', 1200);
        foreach ([$other, $far] as $site) {
            $lot = $this->lot('RUPT'.$site->code);
            $this->move($lot, 'opening', 30, '2026-01-05 09:00:00', $site);
            $this->give($lot, 30, '2026-10-05 09:00:00', site: $site);
        }
        $this->move($this->lot('DORT', '2027-01-21'), 'opening', 10, '2026-01-05 09:00:00');

        \Laravel\Sanctum\Sanctum::actingAs($coordination = $this->user('coordination_admin', 'mission', $this->mission->id));
        $data = $this->getJson('/api/v1/stock-analysis')->assertOk()->json('data');
        $this->assertSame([3, ['2026-09', '2026-10', '2026-11']], [$data['period'], $data['months']]);
        $this->assertSame(['CSI AUTRE', 'CSI UN'], array_column($data['sites'], 'site'));
        $this->assertCount(2, $data['sites'][0]['project_ids']);
        $this->assertSame([$this->project->id], $data['sites'][1]['project_ids']);
        $this->assertSame([1, 0], [$data['sites'][0]['stockouts'], $data['sites'][1]['stockouts']]);
        $this->assertSame([1, 1], [$data['sites'][1]['low'], $data['sites'][1]['risk']]);
        $this->assertSame('planned', $data['sites'][1]['plan']['state']);
        $product = collect($data['products'])->firstWhere('code', 'PARA');
        $this->assertEquals([1000, 1.2, 'low'], [$product['average'], $product['coverage'], $product['status']]);
        $this->assertSame(['DORT'], array_column($data['lots'], 'code'));
        $this->assertCount(2, $data['projects']);
        // Mêmes comptes que la page du site.
        $web = $this->actingAs($coordination)->get(route('modules.analyses'))->viewData('stats');
        $this->assertSame([$web['products'], $web['stockouts'], $web['low']], [count($data['products']), collect($data['products'])->where('status', 'stockout')->count(), collect($data['products'])->where('status', 'low')->count()]);

        // Une autre période ; une période inconnue revient à 3 mois.
        $this->assertCount(12, $this->getJson('/api/v1/stock-analysis?months=12')->json('data.months'));
        $this->assertSame(3, $this->getJson('/api/v1/stock-analysis?months=7')->json('data.period'));

        // La FOSA : elle seule, sans liste de projets. L'Admin Sago : refusé.
        \Laravel\Sanctum\Sanctum::actingAs($this->user('site_user', 'site', $this->site->id));
        $mine = $this->getJson('/api/v1/stock-analysis')->assertOk()->json('data');
        $this->assertSame([['CSI UN'], []], [array_column($mine['sites'], 'site'), $mine['projects']]);
        \Laravel\Sanctum\Sanctum::actingAs($this->user('sago_admin', 'platform', null));
        $this->getJson('/api/v1/stock-analysis')->assertForbidden();
    }
}
