<?php

namespace App\Http\Controllers;

use App\Services\SuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Répond aux barres de recherche du site et du téléphone. */
class SuggestionController extends Controller
{
    /** Rend huit propositions au plus, et seulement ce que la personne peut voir. */
    public function __invoke(Request $request, SuggestionService $suggestions, string $source): JsonResponse
    {
        abort_unless(array_key_exists($source, SuggestionService::SOURCES), 404);
        abort_unless($suggestions->allows($request->user(), $source), 403);
        $data = $request->validate(['q' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => $suggestions->search($request->user(), $source, $data['q'])]);
    }
}
