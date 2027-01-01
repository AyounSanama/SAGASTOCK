<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Le lecteur du journal d'audit : qui a fait quoi, et quand. */
class AuditTrailService
{
    /** Les familles d'actions, avec un nom que tout le monde comprend. */
    public const FAMILIES = [
        'auth' => 'Connexions', 'two_factor' => 'Double authentification', 'user' => 'Comptes', 'profile' => 'Profils',
        'role' => 'Rôles', 'delegated_right' => 'Droits', 'application_settings' => 'Paramètres de l’application', 'organization' => 'Organisations',
        'organization_configuration' => 'Configuration des organisations', 'configuration' => 'Assistant de configuration',
        'platform_standard' => 'Standards PharmaCare', 'mission' => 'Coordinations', 'project' => 'Projets',
        'facility' => 'Formations sanitaires', 'site' => 'Sites', 'donor' => 'Bailleurs', 'program' => 'Programmes',
        'product' => 'Produits', 'products' => 'Import de produits', 'standard_list' => 'Listes standards',
        'project_standard_list' => 'Listes standards de projet', 'reference' => 'Références médicales', 'stock' => 'Stocks',
        'receipt' => 'Entrées en stock', 'transfer' => 'Transferts', 'inventory' => 'Inventaires', 'order' => 'Commandes',
        'device' => 'Appareils', 'session' => 'Sessions Web', 'country' => 'Pays', 'module' => 'Modules',
        'batch' => 'Lots', 'kit' => 'Kits', 'supplier' => 'Fournisseurs', 'department' => 'Services', 'pharmacy' => 'Pharmacies',
        'dispensation' => 'Dispensation', 'patient' => 'Patients', 'prescription' => 'Ordonnances', 'product_mappings' => 'Produits du projet',
    ];

    /** Les actions à surveiller : quelqu'un se trompe, est bloqué, ou une protection est retirée. */
    public const SUSPICIOUS = [
        'auth.login_failed', 'auth.two_factor_failed', 'auth.locked', 'auth.unknown_login', 'two_factor.disabled', 'two_factor.reset',
    ];

    /** Ce qui s'est passé, en français. */
    private const ACTIONS = [
        'created' => 'Création', 'updated' => 'Modification', 'archived' => 'Archivage', 'restored' => 'Restauration',
        'deleted' => 'Suppression', 'published' => 'Publication', 'saved' => 'Enregistrement', 'validated' => 'Validation',
        'submitted' => 'Envoi', 'rejected' => 'Refus', 'refused' => 'Refus', 'started' => 'Démarrage', 'reopened' => 'Réouverture', 'applied' => 'Application',
        'imported' => 'Import', 'dispatched' => 'Expédition', 'received' => 'Réception', 'revoked' => 'Révocation',
        'login' => 'Connexion', 'logout' => 'Déconnexion', 'login_failed' => 'Mot de passe refusé',
        'two_factor_failed' => 'Code refusé', 'enabled' => 'Activation', 'disabled' => 'Désactivation',
        'recovery_codes_renewed' => 'Nouveaux codes de secours', 'reset' => 'Remise à zéro',
        'password_changed' => 'Mot de passe changé', 'password_reset' => 'Mot de passe réinitialisé',
        'activation_updated' => 'Activation modifiée', 'version_created' => 'Nouvelle version', 'version_published' => 'Version publiée',
        'version_rolled_back' => 'Retour à une version', 'assigned_and_published' => 'Attribution et publication',
        'donor_attached' => 'Bailleur ajouté', 'donor_detached' => 'Bailleur retiré',
        'program_attached' => 'Programme ajouté', 'program_detached' => 'Programme retiré',
        'supply_applied_to_facilities' => 'Réglages appliqués aux FOSA', 'coordination_admin_created' => 'Admin Coordination créé',
        'loaded' => 'Compte ouvert', 'compensated' => 'Correction', 'released' => 'Déblocage',
        'locked' => 'Compte bloqué', 'unlocked' => 'Compte débloqué', 'unknown_login' => 'Identifiant inconnu',
        'suspended' => 'Désactivation', 'movement.validated' => 'Mouvement enregistré', 'movement.compensated' => 'Mouvement corrigé',
        'hold.created' => 'Quarantaine ou destruction', 'hold.released' => 'Quarantaine libérée',
        'facility_adjusted' => 'Ajustement pour une FOSA', 'recorded' => 'Remise au patient', 'returned' => 'Retour', 'late_work' => 'Travail hors ligne accepté', 'reactivated' => 'Réactivation',
    ];

    /** Les actions sans intérêt sur l'accueil : entrer et sortir. Le journal, lui, les garde. */
    private const HIDDEN_ON_HOME = ['auth.login', 'auth.logout'];

    public function __construct(private UserScopeService $scopes) {}

    /** Les 8 dernières actions utiles, pour l'accueil du site et du téléphone. */
    public function recentFor(User $user): Collection
    {
        return AuditLog::query()->with('user:id,name')
            ->when($user->hasPermission('audit.view'), fn (Builder $query) => $query->withoutHealthData(), fn (Builder $query) => $query->where('user_id', $user->id))
            ->whereNotIn('event', self::HIDDEN_ON_HOME)
            ->latest()->limit(8)->get();
    }

    /** Les lignes que cette personne a le droit de lire, de la plus récente à la plus ancienne. */
    public function query(User $actor, array $filters = []): Builder
    {
        return AuditLog::query()->with('user')
            // Jamais une information de santé, pour personne.
            ->withoutHealthData()
            // Hors Admin Sago : seulement les actions des personnes de son propre périmètre.
            ->when(! $this->scopes->isPlatform($actor), fn (Builder $query) => $query
                ->where(fn (Builder $people) => $people
                    ->whereIn('user_id', $this->scopes->users($actor, User::query())->select('users.id'))
                    // La Coordination suit aussi ses collègues en lecture seule.
                    ->when($this->scopes->coordinationMissionIds($actor)->isNotEmpty(), fn (Builder $team) => $team
                        ->orWhereIn('user_id', app(CoordinationService::class)->manageableAccounts($actor)->select('users.id')))))
            ->when($filters['family'] ?? null, fn (Builder $query, string $family) => $query->where('event', 'like', $family.'.%'))
            ->when($filters['event'] ?? null, fn (Builder $query, string $event) => $query->where('event', 'like', $event.'%'))
            ->when($filters['suspicious'] ?? false, fn (Builder $query) => $query->whereIn('event', self::SUSPICIOUS))
            // La recherche porte sur la personne : son nom ou son adresse e-mail.
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->whereHas('user', fn (Builder $user) => $user
                ->whereContains(['name', 'email'], $search)))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', \App\Support\LocalTime::startOfDay($from)))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', \App\Support\LocalTime::endOfDay($to)))
            ->latest()->latest('id');
    }

    /** Le nom simple d'une action. Exemple : « Comptes · Création ». */
    public function label(string $event): string
    {
        [$family, $action] = array_pad(explode('.', $event, 2), 2, '');
        // On garde le dernier mot : « medical_configuration.updated » devient « Modification ».
        $last = str_contains($action, '.') ? substr($action, strrpos($action, '.') + 1) : $action;

        return (self::FAMILIES[$family] ?? str_replace('_', ' ', ucfirst($family)))
            .' · '.(self::ACTIONS[$action] ?? self::ACTIONS[$last] ?? str_replace(['_', '.'], ' ', ucfirst($action)));
    }

    /** Une action qui mérite l'attention : refus, échec, suppression ou protection retirée. */
    public function isSensitive(string $event): bool
    {
        return preg_match('/(failed|\.locked|unknown_login|suspended|deleted|disabled|password_reset|revoked|two_factor\.reset)$/', $event) === 1;
    }
}
