<?php

namespace App\Services;

use App\Models\ApiIdempotencyKey;
use App\Models\HealthFacility;
use App\Models\User;
use App\Support\PhoneAction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * La page Synchronisation du site : où en sont les téléphones de la FOSA (lot V4).
 * L'Admin FOSA voit toute son équipe. L'Agent voit seulement ses propres envois.
 */
class SynchronizationService
{
    public function __construct(
        private readonly UserScopeService $scopes,
        private readonly GovernanceService $governance,
        private readonly CoordinationService $coordination,
    ) {}

    /** Tout ce que la page montre. */
    public function board(User $user): array
    {
        $team = $this->governance->roleCode($user) === GovernanceService::SITE_ADMIN;
        $facilities = HealthFacility::with(['projects', 'facilityCategory'])
            ->whereIn('id', $this->scopes->sites($user)->pluck('health_facility_id')->filter()->unique())->get();
        $accounts = $this->coordination->facilityAccounts($facilities->pluck('id'))
            ->when(! $team, fn ($query) => $query->whereKey($user->id))->orderBy('name')->get();
        $sent = ApiIdempotencyKey::whereIn('user_id', $accounts->pluck('id'))
            ->where('created_at', '>=', now()->subDays(CoordinationService::SYNC_FAILURE_DAYS))->latest()->latest('id')
            ->get(['id', 'user_id', 'method', 'path', 'response_status', 'created_at']);
        [$refused, $received] = $sent->partition(fn (ApiIdempotencyKey $row) => $row->response_status >= 400);
        // La raison n'est lue que pour les refus : une réponse réussie peut être longue.
        $answers = ApiIdempotencyKey::whereIn('id', $refused->pluck('id'))->get(['id', 'response_body'])->pluck('response_body', 'id');
        $received = $received->reject(fn (ApiIdempotencyKey $row) => PhoneAction::isPersonal($row->path));
        $contacts = $this->phoneContacts($accounts->pluck('id'));
        $names = $accounts->pluck('name', 'id');
        // Le même calcul que les tableaux de bord de la Coordination et du Projet.
        $rows = $this->coordination->syncRows($facilities, $accounts);

        return [
            'team' => $team,
            'days' => CoordinationService::SYNC_FAILURE_DAYS,
            'state' => $rows->sortBy(fn (array $row) => array_search($row['sync_status'], ['failed', 'late', 'never', 'suspended', 'ok'], true))->first(),
            'last_contact' => $contacts->max(),
            'received_count' => $received->count(),
            'refused' => $refused->map(fn (ApiIdempotencyKey $row) => $this->line($row, $names) + $this->refusal($answers[$row->id] ?? null))->values(),
            'received' => $received->take(10)->map(fn (ApiIdempotencyKey $row) => $this->line($row, $names))->values(),
            'accounts' => $accounts->map(fn (User $account) => [
                'name' => $account->name,
                'role' => $account->roles->first()?->code === GovernanceService::SITE_ADMIN ? 'Admin FOSA' : 'Agent FOSA',
                'last_contact' => $contacts[$account->id] ?? null,
                'refused' => $refused->where('user_id', $account->id)->count(),
            ])->values(),
        ];
    }

    /**
     * Quand le téléphone de chaque compte a parlé au serveur pour la dernière fois.
     * Une connexion sur le site ne compte pas ici : ce n'est pas le téléphone.
     */
    private function phoneContacts(Collection $userIds): Collection
    {
        $tokens = DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $userIds)
            ->groupBy('tokenable_id')->selectRaw('tokenable_id, max(last_used_at) as moment')->pluck('moment', 'tokenable_id');
        // Après une déconnexion, il reste l'heure du dernier envoi.
        $sent = ApiIdempotencyKey::whereIn('user_id', $userIds)->groupBy('user_id')->selectRaw('user_id, max(created_at) as moment')->pluck('moment', 'user_id');

        return $userIds->mapWithKeys(fn (string $id) => [
            $id => collect([$tokens[$id] ?? null, $sent[$id] ?? null])->filter()->map(fn ($moment) => Carbon::parse($moment))->max(),
        ])->filter();
    }

    /** Un envoi : quand, qui, quoi. */
    private function line(ApiIdempotencyKey $row, Collection $names): array
    {
        return ['at' => $row->created_at, 'who' => $names[$row->user_id] ?? '', 'what' => PhoneAction::title($row->method, $row->path)];
    }

    /** Quelle fiche, et pourquoi le serveur a refusé, avec ses propres phrases (trois au plus). */
    private function refusal(?string $answer): array
    {
        $data = json_decode((string) $answer, true) ?: [];
        $reasons = collect($data['errors'] ?? [])->flatten()->filter(fn ($text) => is_string($text) && $text !== '')->unique()->take(3)->values();

        return [
            'subject' => $data['subject'] ?? null,
            'reasons' => $reasons->isNotEmpty() ? $reasons->all() : [($data['message'] ?? '') ?: 'Le serveur a refusé cet envoi.'],
        ];
    }
}
