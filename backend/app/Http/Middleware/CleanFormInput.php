<?php

namespace App\Http\Middleware;

use App\Support\TextCleaner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Met au propre TOUTES les saisies, site et téléphone, avant les vérifications (lot F3).
 * Un mot de passe, un code secret ou un jeton n'est jamais touché.
 */
class CleanFormInput
{
    /** Les cases qui tiennent sur une ligne. Dans les autres, les retours à la ligne restent. */
    private const ONE_LINE = [
        'name', 'first_name', 'last_name', 'legal_name', 'generic_name', 'code', 'reference', 'order_reference',
        'external_identifier', 'email', 'phone', 'prescriber_name', 'service_origin', 'destination_name',
        'dosage', 'frequency', 'duration', 'batch_number', 'new_batch_number', 'region', 'district', 'locality',
        'location', 'strength', 'label', 'title', 'search', 'organization_q',
    ];

    /** Les cases de recherche : un seul texte, jamais une liste. */
    private const SEARCH = ['search', 'organization_q', 'event'];

    /** Nettoie la demande, puis la laisse passer. */
    public function handle(Request $request, Closure $next): Response
    {
        foreach ([$request->query, $request->isJson() ? $request->json() : $request->request] as $bag) {
            $values = $this->clean($bag->all());
            if ($bag === $request->query) {
                // « ?search[]=a » n'a pas de sens : on l'ignore, au lieu de planter.
                $values = array_filter($values, fn (mixed $value, int|string $key) => ! (is_array($value) && in_array($key, self::SEARCH, true)), ARRAY_FILTER_USE_BOTH);
            }
            $bag->replace($values);
        }

        return $next($request);
    }

    /** Nettoie chaque texte, même dans une liste de lignes. */
    private function clean(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->clean($value);
            } elseif (is_string($value) && ! preg_match('/password|token|secret|hash|signature|cursor/i', (string) $key)) {
                $text = in_array($key, self::ONE_LINE, true) ? TextCleaner::line($value) : TextCleaner::paragraph($value);
                $values[$key] = $text === '' ? null : $text;
            }
        }

        return $values;
    }
}
