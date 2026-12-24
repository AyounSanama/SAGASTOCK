<?php

namespace App\Services\Reports;

use App\Models\Inventory;
use App\Models\InventoryLine;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Support\Display;

/**
 * Le rapport d'UNE réception ou d'UN inventaire. Il a la même forme que les
 * rapports par période (voir PeriodicReportService) : il est donc dessiné et
 * téléchargé par le même modèle, avec le logo, l'auteur et la date.
 */
class SingleReportService
{
    /** Le rapport d'une réception. */
    public function receipt(User $user, Organization $organization, Receipt $receipt): array
    {
        $receipt->loadMissing(['site.healthFacility', 'supplier', 'items.product', 'items.batch']);
        $rows = $receipt->items->map(function (ReceiptItem $item) {
            $ordered = (float) $item->quantity_ordered;
            $received = (float) $item->quantity_received;

            return [
                // Le code suit le nom : une colonne de moins, tout tient sur la feuille.
                'product' => trim($item->product?->name.' ('.$item->product?->code.')'),
                'batch' => $item->batch?->batch_number,
                'expires_on' => $item->batch?->expires_on?->toDateString(),
                'ordered' => $ordered,
                'received' => $received,
                'accepted' => (float) $item->quantity_accepted,
                'rejected' => (float) $item->quantity_rejected,
                'gap' => $received - $ordered,
                'rate' => $ordered > 0 ? $received / $ordered * 100 : null,
                'reason' => $item->discrepancy_reason,
            ];
        });
        $ordered = $rows->sum('ordered');
        $reasons = $rows->filter(fn (array $row) => filled($row['reason']))->values();

        return [
            ...$this->head($user, $organization, $receipt, 'Rapport de réception'),
            // Les lignes de la petite fiche, en plus de celles de tous les rapports.
            'facts' => array_filter([
                'Site' => $receipt->site?->name,
                'Fournisseur' => $receipt->supplier?->name ?? 'Non renseigné',
                'Commande' => $receipt->order_reference,
                'Reçue le' => $receipt->received_on?->format('d/m/Y'),
                'État' => $receipt->status === 'validated' ? 'Validée' : 'Brouillon',
                'Validée par' => $this->signature($receipt->validated_by, $receipt->validated_at),
            ], filled(...)),
            'summary' => [
                ['group' => 'Quantités (en unités)', 'label' => 'Commandées', 'value' => $ordered],
                ['group' => 'Quantités (en unités)', 'label' => 'Reçues', 'value' => $rows->sum('received')],
                ['group' => 'Quantités (en unités)', 'label' => 'Acceptées', 'value' => $rows->sum('accepted')],
                ['group' => 'Quantités (en unités)', 'label' => 'Refusées', 'value' => $rows->sum('rejected')],
                ['group' => 'Taux (en %)', 'label' => 'Reçu sur commandé', 'value' => $ordered > 0 ? round($rows->sum('received') / $ordered * 100, 2) : null],
            ],
            'sections' => [[
                'title' => 'Produits reçus',
                'columns' => [
                    ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                    ['key' => 'batch', 'label' => 'Lot', 'type' => 'text'],
                    ['key' => 'expires_on', 'label' => 'Péremption', 'type' => 'date'],
                    ['key' => 'ordered', 'label' => 'Commandé', 'type' => 'quantity'],
                    ['key' => 'received', 'label' => 'Reçu', 'type' => 'quantity'],
                    ['key' => 'accepted', 'label' => 'Accepté', 'type' => 'quantity'],
                    ['key' => 'rejected', 'label' => 'Refusé', 'type' => 'quantity'],
                    ['key' => 'gap', 'label' => 'Écart', 'type' => 'quantity'],
                    ['key' => 'rate', 'label' => 'Taux', 'type' => 'percent'],
                ],
                'rows' => $rows->all(),
                'totals' => null,
                'empty' => 'Aucun produit dans cette réception.',
            ],
                // Les phrases ont leur propre tableau : le premier tient ainsi en largeur.
                ...($reasons->isEmpty() ? [] : [[
                    'title' => 'Justification des écarts',
                    'columns' => [
                        ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                        ['key' => 'batch', 'label' => 'Lot', 'type' => 'text'],
                        ['key' => 'reason', 'label' => 'Justification', 'type' => 'text'],
                    ],
                    'rows' => $reasons->all(),
                    'totals' => null,
                    'empty' => '',
                ]]),
            ],
            'notes' => $receipt->notes,
        ];
    }

    /** Le rapport d'un inventaire (sert au fichier « Exporter CSV »). */
    public function inventory(User $user, Organization $organization, Inventory $inventory): array
    {
        $inventory->loadMissing(['site.healthFacility', 'lines.product', 'lines.batch']);
        // Une case jamais comptée reste vide : elle ne devient pas « 0 ».
        $number = fn ($value) => $value === null ? null : (float) $value;

        return [
            ...$this->head($user, $organization, $inventory, 'Rapport d’inventaire'),
            'facts' => array_filter([
                'Site' => $inventory->site?->name,
                'Date de l’inventaire' => $inventory->period_date?->format('d/m/Y'),
                'Type' => $inventory->inventory_type === 'monthly' ? 'Mensuel' : 'Exceptionnel',
                'État' => Display::inventoryStatus($inventory->status),
                'Validé par' => $inventory->status === 'validated' ? $this->signature($inventory->validated_by, $inventory->validated_at) : null,
                'Motif du refus' => $inventory->status === 'rejected' ? $inventory->rejection_reason : null,
            ], filled(...)),
            'summary' => [],
            'sections' => [[
                'title' => 'Lots comptés',
                'columns' => [
                    ['key' => 'code', 'label' => 'Code', 'type' => 'text'],
                    ['key' => 'product', 'label' => 'Produit', 'type' => 'text'],
                    ['key' => 'batch', 'label' => 'Lot', 'type' => 'text'],
                    ['key' => 'theoretical', 'label' => 'Théorique', 'type' => 'quantity'],
                    ['key' => 'physical', 'label' => 'Physique', 'type' => 'quantity'],
                    ['key' => 'variance', 'label' => 'Écart', 'type' => 'quantity'],
                    ['key' => 'unit_cost', 'label' => 'Coût unitaire (FCFA)', 'type' => 'money'],
                    ['key' => 'variance_value', 'label' => 'Valeur écart (FCFA)', 'type' => 'money'],
                    ['key' => 'reason', 'label' => 'Justification', 'type' => 'text'],
                ],
                'rows' => $inventory->lines->map(fn (InventoryLine $line) => [
                    'code' => $line->product?->code,
                    'product' => $line->product?->name,
                    'batch' => $line->batch?->batch_number,
                    'theoretical' => $number($line->theoretical_quantity),
                    'physical' => $number($line->physical_quantity),
                    'variance' => $number($line->variance_quantity),
                    'unit_cost' => $number($line->unit_cost),
                    'variance_value' => $number($line->variance_value),
                    'reason' => $line->justification,
                ])->all(),
                'totals' => null,
                'empty' => 'Aucun lot dans cet inventaire.',
            ]],
        ];
    }

    /** Le haut du rapport : titre, référence, organisation, FOSA, auteur, date. */
    private function head(User $user, Organization $organization, Receipt|Inventory $document, string $title): array
    {
        return [
            'title' => $title,
            // Sous le titre, ces rapports montrent leur référence, pas une période.
            'period' => ['label' => $document->reference],
            'generated_at' => now()->toIso8601String(),
            'generated_by' => $user->name,
            'scope' => [
                'organization' => $organization->name,
                'label' => $document->site?->healthFacility?->name ?? $document->site?->name,
            ],
        ];
    }

    /** « Awa Ndiaye, le 24/12/2026 » : qui a validé, et quand. */
    private function signature(?string $userId, $date): ?string
    {
        $name = $userId ? User::whereKey($userId)->value('name') : null;

        return $name ? $name.($date ? ', le '.$date->copy()->local()->format('d/m/Y') : '') : null;
    }
}
