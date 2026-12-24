<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiIdempotencyKey;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Les envois du téléphone que le serveur a refusés. */
class RefusedOperationController extends Controller
{
    /**
     * La personne a touché « Abandonner » : la trace du refus s'en va.
     * Chacun n'efface que les siennes, et jamais une réussite.
     */
    public function destroy(Request $request, string $key): Response
    {
        ApiIdempotencyKey::where('user_id', $request->user()->id)->where('key', $key)->where('response_status', '>=', 400)->delete();

        return response()->noContent();
    }
}
