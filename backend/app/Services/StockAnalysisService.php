<?php

namespace App\Services;

use App\Models\Site;
use App\Models\StockBalance;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Les analyses du stock : combien on donne par mois, pour combien de temps il
 * en reste, et ce qui manque.
 *
 * C'est le seul endroit où ces chiffres se calculent. La page « Analyses », le
 * rapport et l'accueil de la FOSA viennent tous ici : ils disent la même chose.
 * Les règles sont écrites dans docs/analyses-v1-proposition.md.
 */
class StockAnalysisService
{
    /** On regarde les 3 derniers mois finis. */
    public const MONTHS = 3;

    /** Les périodes qu'on peut choisir pour la moyenne, en mois finis (accepté le 25/12/2026). */
    public const PERIODS = [1, 3, 6, 12];

    /** « Bientôt périmé » : dans les 90 jours (accepté par le porteur, 25/12/2026). */
    public const EXPIRY_DAYS = 90;

    /** Les états possibles d'un produit, du plus grave au plus calme. */
    public const STATUSES = [
        'stockout' => 'Rupture',
        'low' => 'Pré-rupture',
        'empty' => 'Stock vide',
        'overstock' => 'Surstock',
        'dormant' => 'Dormant',
        'waiting' => 'Moyenne pas encore connue',
        'unused' => 'Aucune remise',
        'ok' => 'En stock',
    ];

    /** Seulement ce qui est remis aux patients et aux services (décision C-12). */
    private const CONSUMED_BY = ['patient', 'hospital_service'];

    /** En dessous, on dit que c'est zéro (les petits restes de calcul). */
    private const ZERO = 0.0001;

    public function __construct(private readonly SupplyScheduleService $schedule) {}

    /**
     * Une ligne par FOSA et par produit déjà passé par son stock.
     *
     * @param  Collection<int, string>  $siteIds  les sites que la personne a le droit de voir
     * @param  int  $period  sur combien de mois finis on calcule la moyenne
     * @param  string|null  $origin  seulement les boîtes de cette origine (ONG/Bailleur)
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(Collection $siteIds, int $period = self::MONTHS, ?string $origin = null): Collection
    {
        $names = $this->names($siteIds);
        $plans = $this->plans($siteIds);

        // Une FOSA après l'autre : même avec beaucoup de FOSA, la mémoire reste petite.
        return $siteIds->flatMap(fn (string $siteId) => $this->siteRows($siteId, $names[$siteId] ?? null, $plans[$siteId] ?? $this->schedule->plan(null), $period, $origin))
            // Le plus grave en haut, puis ce qui finira le premier.
            ->sortBy(fn (array $row) => [array_search($row['status'], array_keys(self::STATUSES), true), $row['coverage'] ?? INF, mb_strtolower((string) $row['product'])])
            ->values();
    }

    /**
     * La prochaine livraison de chaque site (celle de sa FOSA).
     *
     * @return Collection<string, array<string, mixed>>
     */
    public function plans(Collection $siteIds): Collection
    {
        return Site::with('healthFacility')->whereIn('id', $siteIds)->get()
            ->mapWithKeys(fn (Site $site) => [$site->id => $this->schedule->plan($site->healthFacility)]);
    }

    /** Les lignes d'un seul site. */
    private function siteRows(string $siteId, ?string $name, array $plan, int $period, ?string $origin): Collection
    {
        $movements = $this->movements($siteId);
        if ($movements->isEmpty()) {
            return collect();
        }
        // On ne compte pas les mois d'avant le premier jour du site. C'est le
        // premier jour de la FOSA, même avec une origine : ainsi, les moyennes
        // des origines s'additionnent et donnent la moyenne du produit.
        $firstDay = $this->localDay($movements->min('moved_at'));
        if ($origin !== null) {
            $movements = $movements->where('origin_id', $origin === StockOriginService::NONE ? null : $origin)->values();
        }
        $stock = $this->usableStock($siteId, $origin);
        $consumption = $this->consumption($siteId, max($period, self::MONTHS), $origin);
        $lastGiven = $this->lastGiven($siteId, $origin);
        $months = $this->closedMonths($firstDay, $period);
        $lastMonths = $this->closedMonths($firstDay);

        return $movements->groupBy('product_id')
            ->map(function (Collection $items, string $productId) use ($siteId, $name, $plan, $stock, $consumption, $lastGiven, $months, $lastMonths): array {
                $first = $items->first();
                $quantity = (float) ($stock[$productId] ?? 0);
                // Pas un seul mois fini : on ne sait pas encore, on n'invente rien.
                $average = $this->average($consumption, $productId, $months);
                // La moyenne des 3 derniers mois dit si le produit sert encore.
                // Elle ne change pas avec la période choisie.
                $recent = $this->average($consumption, $productId, $lastMonths);
                $periods = $this->emptyPeriods($items);
                $last = end($periods);
                $given = isset($lastGiven[$productId]) ? $this->localDay($lastGiven[$productId]) : null;
                $status = $quantity <= self::ZERO
                    ? $this->emptyStatus($recent, $given, $last ?: null)
                    // En stock depuis la dernière fois où il en est revenu, sinon depuis le début.
                    : $this->stockStatus($average, $recent, $quantity, $plan, $given, $last ? $last[1] : $this->localDay($first->moved_at));
                $since = $status === 'stockout' && $last && $last[1] === null ? $last[0] : null;

                return [
                    'site_id' => $siteId,
                    'site' => $name,
                    'product_id' => $productId,
                    'code' => $first->code,
                    'product' => $first->name,
                    'months' => count($months),
                    'average' => $average === null ? null : round($average, 4),
                    'stock' => round($quantity, 4),
                    'coverage' => $average > self::ZERO ? round($quantity / $average, 1) : null,
                    'stockout_days' => $months === [] ? null : $this->emptyDays($periods, $months[0], $this->currentMonth()),
                    'status' => $status,
                    // Un produit qui ne sert plus : on n'en commande pas.
                    'exceptional_order' => in_array($status, ['dormant', 'empty'], true) ? null : $this->exceptionalOrder($average, $quantity, $plan),
                    'since' => $since?->toDateString(),
                    'since_days' => $since ? (int) $since->diffInDays(LocalTime::today()) : null,
                ];
            })->values();
    }

    /**
     * Les lots encore bons qui périment bientôt, ou qu'on n'aura pas le temps
     * d'utiliser. Le plus proche de sa date en premier.
     *
     * « at_risk » : la quantité qui restera sans doute à la date de péremption
     * (vide si on ne connaît pas encore la consommation).
     *
     * @param  Collection|null  $rows  les lignes de « rows », si on les a déjà calculées
     * @return Collection<int, array<string, mixed>>
     */
    public function expiringLots(Collection $siteIds, int $period = self::MONTHS, ?Collection $rows = null): Collection
    {
        $products = ($rows ?? $this->rows($siteIds, $period))->keyBy(fn (array $row) => $row['site_id'].'|'.$row['product_id']);
        $names = $this->names($siteIds);
        $today = LocalTime::today();

        return StockBalance::with(['product:id,code,name', 'batch:id,batch_number,expires_on,status,origin_id'])
            ->whereIn('site_id', $siteIds)->where('theoretical_quantity', '>', 0)
            ->whereHas('batch', fn ($q) => $q->whereDate('expires_on', '>=', $today))
            ->get()->groupBy(fn (StockBalance $b) => $b->site_id.'|'.$b->product_id)
            ->flatMap(function (Collection $lots, string $key) use ($products, $names, $today): array {
                $average = $this->averageForExpiry($products[$key] ?? null);
                // Ce que les lots d'avant ont déjà pris sur la consommation.
                $alreadyUsed = 0.0;
                $rows = [];
                foreach ($lots->sortBy(fn (StockBalance $b) => [$b->batch->expires_on->toDateString(), $b->batch->batch_number]) as $lot) {
                    $days = (int) $today->diffInDays(CarbonImmutable::parse($lot->batch->expires_on->toDateString()));
                    $usable = $lot->batch->status === 'available';
                    $atRisk = null;
                    if ($usable && $average !== null) {
                        $quantity = max(0, (float) $lot->available_quantity);
                        $used = min($quantity, max(0, $average * $days / 30 - $alreadyUsed));
                        $alreadyUsed += $used;
                        // On arrondit au-dessus : une boîte entamée est une boîte perdue.
                        $atRisk = (int) ceil($quantity - $used - self::ZERO);
                    }
                    $rows[] = [
                        'site_id' => $lot->site_id,
                        'site' => $names[$lot->site_id] ?? null,
                        'product_id' => $lot->product_id,
                        'code' => $lot->product?->code,
                        'product' => $lot->product?->name,
                        'batch' => $lot->batch->batch_number,
                        'origin_id' => $lot->batch->origin_id ?? StockOriginService::NONE,
                        'origin' => $lot->batch->stockOrigin?->label,
                        'expires_on' => $lot->batch->expires_on->toDateString(),
                        'days' => $days,
                        'quantity' => (float) $lot->theoretical_quantity,
                        'usable' => $usable,
                        'soon' => $days <= self::EXPIRY_DAYS,
                        'at_risk' => $atRisk,
                    ];
                }

                return $rows;
            })
            ->filter(fn (array $row) => $row['soon'] || $row['at_risk'] > 0)
            ->sortBy(fn (array $row) => [$row['expires_on'], -(int) $row['at_risk'], mb_strtolower((string) $row['product']), $row['batch']])
            ->values();
    }

    /**
     * La consommation à prendre pour la péremption. Rien si elle n'est pas
     * connue, ou si le produit commence tout juste : on ne crie pas trop vite.
     * Un produit dormant ne sert pas : zéro, donc tout est à risque.
     */
    private function averageForExpiry(?array $product): ?float
    {
        if ($product === null || $product['average'] === null) {
            return null;
        }

        if ($product['status'] === 'dormant') {
            return 0.0;
        }

        return $product['average'] > self::ZERO ? $product['average'] : null;
    }

    /**
     * Les chiffres des accueils Projet et Coordination : une ligne par site.
     * Ce sont les mêmes comptes que sur la page « Analyses ».
     *
     * @param  Collection|null  $rows  les lignes de « rows », si on les a déjà
     * @param  Collection|null  $lots  les lots de « expiringLots », si on les a déjà
     * @return Collection<string, array<string, mixed>>
     */
    public function summary(Collection $siteIds, ?Collection $rows = null, ?Collection $lots = null): Collection
    {
        $rows ??= $this->rows($siteIds);
        $products = $rows->groupBy('site_id');
        $lots = ($lots ?? $this->expiringLots($siteIds, rows: $rows))->groupBy('site_id');
        $plans = $this->plans($siteIds);

        return $this->names($siteIds)->map(function (string $name, string $siteId) use ($products, $lots, $plans): array {
            $mine = $products[$siteId] ?? collect();
            $batches = $lots[$siteId] ?? collect();

            return [
                'site_id' => $siteId,
                'site' => $name,
                'products' => $mine->count(),
                // Les produits dont on ne connaît pas encore la moyenne.
                'waiting' => $mine->whereNull('average')->count(),
                'stockouts' => $mine->where('status', 'stockout')->count(),
                'low' => $mine->where('status', 'low')->count(),
                'soon' => $batches->where('soon', true)->count(),
                'risk' => $batches->where('at_risk', '>', 0)->count(),
                // Du stock, mais pas de date de livraison : pas de pré-rupture possible.
                'unplanned' => $mine->isNotEmpty() && ($plans[$siteId]['alert_below'] ?? null) === null ? 1 : 0,
            ];
        });
    }

    /**
     * Additionne les lignes de « summary ».
     *
     * @return array<string, int>
     */
    public function totals(Collection $summary): array
    {
        return collect(['products', 'waiting', 'stockouts', 'low', 'soon', 'risk', 'unplanned'])
            ->mapWithKeys(fn (string $key) => [$key => (int) $summary->sum($key)])->all();
    }

    /** Les produits en rupture : encore utilisés, mais plus rien à donner. */
    public function stockouts(Collection $siteIds): Collection
    {
        return $this->rows($siteIds)->where('status', 'stockout')->values();
    }

    /**
     * Les derniers mois finis, du plus ancien au plus récent.
     *
     * @return array<int, CarbonImmutable> le premier jour de chaque mois
     */
    public function closedMonths(?CarbonImmutable $firstDay = null, int $period = self::MONTHS): array
    {
        $months = [];
        for ($back = $period; $back >= 1; $back--) {
            $month = $this->currentMonth()->subMonthsNoOverflow($back);
            // Un mois commencé en route n'est pas un mois entier : il ferait baisser la moyenne.
            if ($firstDay === null || $firstDay->lte($month)) {
                $months[] = $month;
            }
        }

        return $months;
    }

    /** La quantité remise par mois. Pas un seul mois fini : on ne sait pas encore. */
    private function average(Collection $consumption, string $productId, array $months): ?float
    {
        return $months === [] ? null
            : max(0, collect($months)->sum(fn (CarbonImmutable $month) => (float) ($consumption[$productId.'|'.$month->format('Y-m')] ?? 0)) / count($months));
    }

    /**
     * Il n'y a plus rien : rupture ou simple stock vide ?
     *
     * Rupture si le produit servait encore quand il s'est vidé. Il le reste,
     * même longtemps après (décision du porteur, 25/12/2026).
     */
    private function emptyStatus(?float $recent, ?CarbonImmutable $given, ?array $lastPeriod): string
    {
        if ($recent > self::ZERO) {
            return 'stockout';
        }
        $emptySince = $lastPeriod && $lastPeriod[1] === null ? $lastPeriod[0] : null;
        $usedBefore = $recent !== null && $given && $emptySince
            && $given->gte($emptySince->startOfMonth()->subMonthsNoOverflow(self::MONTHS));

        return $usedBefore ? 'stockout' : 'empty';
    }

    /**
     * Il en reste : assez, trop peu, trop, ou oublié sur l'étagère ?
     *
     * « $average » : la moyenne de la période choisie. « $recent » : celle des
     * 3 derniers mois, pour savoir si le produit dort.
     */
    private function stockStatus(?float $average, ?float $recent, float $quantity, array $plan, ?CarbonImmutable $given, CarbonImmutable $inStockSince): string
    {
        if ($average === null) {
            return 'waiting';
        }
        $limit = LocalTime::today()->subMonthsNoOverflow(self::MONTHS);
        // Donné ces derniers jours : il sert, même si sa moyenne est encore à zéro.
        $used = $recent > self::ZERO || $given?->gte($limit);
        if (! $used && $inStockSince->lte($limit)) {
            return 'dormant';
        }
        if ($average > self::ZERO) {
            $coverage = $quantity / $average;

            return match (true) {
                $plan['alert_below'] !== null && $coverage < $plan['alert_below'] - self::ZERO => 'low',
                $plan['maximum'] !== null && $coverage > $plan['maximum'] + self::ZERO => 'overstock',
                default => 'ok',
            };
        }

        return $used ? 'ok' : 'unused';
    }

    /**
     * Combien demander en plus pour tenir jusqu'à la livraison, avec le stock
     * de sécurité. Rien si le stock suffit ou s'il manque une information.
     * Livraison en retard : on revient seulement au stock de sécurité.
     */
    private function exceptionalOrder(?float $average, float $quantity, array $plan): ?int
    {
        if (! ($average > self::ZERO) || $plan['wait'] === null || $plan['safety'] === null) {
            return null;
        }
        $missing = $average * ($plan['wait'] + $plan['safety']) - max(0, $quantity);

        // On arrondit au-dessus : on ne commande pas une moitié de boîte.
        return $missing > self::ZERO ? (int) ceil($missing - self::ZERO) : null;
    }

    /**
     * Toutes les entrées et sorties, dans l'ordre. Une remise compte à sa vraie
     * date, même si le téléphone l'a envoyée plus tard.
     */
    private function movements(string $siteId): Collection
    {
        return DB::table('stock_movements as m')
            ->join('products as p', 'p.id', '=', 'm.product_id')
            ->leftJoin('batches as b', 'b.id', '=', 'm.batch_id')
            ->leftJoin('dispensations as d', fn ($join) => $join->on('d.id', '=', 'm.reference_id')->where('m.reference_type', 'dispensation'))
            ->where('m.site_id', $siteId)
            ->selectRaw('m.product_id, m.batch_id, m.quantity, coalesce(d.dispensed_at, m.created_at) as moved_at, b.expires_on, b.origin_id, p.code, p.name')
            ->orderBy('moved_at')->orderBy('m.created_at')->orderBy('m.id')->get();
    }

    /** Ce qu'on peut vraiment donner : ni périmé, ni bloqué (mêmes lots que la dispensation). */
    private function usableStock(string $siteId, ?string $origin): Collection
    {
        return StockBalance::query()->where('site_id', $siteId)
            ->whereHas('batch', fn ($q) => $this->from($q, 'origin_id', $origin)->where('status', 'available')
                ->where(fn ($d) => $d->whereNull('expires_on')->orWhereDate('expires_on', '>=', LocalTime::today())))
            ->get(['product_id', 'theoretical_quantity', 'reserved_quantity'])
            ->groupBy('product_id')
            ->map(fn (Collection $items) => $items->sum(fn (StockBalance $b) => (float) $b->available_quantity));
    }

    /** Les lignes remises aux patients et aux services. */
    private function given(string $siteId, ?string $origin): \Illuminate\Database\Query\Builder
    {
        return $this->from(DB::table('dispensation_items as i')->join('dispensations as d', 'd.id', '=', 'i.dispensation_id')
            ->join('batches as b', 'b.id', '=', 'i.batch_id'), 'b.origin_id', $origin)
            ->where('d.site_id', $siteId)->whereIn('d.destination_type', self::CONSUMED_BY);
    }

    /** Garde seulement les boîtes d'une origine. Sans origine demandée : toutes. */
    private function from($query, string $column, ?string $origin)
    {
        return match ($origin) {
            null => $query,
            StockOriginService::NONE => $query->whereNull($column),
            default => $query->where($column, $origin),
        };
    }

    /** Les quantités remises, par produit et par mois. Ce qui est rendu est enlevé. */
    private function consumption(string $siteId, int $period, ?string $origin): Collection
    {
        $from = LocalTime::startOfDay($this->currentMonth()->subMonthsNoOverflow($period)->toDateString());
        $to = LocalTime::startOfDay($this->currentMonth()->toDateString());

        return $this->given($siteId, $origin)
            ->where('d.dispensed_at', '>=', $from)->where('d.dispensed_at', '<', $to)
            ->get(['i.product_id', 'd.dispensed_at', 'i.quantity', 'i.quantity_returned'])
            ->groupBy(fn ($i) => $i->product_id.'|'.$this->localDay($i->dispensed_at)->format('Y-m'))
            ->map(fn (Collection $items) => $items->sum(fn ($i) => (float) $i->quantity - (float) $i->quantity_returned));
    }

    /** La dernière vraie remise de chaque produit à un patient ou à un service. */
    private function lastGiven(string $siteId, ?string $origin): Collection
    {
        return $this->given($siteId, $origin)
            // Tout a été rendu : ce n'est pas une remise.
            ->whereColumn('i.quantity', '>', 'i.quantity_returned')
            ->groupBy('i.product_id')->selectRaw('i.product_id, max(d.dispensed_at) as last_at')
            ->pluck('last_at', 'product_id');
    }

    /**
     * Les moments où il n'y avait plus rien à donner : du jour où c'est vide
     * au jour où il en revient (rien si c'est encore vide).
     *
     * @return array<int, array{0: CarbonImmutable, 1: ?CarbonImmutable}>
     */
    private function emptyPeriods(Collection $movements): array
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        $events = $movements->map(fn ($m) => [$m->moved_at, $m->batch_id, (float) $m->quantity])->all();
        // Le lendemain de sa date, un lot périmé ne peut plus être donné.
        foreach ($movements->whereNotNull('expires_on')->unique('batch_id') as $m) {
            $end = LocalTime::startOfDay(CarbonImmutable::parse(substr($m->expires_on, 0, 10))->addDay()->toDateString())->format('Y-m-d H:i:s');
            if ($end <= $now) {
                $events[] = [$end, $m->batch_id, null];
            }
        }
        usort($events, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $lots = $expired = $periods = [];
        $emptySince = null;
        foreach ($events as $index => [$time, $lot, $change]) {
            if ($change === null) {
                $expired[$lot] = true;
            } else {
                $lots[$lot] = ($lots[$lot] ?? 0) + $change;
            }
            // Plusieurs lignes à la même seconde : on attend la dernière.
            if (($events[$index + 1][0] ?? null) === $time) {
                continue;
            }
            // Un total sous zéro veut dire qu'une entrée a été écrite en retard :
            // les boîtes étaient là, ce n'est pas une rupture.
            $empty = abs(array_sum(array_diff_key($lots, $expired))) < self::ZERO;
            if ($empty && $emptySince === null) {
                $emptySince = $this->localDay($time);
            } elseif (! $empty && $emptySince !== null) {
                $periods[] = [$emptySince, $this->localDay($time)];
                $emptySince = null;
            }
        }
        if ($emptySince !== null) {
            $periods[] = [$emptySince, null];
        }

        return $periods;
    }

    /** Le nombre de jours vides entre deux dates. Vide le 10, livré le 18 : 8 jours. */
    private function emptyDays(array $periods, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) collect($periods)->sum(function (array $period) use ($from, $to): float {
            $start = $period[0]->max($from);
            $end = ($period[1] ?? $to)->min($to);

            return $end->gt($start) ? $start->diffInDays($end) : 0;
        });
    }

    /** Le nom de la FOSA ; le site aussi si la FOSA en a plusieurs. */
    private function names(Collection $siteIds): Collection
    {
        $sites = Site::with('healthFacility:id,name')->whereIn('id', $siteIds)->get(['id', 'name', 'health_facility_id']);
        $perFacility = $sites->countBy('health_facility_id');

        return $sites->mapWithKeys(fn (Site $site) => [$site->id => $perFacility[$site->health_facility_id] > 1 ? $site->placeLabel() : ($site->healthFacility?->name ?? $site->name)]);
    }

    /** Le premier jour du mois en cours, dans le pays. */
    private function currentMonth(): CarbonImmutable
    {
        return LocalTime::today()->startOfMonth();
    }

    /** Le jour du pays pour une heure gardée en temps universel. */
    private function localDay(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::parse($time, 'UTC')->setTimezone(LocalTime::zone())->toDateString());
    }
}
