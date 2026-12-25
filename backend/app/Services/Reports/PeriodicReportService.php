<?php

namespace App\Services\Reports;

use App\Models\Dispensation;
use App\Models\DispensationItem;
use App\Models\Inventory;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\Site;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\ApplicationNavigationService;
use App\Services\GovernanceService;
use App\Services\StockAnalysisService;
use App\Services\UserScopeService;
use App\Support\Display;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Fabrique un rapport (jour, semaine, mois ou année) sous une forme simple, la même
 * pour le site et pour le téléphone : un titre, une période, des chiffres clés
 * et des tableaux. Les fichiers (Word, Excel, CSV, PDF) sont faits ensuite à
 * partir de cette forme, sans refaire de calcul. Voir docs/rapports-modele.md.
 *
 * Les valeurs restent brutes (nombres, dates AAAA-MM-JJ) : chaque fichier les
 * écrit à la française (12 500 ; 22/12/2026).
 */
class PeriodicReportService
{
    /** Les rapports qu'on sait faire, avec leur titre. */
    public const TYPES = [
        'activity' => 'Rapport d’activité',
        'stock' => 'Stock et consommation',
        'dispensations' => 'Dispensations',
        'receipts' => 'Réceptions',
        'inventories' => 'Inventaires',
        'orders' => 'Commandes',
        'expiries' => 'Péremptions et ruptures',
    ];

    /** Les périodes possibles. */
    public const PERIODS = ['day' => 'Journalier', 'week' => 'Hebdomadaire', 'month' => 'Mensuel', 'year' => 'Annuel'];

    /** Les mouvements qui font entrer du stock (les autres le font sortir). */
    private const ENTRIES = ['opening', 'receipt', 'entry', 'return_in', 'transfer_in', 'adjustment_in', 'quarantine_release'];

    /** Les mouvements comptés comme « ajustements » (inventaire, pertes…). */
    private const ADJUSTMENTS = ['adjustment_in', 'adjustment_out', 'loss', 'damage', 'expiry', 'quarantine', 'quarantine_release', 'destruction'];

    /** Les noms français des états des commandes et des réceptions. */
    private const ORDER_STATUSES = ['draft' => 'Brouillon', 'submitted' => 'En approbation', 'approved' => 'Approuvée', 'rejected' => 'Refusée', 'preparing' => 'En préparation', 'completed' => 'Clôturée'];

    private const RECEIPT_STATUSES = ['draft' => 'Brouillon', 'validated' => 'Validée', 'refused' => 'Refusée'];

    /** Le nom à écrire pour chaque site (clé : l'identifiant du site). */
    private array $siteNames = [];

    public function __construct(private readonly UserScopeService $scopes) {}

    /**
     * Le rapport demandé.
     *
     * @param  string  $type  une clé de TYPES
     * @param  string  $period  day, week, month ou year
     * @param  string|null  $date  un jour de la période (aujourd'hui sinon)
     * @param  string|null  $siteId  un seul site, sinon tous ceux de la personne
     * @return array<string, mixed>
     */
    public function build(User $user, Organization $organization, string $type, string $period, ?string $date = null, ?string $siteId = null): array
    {
        if (! isset(self::TYPES[$type])) {
            throw ValidationException::withMessages(['type' => 'Ce rapport n’existe pas.']);
        }
        if (! isset(self::PERIODS[$period])) {
            throw ValidationException::withMessages(['period' => 'Choisissez un jour, une semaine, un mois ou une année.']);
        }
        [$start, $end, $label] = $this->period($period, $date);
        // Tous les sites de la personne (pour la liste de choix), puis ceux du rapport.
        $available = $this->sites($user, $organization, null);
        $this->siteNames = $this->names($user, $available);
        $sites = $this->sites($user, $organization, $siteId);
        $ids = $sites->pluck('id');

        $report = [
            'type' => $type,
            'title' => self::TYPES[$type],
            'period' => ['kind' => $period, 'kind_label' => self::PERIODS[$period], 'label' => $label, 'start' => $start->toDateString(), 'end' => $end->toDateString()],
            'generated_at' => now()->toIso8601String(),
            'generated_by' => $user->name,
            'scope' => [
                'organization' => $organization->name,
                'sites' => $sites->map(fn (Site $site) => $this->siteName($site))->values()->all(),
                'label' => $this->structure($user, $sites),
                'available_sites' => $available->map(fn (Site $site) => ['id' => $site->id, 'name' => $this->siteName($site)])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            ],
            'summary' => [],
            'sections' => [],
        ];

        $parts = match ($type) {
            'activity' => $this->activity($ids, $start, $end),
            'stock' => $this->stock($ids, $start, $end),
            'dispensations' => $this->dispensations($ids, $start, $end),
            'receipts' => $this->receipts($ids, $start, $end),
            'inventories' => $this->inventories($ids, $start, $end),
            'orders' => $this->orders($ids, $start, $end),
            'expiries' => $this->expiries($ids, $end),
        };

        // Un seul site : la colonne « Site » répéterait le même nom à chaque
        // ligne. Le nom du site est déjà dans l'en-tête, on l'enlève.
        if ($sites->count() === 1) {
            $parts['sections'] = array_map(function (array $section) {
                $section['columns'] = array_values(array_filter($section['columns'], fn ($c) => $c['key'] !== 'site'));

                return $section;
            }, $parts['sections']);
        }

        // Un seul jour : la colonne « Date » répéterait ce jour à chaque ligne.
        // Il est déjà sous le titre. Le mot « Total » passe dans la case suivante.
        if ($period === 'day') {
            $parts['sections'] = array_map(function (array $section) {
                $section['columns'] = array_values(array_filter($section['columns'], fn ($c) => $c['key'] !== 'date'));
                if (isset($section['totals']['date'])) {
                    $section['totals'] = [$section['columns'][0]['key'] => $section['totals']['date'], ...array_diff_key($section['totals'], ['date' => 1])];
                }

                return $section;
            }, $parts['sections']);
        }

        return [...$report, ...$parts];
    }

    /**
     * Le début, la fin et le nom français d'une période.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string}
     */
    public function period(string $period, ?string $date): array
    {
        try {
            // Les jours commencent à minuit, à l'heure du pays.
            $day = CarbonImmutable::parse($date ? CarbonImmutable::parse($date)->toDateString() : LocalTime::today()->toDateString(), LocalTime::zone());
        } catch (\Throwable) {
            throw ValidationException::withMessages(['date' => 'Cette date n’est pas valide.']);
        }
        $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

        $days = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

        return match ($period) {
            // Un seul jour : de minuit à minuit.
            'day' => [
                $day->startOfDay(),
                $day->endOfDay(),
                ucfirst($days[$day->dayOfWeekIso - 1]).' '.$day->format('d/m/Y'),
            ],
            'week' => [
                $start = $day->startOfWeek(CarbonImmutable::MONDAY)->startOfDay(),
                $end = $start->addDays(6)->endOfDay(),
                'Semaine '.$start->isoWeek().' · du '.$start->format('d/m/Y').' au '.$end->format('d/m/Y'),
            ],
            'month' => [
                $day->startOfMonth()->startOfDay(),
                $day->endOfMonth()->endOfDay(),
                ucfirst($months[$day->month - 1]).' '.$day->year,
            ],
            'year' => [
                $day->startOfYear()->startOfDay(),
                $day->endOfYear()->endOfDay(),
                'Année '.$day->year,
            ],
        };
    }

    /**
     * La période dite dans une phrase : « ce jour », « du 07/12/2026
     * au 13/12/2026 », « en novembre 2026 », « en 2026 ».
     */
    private function when(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        if ($start->isSameDay($end)) {
            return 'ce jour'; // la date est déjà sous le titre
        }
        if ($start->dayOfYear === 1 && $end->month === 12 && $end->day === 31) {
            return 'en '.$start->year;
        }
        if ($start->day === 1 && $end->isSameDay($start->endOfMonth())) {
            return 'en '.$months[$start->month - 1].' '.$start->year;
        }

        return 'du '.$start->format('d/m/Y').' au '.$end->format('d/m/Y');
    }

    /**
     * Le nom de chaque site. L'équipe d'un seul site lit son nom. Avec
     * plusieurs, on écrit la FOSA (les sites s'appellent souvent tous
     * « Pharmacie principale »), et le site aussi si la FOSA en a plusieurs.
     *
     * @return array<string, string>
     */
    private function names(User $user, Collection $sites): array
    {
        // L'Admin Projet et la Coordination pensent en FOSA, même s'il n'y en a qu'une.
        $byFacility = $sites->count() > 1 || in_array(app(GovernanceService::class)->roleCode($user), [GovernanceService::PROJECT_ADMIN, GovernanceService::COORDINATION_ADMIN], true);
        $perFacility = $sites->countBy('health_facility_id');

        return $sites->mapWithKeys(function (Site $site) use ($byFacility, $perFacility) {
            $facility = $site->healthFacility?->name;
            if (! $byFacility || ! $facility) {
                return [$site->id => $site->name];
            }

            return [$site->id => $perFacility[$site->health_facility_id] > 1 ? "$facility · {$site->name}" : $facility];
        })->all();
    }

    /** Le nom à écrire pour ce site. */
    private function siteName(?Site $site): ?string
    {
        return $site ? ($this->siteNames[$site->id] ?? $site->name) : null;
    }

    /**
     * Le nom écrit à côté de « Structure » : le site s'il est seul, sinon le
     * projet ou la coordination de la personne, avec le nombre de FOSA.
     */
    private function structure(User $user, Collection $sites): string
    {
        if ($sites->count() === 1) {
            return $this->siteName($sites->first());
        }
        $count = $sites->isEmpty() ? 'aucune FOSA' : $sites->pluck('health_facility_id')->unique()->count().' FOSA';
        $context = app(ApplicationNavigationService::class)->context($user);
        $name = match (app(GovernanceService::class)->roleCode($user)) {
            GovernanceService::PROJECT_ADMIN => $this->scopes->projectIds($user)->count() === 1 ? $context['project'] : null,
            GovernanceService::COORDINATION_ADMIN => $this->scopes->coordinationMissionIds($user)->count() === 1 ? $context['coordination'] : null,
            default => null,
        };

        return $name ? "$name ($count)" : ucfirst($count);
    }

    /** Les sites que la personne a le droit de voir dans cette organisation. */
    private function sites(User $user, Organization $organization, ?string $siteId): Collection
    {
        $sites = $this->scopes->sites($user)->where('organization_id', $organization->id)->orderBy('name')->with('healthFacility:id,name')->get(['sites.id', 'sites.name', 'sites.health_facility_id']);
        if ($siteId !== null && $siteId !== '') {
            $sites = $sites->where('id', $siteId)->values();
            abort_if($sites->isEmpty(), 404);
        }

        return $sites;
    }

    /** La synthèse : quelques chiffres de chaque module, puis la consommation. */
    private function activity(Collection $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $stock = $this->stock($ids, $start, $end);

        return [
            'summary' => [
                ['group' => 'Activité', 'label' => 'Dispensations', 'value' => Dispensation::whereIn('site_id', $ids)->whereBetween('dispensed_at', [$start->utc(), $end->utc()])->count()],
                ['group' => 'Activité', 'label' => 'Réceptions validées', 'value' => Receipt::whereIn('site_id', $ids)->where('status', 'validated')->whereBetween('received_on', [$start->toDateString(), $end->toDateString()])->count()],
                ['group' => 'Activité', 'label' => 'Inventaires validés', 'value' => Inventory::whereIn('site_id', $ids)->where('status', 'validated')->whereBetween('period_date', [$start->toDateString(), $end->toDateString()])->count()],
                ['group' => 'Activité', 'label' => 'Commandes', 'value' => SupplyOrder::whereIn('requesting_site_id', $ids)->whereBetween('created_at', [$start->utc(), $end->utc()])->count()],
                ...$stock['summary'],
            ],
            'sections' => $stock['sections'],
        ];
    }

    /**
     * Stock et consommation : pour chaque produit, le stock au début, les
     * entrées, les sorties, les ajustements et le stock à la fin. Puis l'état
     * des lots à la fin de la période.
     */
    private function stock(Collection $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $when = $this->when($start, $end);
        $movements = StockMovement::with('product:id,code,name')->whereIn('site_id', $ids)->where('created_at', '<=', $end->utc())->get(['product_id', 'movement_type', 'quantity', 'created_at']);
        $rows = $movements->groupBy('product_id')->map(function (Collection $items) use ($start) {
            $before = $items->filter(fn ($m) => $m->created_at < $start);
            $during = $items->filter(fn ($m) => $m->created_at >= $start);
            $adjust = $during->filter(fn ($m) => in_array($m->movement_type, self::ADJUSTMENTS, true));
            $flow = $during->reject(fn ($m) => in_array($m->movement_type, self::ADJUSTMENTS, true));
            $product = $items->first()->product;

            return [
                'code' => $product?->code,
                'product' => $product?->name,
                'opening' => round((float) $before->sum('quantity'), 4),
                'entries' => round((float) $flow->filter(fn ($m) => in_array($m->movement_type, self::ENTRIES, true))->sum('quantity'), 4),
                'exits' => round(abs((float) $flow->reject(fn ($m) => in_array($m->movement_type, self::ENTRIES, true))->sum('quantity')), 4),
                'adjustments' => round((float) $adjust->sum('quantity'), 4),
                'closing' => round((float) $items->sum('quantity'), 4),
            ];
        })->sortBy('product')->values();

        $lots = StockBalance::with(['product:id,code,name', 'batch:id,batch_number,expires_on,origin_id', 'site:id,name'])
            ->whereIn('site_id', $ids)->where('theoretical_quantity', '>', 0)->get()
            ->sortBy(fn ($b) => $b->batch?->expires_on?->toDateString() ?? '9999')
            ->map(fn (StockBalance $b) => [
                'product' => $b->product?->name,
                'batch' => $b->batch?->fullName(),
                'expires_on' => $b->batch?->expires_on?->toDateString(),
                'site' => $this->siteName($b->site),
                'quantity' => (float) $b->theoretical_quantity,
            ])->values();

        return [
            'summary' => [
                ['group' => 'Stock (en unités)', 'label' => 'Entrées', 'value' => (float) $rows->sum('entries'), 'unit' => 'unités'],
                ['group' => 'Stock (en unités)', 'label' => 'Sorties', 'value' => (float) $rows->sum('exits'), 'unit' => 'unités'],
                ['group' => 'Stock (en unités)', 'label' => 'Stock en fin de période', 'value' => (float) $rows->sum('closing'), 'unit' => 'unités'],
            ],
            'sections' => [
                [
                    'title' => 'Consommation par produit',
                    'columns' => [
                        ['key' => 'code', 'label' => 'Code', 'type' => 'text'],
                        ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                        ['key' => 'opening', 'label' => 'Stock initial', 'type' => 'quantity'],
                        ['key' => 'entries', 'label' => 'Entrées', 'type' => 'quantity'],
                        ['key' => 'exits', 'label' => 'Sorties', 'type' => 'quantity'],
                        ['key' => 'adjustments', 'label' => 'Ajustements', 'type' => 'quantity'],
                        ['key' => 'closing', 'label' => 'Stock final', 'type' => 'quantity'],
                    ],
                    'rows' => $rows->all(),
                    'totals' => ['code' => 'Total', 'opening' => $rows->sum('opening'), 'entries' => $rows->sum('entries'), 'exits' => $rows->sum('exits'), 'adjustments' => $rows->sum('adjustments'), 'closing' => $rows->sum('closing')],
                    'empty' => 'Aucun mouvement de stock '.$when.'.',
                ],
                [
                    'title' => 'Lots en stock à ce jour',
                    'columns' => [
                        ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                        ['key' => 'batch', 'label' => 'Lot', 'type' => 'text'],
                        ['key' => 'expires_on', 'label' => 'Péremption', 'type' => 'date'],
                        ['key' => 'site', 'label' => 'FOSA', 'type' => 'text'],
                        ['key' => 'quantity', 'label' => 'Quantité', 'type' => 'quantity'],
                    ],
                    'rows' => $lots->all(),
                    'totals' => ['product' => 'Total', 'quantity' => $lots->sum('quantity')],
                    'empty' => 'Aucun lot en stock.',
                ],
            ],
        ];
    }

    /** Les dispensations de la période (code patient seulement, jamais son nom). */
    private function dispensations(Collection $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $when = $this->when($start, $end);
        $list = Dispensation::with(['site:id,name', 'patient:id,code', 'items.product:id,name'])
            ->whereIn('site_id', $ids)->whereBetween('dispensed_at', [$start->utc(), $end->utc()])->orderBy('dispensed_at')->get();
        $rows = $list->map(fn (Dispensation $d) => [
            'date' => $d->dispensed_at?->local()->toDateString(),
            'reference' => $d->reference,
            'site' => $this->siteName($d->site),
            'patient' => $d->patient?->code ?? Display::destination($d->destination_type),
            'products' => $d->items->map(fn ($i) => $i->product?->name)->filter()->unique()->join(', '),
            'quantity' => (float) $d->items->sum('quantity'),
            'status' => Display::dispensationStatus($d->status),
        ])->values();
        $byProduct = DispensationItem::query()->whereIn('dispensation_id', $list->pluck('id'))->with('product:id,code,name')->get()
            ->groupBy('product_id')->map(fn (Collection $items) => [
                'code' => $items->first()->product?->code,
                'product' => $items->first()->product?->name,
                'dispensations' => $items->pluck('dispensation_id')->unique()->count(),
                'quantity' => (float) $items->sum('quantity'),
                'shortage' => (float) $items->sum('quantity_shortage'),
            ])->sortByDesc('quantity')->values();

        return [
            'summary' => [
                ['group' => 'Activité', 'label' => 'Dispensations', 'value' => $list->count()],
                ['group' => 'Activité', 'label' => 'Patients servis', 'value' => $list->pluck('patient_id')->filter()->unique()->count()],
                ['group' => 'Quantités (en unités)', 'label' => 'Unités délivrées', 'value' => (float) $rows->sum('quantity'), 'unit' => 'unités'],
                ['group' => 'Quantités (en unités)', 'label' => 'Unités manquantes', 'value' => (float) $byProduct->sum('shortage'), 'unit' => 'unités'],
            ],
            'sections' => [
                [
                    'title' => 'Consommation par produit',
                    'columns' => [
                        ['key' => 'code', 'label' => 'Code', 'type' => 'text'],
                        ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                        ['key' => 'dispensations', 'label' => 'Dispensations', 'type' => 'number'],
                        ['key' => 'quantity', 'label' => 'Quantité délivrée', 'type' => 'quantity'],
                        ['key' => 'shortage', 'label' => 'Manquant', 'type' => 'quantity'],
                    ],
                    'rows' => $byProduct->all(),
                    'totals' => ['code' => 'Total', 'quantity' => $byProduct->sum('quantity'), 'shortage' => $byProduct->sum('shortage')],
                    'empty' => 'Aucune dispensation '.$when.'.',
                ],
                [
                    'title' => 'Détail des dispensations',
                    'columns' => [
                        ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
                        ['key' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                        ['key' => 'site', 'label' => 'FOSA', 'type' => 'text'],
                        ['key' => 'patient', 'label' => 'Patient (code)', 'type' => 'text'],
                        ['key' => 'products', 'label' => 'Produits', 'type' => 'text'],
                        ['key' => 'quantity', 'label' => 'Quantité', 'type' => 'quantity'],
                        ['key' => 'status', 'label' => 'État', 'type' => 'text'],
                    ],
                    'rows' => $rows->all(),
                    'totals' => null,
                    'empty' => 'Aucune dispensation '.$when.'.',
                ],
            ],
        ];
    }

    /** Les réceptions de la période. */
    private function receipts(Collection $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $when = $this->when($start, $end);
        $list = Receipt::with(['site:id,name', 'supplier:id,name', 'items'])
            ->whereIn('site_id', $ids)->whereBetween('received_on', [$start->toDateString(), $end->toDateString()])->orderBy('received_on')->get();
        $rows = $list->map(fn (Receipt $r) => [
            'date' => $r->received_on instanceof \DateTimeInterface ? $r->received_on->format('Y-m-d') : (string) $r->received_on,
            'reference' => $r->reference,
            'site' => $this->siteName($r->site),
            'supplier' => $r->supplier?->name,
            'lines' => $r->items->count(),
            'received' => (float) $r->items->sum('quantity_received'),
            // Réception refusée : rien n'est entré, tout compte comme refusé et la valeur est zéro.
            'rejected' => (float) $r->items->sum($r->status === 'refused' ? 'quantity_received' : 'quantity_rejected'),
            'value' => $r->status === 'refused' ? 0.0 : round((float) $r->items->sum(fn ($i) => (float) $i->quantity_accepted * (float) $i->unit_cost), 2),
            'status' => self::RECEIPT_STATUSES[$r->status] ?? $r->status,
        ])->values();

        return [
            'summary' => [
                ['group' => 'Réceptions', 'label' => 'Enregistrées', 'value' => $list->count()],
                ['group' => 'Réceptions', 'label' => 'Validées', 'value' => $list->where('status', 'validated')->count()],
                ['group' => 'Réceptions', 'label' => 'Refusées', 'value' => $list->where('status', 'refused')->count()],
                ['group' => 'Quantités (en unités)', 'label' => 'Unités reçues', 'value' => (float) $rows->sum('received'), 'unit' => 'unités'],
                ['group' => 'Valeur (en FCFA)', 'label' => 'Valeur acceptée', 'value' => (float) $rows->sum('value'), 'unit' => 'money'],
            ],
            'sections' => [[
                'title' => 'Détail des réceptions',
                'columns' => [
                    ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
                    ['key' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                    ['key' => 'site', 'label' => 'FOSA', 'type' => 'text'],
                    ['key' => 'supplier', 'label' => 'Fournisseur', 'type' => 'text'],
                    ['key' => 'lines', 'label' => 'Lignes', 'type' => 'number'],
                    ['key' => 'received', 'label' => 'Reçu', 'type' => 'quantity'],
                    ['key' => 'rejected', 'label' => 'Refusé', 'type' => 'quantity'],
                    ['key' => 'value', 'label' => 'Valeur', 'type' => 'money'],
                    ['key' => 'status', 'label' => 'État', 'type' => 'text'],
                ],
                'rows' => $rows->all(),
                'totals' => ['date' => 'Total', 'received' => $rows->sum('received'), 'rejected' => $rows->sum('rejected'), 'value' => $rows->sum('value')],
                'empty' => 'Aucune réception '.$when.'.',
            ]],
        ];
    }

    /** Les inventaires de la période et leurs écarts. */
    private function inventories(Collection $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $when = $this->when($start, $end);
        $list = Inventory::with(['site:id,name', 'lines'])
            ->whereIn('site_id', $ids)->whereBetween('period_date', [$start->toDateString(), $end->toDateString()])->orderBy('period_date')->get();
        $rows = $list->map(fn (Inventory $i) => [
            'date' => $i->period_date instanceof \DateTimeInterface ? $i->period_date->format('Y-m-d') : substr((string) $i->period_date, 0, 10),
            'reference' => $i->reference,
            'site' => $this->siteName($i->site),
            'lots' => $i->lines->count(),
            'gaps' => $i->lines->filter(fn ($l) => $l->physical_quantity !== null && (float) $l->physical_quantity !== (float) $l->theoretical_quantity)->count(),
            'variance' => (float) $i->lines->sum(fn ($l) => $l->physical_quantity === null ? 0 : (float) $l->physical_quantity - (float) $l->theoretical_quantity),
            'variance_value' => (float) $i->variance_value,
            'status' => Display::inventoryStatus($i->status),
        ])->values();

        return [
            'summary' => [
                ['group' => 'Inventaires', 'label' => 'Enregistrés', 'value' => $list->count()],
                ['group' => 'Inventaires', 'label' => 'Validés', 'value' => $list->where('status', 'validated')->count()],
                ['group' => 'Écarts', 'label' => 'Lots avec écart', 'value' => $rows->sum('gaps')],
                ['group' => 'Écarts', 'label' => 'Écart valorisé', 'value' => (float) $rows->sum('variance_value'), 'unit' => 'money'],
            ],
            'sections' => [[
                'title' => 'Détail des inventaires',
                'columns' => [
                    ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
                    ['key' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                    ['key' => 'site', 'label' => 'FOSA', 'type' => 'text'],
                    ['key' => 'lots', 'label' => 'Lots comptés', 'type' => 'number'],
                    ['key' => 'gaps', 'label' => 'Lots avec écart', 'type' => 'number'],
                    ['key' => 'variance', 'label' => 'Écart (unités)', 'type' => 'quantity'],
                    ['key' => 'variance_value', 'label' => 'Écart valorisé', 'type' => 'money'],
                    ['key' => 'status', 'label' => 'État', 'type' => 'text'],
                ],
                'rows' => $rows->all(),
                'totals' => ['date' => 'Total', 'variance' => $rows->sum('variance'), 'variance_value' => $rows->sum('variance_value')],
                'empty' => 'Aucun inventaire '.$when.'.',
            ]],
        ];
    }

    /** Les commandes créées pendant la période. */
    private function orders(Collection $ids, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $when = $this->when($start, $end);
        $list = SupplyOrder::with(['requestingSite:id,name', 'supplyingSite:id,name', 'lines'])
            ->whereIn('requesting_site_id', $ids)->whereBetween('created_at', [$start->utc(), $end->utc()])->orderBy('created_at')->get();
        $rows = $list->map(fn (SupplyOrder $o) => [
            'date' => $o->created_at?->local()->toDateString(),
            'reference' => $o->reference,
            'site' => $this->siteName($o->requestingSite),
            'supplier' => $o->supplyingSite?->name,
            'lines' => $o->lines->count(),
            'requested' => (float) $o->lines->sum('requested_quantity'),
            'approved' => (float) $o->lines->sum('approved_quantity'),
            'prepared' => (float) $o->lines->sum('prepared_quantity'),
            'status' => self::ORDER_STATUSES[$o->status] ?? $o->status,
        ])->values();

        return [
            'summary' => [
                ['group' => 'Commandes', 'label' => 'Enregistrées', 'value' => $list->count()],
                ['group' => 'Commandes', 'label' => 'En cours', 'value' => $list->whereIn('status', ['submitted', 'approved', 'preparing'])->count()],
                ['group' => 'Commandes', 'label' => 'Clôturées', 'value' => $list->where('status', 'completed')->count()],
                ['group' => 'Quantités (en unités)', 'label' => 'Unités demandées', 'value' => (float) $rows->sum('requested'), 'unit' => 'unités'],
            ],
            'sections' => [[
                'title' => 'Détail des commandes',
                'columns' => [
                    ['key' => 'date', 'label' => 'Date', 'type' => 'date'],
                    ['key' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                    ['key' => 'site', 'label' => 'FOSA', 'type' => 'text'],
                    ['key' => 'supplier', 'label' => 'Fournisseur', 'type' => 'text'],
                    ['key' => 'lines', 'label' => 'Lignes', 'type' => 'number'],
                    ['key' => 'requested', 'label' => 'Demandé', 'type' => 'quantity'],
                    ['key' => 'approved', 'label' => 'Approuvé', 'type' => 'quantity'],
                    ['key' => 'prepared', 'label' => 'Préparé', 'type' => 'quantity'],
                    ['key' => 'status', 'label' => 'État', 'type' => 'text'],
                ],
                'rows' => $rows->all(),
                'totals' => ['date' => 'Total', 'requested' => $rows->sum('requested'), 'approved' => $rows->sum('approved'), 'prepared' => $rows->sum('prepared')],
                'empty' => 'Aucune commande '.$when.'.',
            ]],
        ];
    }

    /** Les lots qui périment dans les 90 jours après la période, et les ruptures. */
    private function expiries(Collection $ids, CarbonImmutable $end): array
    {
        $limit = $end->addDays(StockAnalysisService::EXPIRY_DAYS)->toDateString();
        $lots = StockBalance::with(['product:id,name', 'batch:id,batch_number,expires_on,origin_id', 'site:id,name'])
            ->whereIn('site_id', $ids)->where('theoretical_quantity', '>', 0)
            ->whereHas('batch', fn ($q) => $q->whereNotNull('expires_on')->whereDate('expires_on', '<=', $limit))->get()
            ->sortBy(fn ($b) => $b->batch?->expires_on?->toDateString())
            ->map(fn (StockBalance $b) => [
                'product' => $b->product?->name,
                'batch' => $b->batch?->fullName(),
                'site' => $this->siteName($b->site),
                'expires_on' => $b->batch?->expires_on?->toDateString(),
                'days' => $b->batch?->expires_on ? (int) LocalTime::today()->diffInDays($b->batch->expires_on, false) : null,
                'quantity' => (float) $b->theoretical_quantity,
            ])->values();
        // Les ruptures : la même règle que la page « Analyses ». Un produit vide
        // sans consommation moyenne n'est pas une rupture : il a son propre tableau.
        $empty = app(StockAnalysisService::class)->rows($ids)->whereIn('status', ['stockout', 'empty'])
            ->map(fn (array $row) => ['status' => $row['status'], 'code' => $row['code'], 'product' => $row['product'], 'site' => $this->siteNames[$row['site_id']] ?? $row['site'], 'since' => $row['since']]);
        $stockouts = $empty->where('status', 'stockout')->sortBy('product')->values();
        $others = $empty->where('status', 'empty')->sortBy('product')->values();

        return [
            'summary' => [
                ['group' => 'Péremptions', 'label' => 'Lots périmés ou proches', 'value' => $lots->count()],
                ['group' => 'Péremptions', 'label' => 'Unités concernées', 'value' => (float) $lots->sum('quantity'), 'unit' => 'unités'],
                ['group' => 'Ruptures', 'label' => 'Produits en rupture', 'value' => $stockouts->count()],
            ],
            'sections' => [
                [
                    'title' => 'Lots périmés ou qui périment dans les 90 jours',
                    'columns' => [
                        ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                        ['key' => 'batch', 'label' => 'Lot', 'type' => 'text'],
                        ['key' => 'site', 'label' => 'FOSA', 'type' => 'text'],
                        ['key' => 'expires_on', 'label' => 'Péremption', 'type' => 'date'],
                        ['key' => 'days', 'label' => 'Jours restants', 'type' => 'number'],
                        ['key' => 'quantity', 'label' => 'Quantité', 'type' => 'quantity'],
                    ],
                    'rows' => $lots->all(),
                    'totals' => ['product' => 'Total', 'quantity' => $lots->sum('quantity')],
                    'empty' => 'Aucun lot proche de la péremption.',
                ],
                [
                    'title' => 'Produits en rupture',
                    'columns' => [
                        ['key' => 'code', 'label' => 'Code', 'type' => 'text'],
                        ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                        ['key' => 'site', 'label' => 'FOSA', 'type' => 'text'],
                        ['key' => 'since', 'label' => 'Depuis le', 'type' => 'date'],
                    ],
                    'rows' => $stockouts->all(),
                    'totals' => null,
                    'empty' => 'Aucune rupture.',
                ],
                ...($others->isEmpty() ? [] : [[
                    'title' => 'Autres stocks vides (sans consommation moyenne)',
                    'columns' => [
                        ['key' => 'code', 'label' => 'Code', 'type' => 'text'],
                        ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                        ['key' => 'site', 'label' => 'FOSA', 'type' => 'text'],
                    ],
                    'rows' => $others->all(),
                    'totals' => null,
                    'empty' => 'Aucun autre stock vide.',
                ]]),
            ],
        ];
    }
}
