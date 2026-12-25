<?php

namespace App\Services;

use App\Models\HealthFacility;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;

/**
 * Quand arrive la prochaine livraison d'une FOSA ?
 *
 * On ne saute jamais une commande : tant qu'elle n'est pas arrivée, on
 * l'attend, même en retard (décision du porteur, 25/12/2026).
 * Les règles sont écrites dans docs/analyses-v1-proposition.md, chapitre 6.
 */
class SupplyScheduleService
{
    /** Les cases de la FOSA dont on a besoin, avec leur nom à l'écran. */
    private const NEEDED = [
        'order_submission_date' => 'Date de soumission de commande',
        'order_period_months' => 'Périodicité de commande',
        'delivery_lead_time_months' => 'Délai de livraison',
        'safety_stock_months' => 'Stock de sécurité',
    ];

    /**
     * Où en est la commande d'une FOSA.
     *
     * - state : « unknown » (pas de date), « planned » (commande à venir),
     *   « waiting » (en route), « late » (en retard), « received » (arrivée) ;
     * - wait : le nombre de mois avant la livraison (0 si elle est en retard) ;
     * - alert_below : en dessous de ce nombre de mois de stock, on alerte ;
     * - maximum : au-dessus de ce nombre de mois de stock, il y en a trop.
     *
     * Une valeur vide veut dire : il manque une case, on n'invente rien.
     *
     * @return array<string, mixed>
     */
    public function plan(?HealthFacility $facility): array
    {
        $today = LocalTime::today();
        $period = $facility?->order_period_months;
        $lead = $facility?->delivery_lead_time_months;
        $safety = $facility?->safety_stock_months;
        $ordered = $this->day($facility?->order_submission_date);
        $received = $this->day($facility?->order_receipt_date);
        // Une réception d'avant la commande parle d'une ancienne commande.
        $arrived = $ordered && $received && $received->gte($ordered) && $received->lte($today);

        $state = 'unknown';
        $expected = $nextOrder = $wait = null;
        $lateDays = 0;
        if ($arrived) {
            $state = 'received';
            $nextOrder = $period === null ? null : $ordered->addMonthsNoOverflow($period);
            if ($nextOrder && $lead !== null) {
                // La commande suivante aurait déjà dû partir : au mieux, elle part aujourd'hui.
                $departure = $nextOrder->max($today);
                $wait = $today->diffInDays($departure) / 30 + $lead;
                $expected = $departure->addMonthsNoOverflow($lead);
            }
        } elseif ($ordered && $ordered->gt($today)) {
            $state = 'planned';
            $nextOrder = $ordered;
            if ($lead !== null) {
                $wait = $today->diffInDays($ordered) / 30 + $lead;
                $expected = $ordered->addMonthsNoOverflow($lead);
            }
        } elseif ($ordered) {
            $state = 'waiting';
            if ($lead !== null) {
                $expected = $ordered->addMonthsNoOverflow($lead);
                $lateDays = (int) max(0, $expected->diffInDays($today));
                $state = $lateDays > 0 ? 'late' : 'waiting';
                $wait = $lateDays > 0 ? 0.0 : $today->diffInDays($expected) / 30;
            }
        }

        return [
            'state' => $state,
            'ordered_on' => $ordered?->toDateString(),
            'received_on' => $arrived ? $received->toDateString() : null,
            'next_order_on' => $nextOrder?->toDateString(),
            // La commande suivante devait partir avant aujourd'hui.
            'order_overdue_days' => $arrived && $nextOrder ? (int) max(0, $nextOrder->diffInDays($today)) : 0,
            'expected_on' => $expected?->toDateString(),
            'late_days' => $lateDays,
            'wait' => $wait,
            'safety' => $safety,
            // En retard : la date d'arrivée n'est plus connue, on garde l'œil sur le stock de sécurité.
            'alert_below' => $state === 'late' ? $safety : $wait,
            'maximum' => $period === null || $lead === null || $safety === null ? null : $lead + $period + $safety,
            'missing' => array_values(array_filter(self::NEEDED, fn (string $field) => $facility?->{$field} === null, ARRAY_FILTER_USE_KEY)),
        ];
    }

    /** Une date sans heure, pour compter des jours entiers. */
    private function day(mixed $date): ?CarbonImmutable
    {
        return $date ? CarbonImmutable::parse($date->toDateString()) : null;
    }
}
