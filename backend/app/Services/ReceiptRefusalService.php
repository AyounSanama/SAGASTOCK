<?php

namespace App\Services;

use App\Models\Receipt;
use Illuminate\Http\Request;

/** Refuser une réception : la même règle pour le site et pour le téléphone. */
class ReceiptRefusalService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly OperationalNotifier $notifier,
    ) {}

    /** Dit non au brouillon, avec un motif. Le stock ne bouge pas. */
    public function refuse(Request $request, Receipt $receipt, string $reason): void
    {
        $receipt->leaveDraft([
            'status' => 'refused',
            'refused_by' => $request->user()->id,
            'refused_at' => now(),
            'refusal_reason' => $reason,
        ]);
        $this->audit->record($request, 'receipt.refused', $receipt);
        $this->notifier->receiptRefused($receipt);
    }
}
