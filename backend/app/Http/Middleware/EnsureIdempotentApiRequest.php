<?php

namespace App\Http\Middleware;

use App\Models\ApiIdempotencyKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Évite les doublons : la même demande envoyée deux fois ne compte qu'une fois. */
class EnsureIdempotentApiRequest
{
    /** Si la demande a déjà été faite, rend la même réponse sans recommencer. */
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $key = $request->header('Idempotency-Key');
        $user = $request->user();
        if (! $key || ! $user) {
            return $next($request);
        }

        abort_unless(
            preg_match('/^[0-9a-fA-F-]{36}$/', $key) === 1,
            422,
            'La clé d’idempotence doit être un UUID valide.'
        );

        $requestHash = hash('sha256', $request->getContent());
        $authorizationHash = $this->authorizationHash($user);

        $stored = ApiIdempotencyKey::query()
            ->where('user_id', $user->id)
            ->where('key', $key)
            ->first();

        // Un refus n'a rien enregistré : on l'oublie, la personne peut corriger et renvoyer (vu le 23/12/2026).
        if ($stored && $stored->response_status >= 400) {
            $stored->delete();
            $stored = null;
        }

        if ($stored) {
            abort_unless(
                $stored->method === $request->method() &&
                $stored->path === '/'.$request->path() &&
                hash_equals((string) $stored->request_hash, $requestHash) &&
                hash_equals((string) $stored->authorization_hash, $authorizationHash),
                409,
                'Cette clé d’idempotence ne correspond plus à la requête ou au périmètre autorisé.'
            );

            return response(
                $stored->response_body,
                $stored->response_status,
                ['Content-Type' => $stored->content_type ?: 'application/json']
            )->header('Idempotency-Replayed', 'true');
        }

        $response = $next($request);
        // Une réussite ne doit pas être faite deux fois : on garde sa réponse.
        if ($response->getStatusCode() < 400) {
            app(\App\Services\DelegatedRightsService::class)->noteLateWork($request);
            // On jette les copies périmées (plus de 30 jours) : on ne garde rien pour rien.
            ApiIdempotencyKey::query()->where('expires_at', '<', now())->delete();
            // Deux envois au même instant : le second ne casse rien, la première réponse reste.
            ApiIdempotencyKey::query()->createOrFirst([
                'user_id' => $user->id,
                'key' => $key,
            ], [
                'method' => $request->method(),
                'path' => '/'.$request->path(),
                'request_hash' => $requestHash,
                'authorization_hash' => $authorizationHash,
                'response_status' => $response->getStatusCode(),
                'response_body' => $response->getContent(),
                'content_type' => $response->headers->get('Content-Type'),
                'expires_at' => now()->addDays(30),
            ]);
        } elseif ($this->isBlockedOnPhone($request, $response)) {
            $this->rememberRefusal($request, $response, $user->id, $key, $requestHash, $authorizationHash);
        }

        return $response;
    }

    /**
     * Vrai si cet envoi va rester « À corriger » sur le téléphone (lot V4).
     * Seulement un travail qui attendait (le téléphone dit son âge) : une faute
     * corrigée tout de suite, avec Internet, n'est pas un échec de synchronisation.
     */
    private function isBlockedOnPhone(Request $request, Response $response): bool
    {
        $status = $response->getStatusCode();
        // Ici, le téléphone réessaie tout seul, ou redemande la connexion : rien à corriger.
        if (! $request->hasHeader('X-Offline-Age') || $status < 400 || $status >= 500 || in_array($status, [401, 408, 429], true)) {
            return false;
        }

        return ! in_array($this->answer($response)['code'] ?? null, ['password_change_required', 'two_factor_setup_required'], true);
    }

    /**
     * Garde la trace du refus, pour l'alerte « Échec de synchro » et la page Synchronisation.
     * Elle ne bloque rien : au prochain envoi, elle est effacée (voir plus haut).
     */
    private function rememberRefusal(Request $request, Response $response, string $userId, string $key, string $requestHash, string $authorizationHash): void
    {
        ApiIdempotencyKey::query()->createOrFirst(['user_id' => $userId, 'key' => $key], [
            'method' => $request->method(),
            'path' => '/'.$request->path(),
            'request_hash' => $requestHash,
            'authorization_hash' => $authorizationHash,
            'response_status' => $response->getStatusCode(),
            // La raison du refus, et le code de la fiche pour la reconnaître. Jamais un nom.
            'response_body' => json_encode([
                ...array_intersect_key($this->answer($response), ['message' => 1, 'errors' => 1]),
                'subject' => $this->subject($request),
            ], JSON_UNESCAPED_UNICODE),
            'content_type' => 'application/json',
            'expires_at' => now()->addDays(30),
        ]);
    }

    /** Le code ou la référence écrits sur la fiche, s'il y en a. */
    private function subject(Request $request): ?string
    {
        $subject = $request->input('code') ?? $request->input('reference');

        return is_string($subject) && $subject !== '' ? mb_substr($subject, 0, 60) : null;
    }

    /** La réponse du serveur, lue comme une liste. */
    private function answer(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);

        return is_array($data) ? $data : [];
    }

    /** Une empreinte des droits : s’ils changent, l’ancienne réponse ne sert plus. */
    private function authorizationHash($user): string
    {
        $roles = $user->roles()->with('permissions:id,code')->get()->map(fn ($role) => [
            'code' => $role->code,
            'scope_type' => $role->pivot->scope_type,
            'scope_id' => $role->pivot->scope_id,
            'permissions' => $role->permissions->pluck('code')->sort()->values()->all(),
        ])->sortBy(fn (array $role) => implode(':', [$role['code'], $role['scope_type'], $role['scope_id']]))->values()->all();
        $directPermissions = $user->directPermissions()->pluck('code')->sort()->values()->all();

        // Un droit éteint par le chef change aussi l'empreinte. Sans bouton touché, elle reste comme avant.
        $all = collect($roles)->pluck('permissions')->flatten()->merge($directPermissions)->unique()->sort()->values()->all();
        $rights = app(\App\Services\DelegatedRightsService::class);
        $real = $rights->granted($user, $rights->madeOfflineAt($user))->sort()->values()->all();
        $parts = $all === $real ? [$roles, $directPermissions] : [$roles, $directPermissions, $real];

        return hash('sha256', json_encode($parts, JSON_THROW_ON_ERROR));
    }
}
