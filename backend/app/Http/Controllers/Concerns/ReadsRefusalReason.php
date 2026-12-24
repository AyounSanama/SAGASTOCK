<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use App\Support\FormFields;

/** Lit le motif écrit par l’utilisateur. */
trait ReadsRefusalReason
{
    /** Lit le motif. Il est obligatoire. */
    private function reason(Request $request): string
    {
        return $request->validate(['reason' => FormFields::reason(max: 1000)], [
            'reason.required' => 'Le motif est obligatoire.',
            'reason.min' => 'Le motif doit contenir au moins 5 caractères.',
        ])['reason'];
    }
}
