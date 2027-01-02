<?php

use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ConfigurationWorkflowController;
use App\Http\Controllers\Api\V1\CoordinationController;
use App\Http\Controllers\Api\V1\CountryController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\DispensationController;
use App\Http\Controllers\Api\V1\EffectiveConfigurationController;
use App\Http\Controllers\Api\V1\FundingController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\MedicalReferenceController;
use App\Http\Controllers\Api\V1\MissionController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OperationalReportController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PeriodicReportController;
use App\Http\Controllers\Api\V1\PlatformConfigurationController;
use App\Http\Controllers\Api\V1\PreferenceController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProjectMedicalConfigurationController;
use App\Http\Controllers\Api\V1\ProjectStandardListController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\RefusedOperationController;
use App\Http\Controllers\Api\V1\RightsController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\StockAnalysisController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\StructureController;
use App\Http\Controllers\Api\V1\SupplyOrderController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\SuggestionController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Les API de PharmaCare : les portes par lesquelles le téléphone parle au serveur
|--------------------------------------------------------------------------
|
| Une ligne = une porte. Elle dit : l'adresse, la fonction appelée, et le droit demandé.
|   GET : lire.   POST : ajouter ou agir.   PUT : modifier.   DELETE : ranger ou retirer.
|
| L'explication complète est écrite au-dessus de chaque fonction, dans
| app/Http/Controllers/Api/V1 : à quoi elle sert, qui peut l'utiliser, quel bouton
| l'appelle, ce qu'elle change et ce qui la protège.
|
| Le site n'appelle pas ces API : il a ses propres pages, avec les mêmes règles.
|
| Ce qui protège TOUTES les portes (la liste est dans bootstrap/app.php) :
|   1. auth:sanctum : il faut une clé d'entrée (jeton), donnée à la connexion.
|      Elle dure 30 jours et se prolonge quand le téléphone parle au serveur.
|   2. Un compte éteint, ou une organisation éteinte, est refusé tout de suite.
|   3. Un mot de passe provisoire doit être changé avant tout le reste.
|   4. L'Admin Sago n'entre jamais dans les données de soins.
|   5. Les modules fermés dans cette version ne s'ouvrent pas. La Coordination et
|      l'Admin Projet n'ouvrent que ceux prévus pour eux (config/pharmacare_v1.php).
|   6. Un compte en lecture seule ne change rien, sauf son propre compte.
|   7. permission:xxx : il faut le droit « xxx ». Un chef peut couper certains droits
|      avec ses boutons ; la porte se ferme alors aussi.
|   8. idempotency : le même envoi reçu deux fois n'est compté qu'une seule fois.
|   9. Le texte reçu est mis au propre avant d'être vérifié (jamais les mots de passe).
|
| Les réponses : 200, 201 ou 204 = c'est fait. 401 = pas connecté. 403 = pas le droit.
| 404 = introuvable, ou pas à toi. 422 = une information est fausse.
| 423 = stock gelé par un inventaire. 429 = trop d'essais, il faut attendre.
|
| Attention à l'ordre : « /users/archived » doit rester AVANT « /users/{user} ».
*/

Route::prefix('v1')->group(function (): void {
    // Le serveur est-il vivant ? Rien de secret : juste « ok ».
    Route::get('/health', fn (): JsonResponse => response()->json(['service' => 'sagastock-api', 'status' => 'ok', 'version' => 'v1']))->name('api.v1.health');

    // --- Entrer dans PharmaCare. Les seules portes sans clé. ---
    // Connexion : 60 essais par minute pour un même réseau, et 5 erreurs par compte.
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    // Mot de passe oublié : 6 essais par minute au plus.
    Route::middleware('throttle:6,1')->group(function () {
        Route::post('/auth/forgot-password', [PasswordResetController::class, 'forgot']);
        Route::post('/auth/reset-password', [PasswordResetController::class, 'reset']);
    });

    // À partir d'ici, il faut être connecté.
    Route::middleware(['auth:sanctum', 'idempotency'])->group(function (): void {
        // --- Recherche. ---
        // Les propositions sous les barres de recherche.
        Route::get('/suggestions/{source}', SuggestionController::class)->middleware('throttle:120,1');

        // --- Réglages : le téléphone reçoit ceux de son organisation. ---
        Route::get('/configuration/effective', [EffectiveConfigurationController::class, 'index']);
        Route::post('/configuration/effective/acknowledge', [EffectiveConfigurationController::class, 'acknowledge']);

        // --- Parcours de configuration (Admin Sago). ---
        Route::get('/configuration/workflows', [ConfigurationWorkflowController::class, 'index'])->middleware('permission:configuration.view');
        Route::post('/configuration/workflows', [ConfigurationWorkflowController::class, 'store'])->middleware('permission:configuration.view');
        Route::get('/configuration/workflows/{workflow}', [ConfigurationWorkflowController::class, 'show'])->middleware('permission:configuration.view');
        Route::put('/configuration/workflows/{workflow}/draft', [ConfigurationWorkflowController::class, 'draft'])->middleware('permission:configuration.view');

        // --- Page d'accueil et cloche. ---
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/news', [NotificationController::class, 'news']);
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read']);

        // --- Rapports et analyses. ---
        Route::get('/organizations/{organization}/operational-report', [OperationalReportController::class, 'index']);
        // Les analyses du stock, en une seule réponse : le téléphone la garde.
        Route::get('/stock-analysis', [StockAnalysisController::class, 'index'])->middleware('permission:reports.view');
        // Les rapports par période (semaine, mois, année) et leurs fichiers.
        Route::get('/organizations/{organization}/reports', [PeriodicReportController::class, 'index']);
        Route::get('/organizations/{organization}/reports/export', [PeriodicReportController::class, 'export']);

        // --- Référentiel médical et configuration médicale des projets (Coordination). ---
        Route::get('/projects/medical-references', [MedicalReferenceController::class, 'show'])->middleware('permission:standard_lists.view');
        Route::post(
            '/projects/medical-references/care-levels',
            [MedicalReferenceController::class, 'storeCareLevel'],
        )->middleware('permission:standard_lists.manage');
        Route::delete(
            '/projects/medical-references/care-levels/{reference}',
            [MedicalReferenceController::class, 'archiveCareLevel'],
        )->middleware('permission:standard_lists.manage');
        Route::post(
            '/projects/medical-references/{type}',
            [MedicalReferenceController::class, 'storeReference'],
        )->whereIn('type', ['target_population', 'pathology'])->middleware('permission:standard_lists.manage');
        // Tableau de bord d'un projet (Admin Projet) : mêmes chiffres que le site.
        Route::get('/projects/{project}/dashboard', [ProjectController::class, 'dashboard'])->middleware('permission:projects.view');
        Route::get('/projects/{project}/medical-configuration', [ProjectMedicalConfigurationController::class, 'show'])->middleware('permission:projects.view');
        // DEC-08 : action explicite, jamais automatique.
        Route::post(
            '/projects/{project}/supply-settings/apply-to-facilities',
            [ProjectController::class, 'applySupplyToFacilities'],
        )->middleware('permission:projects.manage');
        Route::put(
            '/projects/{project}/medical-configuration',
            [ProjectMedicalConfigurationController::class, 'update'],
        )->middleware('permission:standard_lists.manage');
        Route::get('/projects/{project}', [ProjectController::class, 'show'])->middleware('permission:projects.view');

        // --- Aide aux organisations (Admin Sago seulement). ---
        Route::middleware(['role:sago_admin', 'permission:platform_standards.view'])->prefix('platform-configuration')->group(function (): void {
            Route::get('/', [PlatformConfigurationController::class, 'home']);
            Route::get('/organizations', [PlatformConfigurationController::class, 'organizations']);
            Route::get('/organizations/{organization}', [PlatformConfigurationController::class, 'organization']);
            Route::post(
                '/organizations/{organization}/preview',
                [PlatformConfigurationController::class, 'preview'],
            )->middleware('permission:standards.assign');
            Route::post('/organizations/{organization}/apply', [PlatformConfigurationController::class, 'apply'])->middleware('permission:standards.assign');
            Route::get('/history', [PlatformConfigurationController::class, 'history']);
        });

        // --- Stock : lire. ---
        Route::middleware('permission:stocks.view')->group(function (): void {
            Route::get('/organizations/{organization}/stocks/balances', [StockController::class, 'balances']);
            Route::get('/organizations/{organization}/stocks/movements', [StockController::class, 'movements']);
            Route::get('/organizations/{organization}/stocks/fefo', [StockController::class, 'fefo']);
            Route::get('/organizations/{organization}/stocks/transfers', [StockController::class, 'transfers']);
            Route::get('/organizations/{organization}/stocks/holds', [StockController::class, 'holds']);
        });

        // --- Stock : faire entrer et sortir. ---
        Route::middleware('permission:stocks.manage')->group(function (): void {
            Route::get('/organizations/{organization}/stocks/options', [StockController::class, 'options']);
            Route::post('/organizations/{organization}/stocks/movements', [StockController::class, 'storeMovement']);
        });

        // --- Stock : corriger, mettre en quarantaine, libérer. ---
        Route::middleware('permission:stocks.adjust')->group(function (): void {
            Route::post('/organizations/{organization}/stocks/movements/{movement}/compensate', [StockController::class, 'compensate']);
            Route::post('/organizations/{organization}/stocks/holds', [StockController::class, 'storeHold']);
            Route::post('/organizations/{organization}/stocks/holds/{hold}/release', [StockController::class, 'releaseHold']);
        });

        // --- Transferts entre sites : prêts, mais aucun rôle n'a ce droit aujourd'hui. ---
        Route::middleware('permission:transfers.manage')->group(function (): void {
            Route::post('/organizations/{organization}/stocks/transfers', [StockController::class, 'storeTransfer']);
            Route::post('/organizations/{organization}/stocks/transfers/{transfer}/dispatch', [StockController::class, 'dispatch']);
            Route::post('/organizations/{organization}/stocks/transfers/{transfer}/receive', [StockController::class, 'receive']);
        });

        // --- Inventaires : la FOSA compte, la Coordination ou l'Admin Projet répond. ---
        Route::get('/organizations/{organization}/inventories', [InventoryController::class, 'index'])->middleware('permission:inventories.view');
        Route::middleware('permission:inventories.manage')->group(function (): void {
            Route::get('/organizations/{organization}/inventories/options', [InventoryController::class, 'options']);
            Route::post('/organizations/{organization}/inventories', [InventoryController::class, 'store']);
            Route::post('/organizations/{organization}/inventories/{inventory}/start', [InventoryController::class, 'start']);
            Route::post('/organizations/{organization}/inventories/{inventory}/reopen', [InventoryController::class, 'reopen']);
            Route::put('/organizations/{organization}/inventories/{inventory}/count', [InventoryController::class, 'count']);
            Route::post('/organizations/{organization}/inventories/{inventory}/submit', [InventoryController::class, 'submit']);
        });
        Route::post(
            '/organizations/{organization}/inventories/{inventory}/validate',
            [InventoryController::class, 'validateInventory'],
        )->middleware('permission:inventories.validate');

        // --- Commandes. ---
        Route::get('/organizations/{organization}/orders', [SupplyOrderController::class, 'index'])->middleware('permission:orders.view');
        Route::middleware('permission:orders.manage')->group(function (): void {
            Route::get('/organizations/{organization}/orders/options', [SupplyOrderController::class, 'options']);
            Route::post('/organizations/{organization}/orders', [SupplyOrderController::class, 'store']);
            Route::post('/organizations/{organization}/orders/{order}/submit', [SupplyOrderController::class, 'submit']);
        });
        Route::post('/organizations/{organization}/orders/{order}/decision', [SupplyOrderController::class, 'decide'])->middleware('permission:orders.approve');
        Route::post('/organizations/{organization}/orders/{order}/prepare', [SupplyOrderController::class, 'prepare'])->middleware('permission:orders.prepare');

        // --- Entrées en stock (réceptions). ---
        Route::get('/organizations/{organization}/receipts', [ReceiptController::class, 'index'])->middleware('permission:stocks.view');
        Route::middleware('permission:receipts.manage')->group(function (): void {
            Route::get('/organizations/{organization}/receipts/options', [ReceiptController::class, 'options']);
            Route::post('/organizations/{organization}/receipts', [ReceiptController::class, 'store']);
            Route::post('/organizations/{organization}/receipts/{receipt}/validate', [ReceiptController::class, 'validateReceipt']);
            Route::post('/organizations/{organization}/receipts/{receipt}/refuse', [ReceiptController::class, 'refuse']);
        });

        // --- Patients. ---
        Route::get('/organizations/{organization}/patients', [DispensationController::class, 'patients'])->middleware('permission:patients.view');
        Route::get(
            '/organizations/{organization}/patients/{patient}/history',
            [DispensationController::class, 'patientHistory'],
        )->middleware('permission:patients.view');
        Route::middleware('permission:patients.manage')->group(function (): void {
            Route::post('/organizations/{organization}/patients', [DispensationController::class, 'storePatient']);
            Route::post('/organizations/{organization}/patients/complete', [DispensationController::class, 'completePatient']);
            Route::put('/organizations/{organization}/patients/{patient}', [DispensationController::class, 'updatePatient']);
            Route::delete('/organizations/{organization}/patients/{patient}', [DispensationController::class, 'archivePatient']);
            Route::post('/organizations/{organization}/patients/archived/{patient}/restore', [DispensationController::class, 'restorePatient']);
        });

        // --- Ordonnances. La validation clinique est fermée dans cette version. ---
        Route::get(
            '/organizations/{organization}/prescriptions',
            [DispensationController::class, 'prescriptions'],
        )->middleware('permission:prescriptions.view');
        Route::get(
            '/organizations/{organization}/prescriptions/{prescription}/photo',
            [DispensationController::class, 'prescriptionPhoto'],
        )->middleware('permission:prescriptions.view');
        Route::post(
            '/organizations/{organization}/prescriptions',
            [DispensationController::class, 'storePrescription'],
        )->middleware('permission:prescriptions.manage');
        Route::post(
            '/organizations/{organization}/prescriptions/{prescription}/validate',
            [DispensationController::class, 'validatePrescription'],
        )->middleware('permission:prescriptions.validate');

        // --- Dispensation : remettre les médicaments aux patients. ---
        Route::get(
            '/organizations/{organization}/dispensations',
            [DispensationController::class, 'dispensations'],
        )->middleware('permission:dispensations.view');
        Route::get(
            '/organizations/{organization}/dispensations/{dispensation}/photo',
            [DispensationController::class, 'dispensationPhoto'],
        )->middleware('permission:dispensations.view');
        Route::middleware('permission:dispensations.manage')->group(function (): void {
            Route::get('/organizations/{organization}/dispensations/options', [DispensationController::class, 'options']);
            Route::get('/organizations/{organization}/dispensations/fefo', [DispensationController::class, 'fefoSuggestion']);
            Route::post('/organizations/{organization}/dispensations', [DispensationController::class, 'storeDispensation']);
            Route::post('/organizations/{organization}/dispensations/{dispensation}/return', [DispensationController::class, 'returnDispensation']);
        });

        // --- Mon compte : fiche, droits, langue, apparence, double authentification, sortie. ---
        Route::get('/auth/me', [AuthController::class, 'me']);
        // Lot D6 : les boutons de droits du chef. Le service vérifie qui a le droit de régler quoi.
        Route::get('/profile/rights', [RightsController::class, 'index']);
        Route::put('/profile/rights/{type}/{place}/{key}', [RightsController::class, 'update'])->whereIn('type', ['mission', 'project', 'site', 'user']);
        Route::put('/auth/locale', [AuthController::class, 'updateLocale']);
        // La personne abandonne, sur son téléphone, un envoi que le serveur avait refusé (lot V4).
        Route::delete('/auth/refused/{key}', [RefusedOperationController::class, 'destroy'])->whereUuid('key');
        Route::put('/auth/theme', [PreferenceController::class, 'theme']);
        // Double authentification : jamais de copie de la réponse (elle contient des secrets), et 6 essais par minute.
        Route::middleware('throttle:6,1')->withoutMiddleware('idempotency')->group(function (): void {
            Route::post('/auth/two-factor', [PreferenceController::class, 'start']);
            Route::post('/auth/two-factor/confirm', [PreferenceController::class, 'confirm']);
            Route::delete('/auth/two-factor', [PreferenceController::class, 'disable']);
        });
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::put('/auth/password', [PasswordController::class, 'update']);
        Route::get('/auth/devices', [DeviceController::class, 'index']);
        Route::delete('/auth/devices/{device}', [DeviceController::class, 'revoke']);

        // --- Rôles. « security/roles » : aucun rôle n'a ce droit aujourd'hui. ---
        Route::get('/roles', [UserController::class, 'roles'])->middleware('permission:users.view');
        Route::get('/assignable-roles', [UserController::class, 'assignableRoles']);
        Route::get('/security/roles', [RoleController::class, 'index'])->middleware('permission:roles.manage');
        Route::post('/security/roles', [RoleController::class, 'store'])->middleware('permission:roles.manage');
        Route::put('/security/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.manage');
        Route::delete('/security/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.manage');

        // --- Journal d'audit. ---
        Route::get('/security/audits', [AuditController::class, 'index'])->middleware('permission:audit.view');
        // Admin Sago : les alertes, les comptes bloqués, et les actions sur un compte Coordination.
        Route::middleware(['role:sago_admin', 'permission:audit.view'])->group(function (): void {
            Route::get('/security/alerts', [AuditController::class, 'alerts']);
            Route::post('/security/accounts/{user}/unlock', [CoordinationController::class, 'unlockAccount']);
            Route::post('/security/accounts/{user}/suspend', [CoordinationController::class, 'suspendAccount']);
            Route::post('/security/accounts/{user}/reactivate', [CoordinationController::class, 'reactivateAccount']);
        });

        // --- Comptes. ---
        Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view');
        Route::get('/users/archived', [UserController::class, 'archived'])->middleware('permission:users.view');
        Route::get('/users/archived/{user}', [UserController::class, 'showArchived'])->middleware('permission:users.view');
        Route::post('/users/archived/{user}/restore', [UserController::class, 'restore'])->middleware('permission:users.manage|users.update_site_admin');
        Route::post('/users', [UserController::class, 'store'])->middleware('throttle:accounts')->middleware('permission:users.manage|users.create_site_admin');
        Route::get('/users/{user}', [UserController::class, 'show'])->middleware('permission:users.view');
        Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.manage|users.update_site_admin');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('permission:users.manage|users.suspend_site_admin');
        Route::post('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->middleware('permission:users.manage|users.update_site_admin');

        // --- Organisations (Admin Sago). ---
        Route::get('/organizations', [OrganizationController::class, 'index'])->middleware('permission:organizations.view');
        Route::get('/organizations/archived', [OrganizationController::class, 'archived'])->middleware('permission:organizations.view');
        Route::post(
            '/organizations/archived/{organization}/restore',
            [OrganizationController::class, 'restore'],
        )->middleware('permission:organizations.manage');
        Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])->middleware('permission:organizations.view');
        Route::post('/organizations', [OrganizationController::class, 'store'])->middleware('permission:organizations.manage');
        Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])->middleware('permission:organizations.manage');
        Route::delete('/organizations/{organization}', [OrganizationController::class, 'destroy'])->middleware('permission:organizations.manage');
        Route::get('/countries', [CountryController::class, 'index'])
            ->middleware('permission:organizations.manage|missions.view');

        // --- Missions (les coordinations). Elles naissent avec l'organisation : ici on lit seulement. ---
        Route::get('/organizations/{organization}/missions', [MissionController::class, 'index'])->middleware('permission:missions.view');
        Route::get('/organizations/{organization}/missions-archived', [MissionController::class, 'archived'])->middleware('permission:missions.view');
        Route::post('/organizations/{organization}/missions', [MissionController::class, 'store'])->middleware('permission:missions.manage');
        Route::put('/organizations/{organization}/missions/{mission}', [MissionController::class, 'update'])->middleware('permission:missions.manage');
        Route::delete('/organizations/{organization}/missions/{mission}', [MissionController::class, 'destroy'])->middleware('permission:missions.manage');
        Route::post(
            '/organizations/{organization}/missions/archived/{mission}/restore',
            [MissionController::class, 'restore'],
        )->middleware('permission:missions.manage');

        // --- Projets. ---
        Route::get('/organizations/{organization}/projects', [ProjectController::class, 'index'])->middleware('permission:projects.view');
        Route::get('/organizations/{organization}/projects-setup', [ProjectController::class, 'setup'])->middleware('permission:projects.view');
        Route::get('/organizations/{organization}/projects/archived', [ProjectController::class, 'archived'])->middleware('permission:projects.view');
        Route::post('/organizations/{organization}/projects', [ProjectController::class, 'store'])->middleware('permission:projects.manage');
        Route::put('/organizations/{organization}/projects/{project}', [ProjectController::class, 'update'])->middleware('permission:projects.manage');
        Route::delete('/organizations/{organization}/projects/{project}', [ProjectController::class, 'destroy'])->middleware('permission:projects.manage');
        Route::post(
            '/organizations/{organization}/projects/archived/{project}/restore',
            [ProjectController::class, 'restore'],
        )->middleware('permission:projects.manage');

        // --- Bailleurs et programmes. ---
        Route::get('/organizations/{organization}/projects/{project}/funding', [FundingController::class, 'index'])->middleware('permission:funding.view');
        Route::post('/organizations/{organization}/donors', [FundingController::class, 'storeDonor'])->middleware('permission:funding.manage');
        Route::post('/organizations/{organization}/programs', [FundingController::class, 'storeProgram'])->middleware('permission:funding.manage');
        Route::put('/organizations/{organization}/donors/{donor}', [FundingController::class, 'updateDonor'])->middleware('permission:funding.manage');
        Route::delete('/organizations/{organization}/donors/{donor}', [FundingController::class, 'archiveDonor'])->middleware('permission:funding.manage');
        Route::post(
            '/organizations/{organization}/donors/archived/{donor}/restore',
            [FundingController::class, 'restoreDonor'],
        )->middleware('permission:funding.manage');
        Route::put('/organizations/{organization}/programs/{program}', [FundingController::class, 'updateProgram'])->middleware('permission:funding.manage');
        Route::delete(
            '/organizations/{organization}/programs/{program}',
            [FundingController::class, 'archiveProgram'],
        )->middleware('permission:funding.manage');
        Route::post(
            '/organizations/{organization}/programs/archived/{program}/restore',
            [FundingController::class, 'restoreProgram'],
        )->middleware('permission:funding.manage');
        Route::post(
            '/organizations/{organization}/projects/{project}/donors',
            [FundingController::class, 'attachDonor'],
        )->middleware('permission:funding.manage');
        Route::post(
            '/organizations/{organization}/projects/{project}/programs',
            [FundingController::class, 'attachProgram'],
        )->middleware('permission:funding.manage');
        Route::delete(
            '/organizations/{organization}/projects/{project}/donors/{donor}',
            [FundingController::class, 'detachDonor'],
        )->middleware('permission:funding.manage');
        Route::delete(
            '/organizations/{organization}/projects/{project}/programs/{program}',
            [FundingController::class, 'detachProgram'],
        )->middleware('permission:funding.manage');

        // --- FOSA : la liste. ---
        Route::get(
            '/organizations/{organization}/structures',
            [StructureController::class, 'index'],
        )->middleware('permission:structures.view|health_facilities.view');

        // --- Ma Coordination. ---
        // AM-172 — « Ma Coordination » (mobile) : mêmes règles que le Web.
        Route::middleware('permission:missions.view')->prefix('coordination')->group(function (): void {
            Route::get('/overview', [CoordinationController::class, 'overview']);
            Route::get('/dashboard', [CoordinationController::class, 'dashboard']);
            Route::get('/journal', [CoordinationController::class, 'journal']);
            Route::post('/facilities/{facility}/validate', [CoordinationController::class, 'validateFacility']);
            Route::post('/facilities/{facility}/refuse', [CoordinationController::class, 'refuseFacility']);
            Route::post('/facilities/{facility}/suspend', [CoordinationController::class, 'suspendFacility']);
            Route::post('/facilities/{facility}/reactivate', [CoordinationController::class, 'reactivateFacility']);
            Route::post('/accounts/{user}/suspend', [CoordinationController::class, 'suspendAccount']);
            Route::post('/accounts/{user}/reactivate', [CoordinationController::class, 'reactivateAccount']);
            Route::post('/accounts/{user}/unlock', [CoordinationController::class, 'unlockAccount']);
        });

        // --- FOSA : créer, modifier, archiver, et ce qu'il y a dedans. ---
        // AM-162 : choix limités à la configuration validée du projet (avant {facility}).
        Route::get(
            '/organizations/{organization}/facilities/options',
            [StructureController::class, 'facilityOptions'],
        )->middleware('permission:structures.view|health_facilities.view');
        Route::post(
            '/organizations/{organization}/facilities',
            [StructureController::class, 'storeFacility'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::get(
            '/organizations/{organization}/facilities/{facility}/standard-list',
            [StructureController::class, 'facilityStandardList'],
        )->middleware('permission:structures.view|health_facilities.view');
        Route::get(
            '/organizations/{organization}/facilities/{facility}',
            [StructureController::class, 'showFacility'],
        )->middleware('permission:structures.view|health_facilities.view');
        Route::put(
            '/organizations/{organization}/facilities/{facility}',
            [StructureController::class, 'updateFacility'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::delete(
            '/organizations/{organization}/facilities/{facility}',
            [StructureController::class, 'archiveFacility'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::post(
            '/organizations/{organization}/facilities/archived/{facility}/restore',
            [StructureController::class, 'restoreFacility'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::post(
            '/organizations/{organization}/facilities/{facility}/departments',
            [StructureController::class, 'storeDepartment'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::put(
            '/organizations/{organization}/facilities/{facility}/departments/{department}',
            [StructureController::class, 'updateDepartment'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::delete(
            '/organizations/{organization}/facilities/{facility}/departments/{department}',
            [StructureController::class, 'archiveDepartment'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::post(
            '/organizations/{organization}/facilities/{facility}/departments/archived/{department}/restore',
            [StructureController::class, 'restoreDepartment'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::post(
            '/organizations/{organization}/facilities/{facility}/pharmacies',
            [StructureController::class, 'storePharmacy'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::put(
            '/organizations/{organization}/facilities/{facility}/pharmacies/{pharmacy}',
            [StructureController::class, 'updatePharmacy'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::delete(
            '/organizations/{organization}/facilities/{facility}/pharmacies/{pharmacy}',
            [StructureController::class, 'archivePharmacy'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::post(
            '/organizations/{organization}/facilities/{facility}/pharmacies/archived/{pharmacy}/restore',
            [StructureController::class, 'restorePharmacy'],
        )->middleware('permission:structures.manage|health_facilities.manage');
        Route::post(
            '/organizations/{organization}/facilities/{facility}/sites',
            [StructureController::class, 'storeSite'],
        )->middleware('permission:structures.manage|dispensing_sites.manage');
        Route::get(
            '/organizations/{organization}/facilities/{facility}/sites/{site}',
            [StructureController::class, 'showSite'],
        )->middleware('permission:structures.view|dispensing_sites.view');
        Route::put(
            '/organizations/{organization}/facilities/{facility}/sites/{site}',
            [StructureController::class, 'updateSite'],
        )->middleware('permission:structures.manage|dispensing_sites.manage');
        Route::delete(
            '/organizations/{organization}/facilities/{facility}/sites/{site}',
            [StructureController::class, 'archiveSite'],
        )->middleware('permission:structures.manage|dispensing_sites.manage');
        Route::post(
            '/organizations/{organization}/facilities/{facility}/sites/archived/{site}/restore',
            [StructureController::class, 'restoreSite'],
        )->middleware('permission:structures.manage|dispensing_sites.manage');

        // --- Modules : aucun rôle n'a ce droit aujourd'hui. ---
        Route::put('/organizations/{organization}/module-activations', [StructureController::class, 'activation'])->middleware('permission:modules.manage');

        // --- Catalogue : références. Pour écrire, aucun rôle n'a ce droit aujourd'hui. ---
        Route::get('/organizations/{organization}/catalog/references', [CatalogController::class, 'references'])->middleware('permission:catalog.view');
        Route::get(
            '/organizations/{organization}/catalog/references/care-level-tree',
            [CatalogController::class, 'careLevelTree'],
        )->middleware('permission:catalog.view|standard_lists.view');
        Route::post('/organizations/{organization}/catalog/references', [CatalogController::class, 'storeReference'])->middleware('permission:catalog.manage');
        Route::put(
            '/organizations/{organization}/catalog/references/{reference}',
            [CatalogController::class, 'updateReference'],
        )->middleware('permission:catalog.manage');
        Route::delete(
            '/organizations/{organization}/catalog/references/{reference}',
            [CatalogController::class, 'archiveReference'],
        )->middleware('permission:catalog.manage');
        Route::post(
            '/organizations/{organization}/catalog/references/archived/{reference}/restore',
            [CatalogController::class, 'restoreReference'],
        )->middleware('permission:catalog.manage');

        // --- Catalogue : fournisseurs. Pour écrire, aucun rôle n'a ce droit aujourd'hui. ---
        Route::get('/organizations/{organization}/catalog/suppliers', [CatalogController::class, 'suppliers'])->middleware('permission:catalog.view');
        Route::post('/organizations/{organization}/catalog/suppliers', [CatalogController::class, 'storeSupplier'])->middleware('permission:catalog.manage');
        Route::put(
            '/organizations/{organization}/catalog/suppliers/{supplier}',
            [CatalogController::class, 'updateSupplier'],
        )->middleware('permission:catalog.manage');
        Route::delete(
            '/organizations/{organization}/catalog/suppliers/{supplier}',
            [CatalogController::class, 'archiveSupplier'],
        )->middleware('permission:catalog.manage');
        Route::post(
            '/organizations/{organization}/catalog/suppliers/archived/{supplier}/restore',
            [CatalogController::class, 'restoreSupplier'],
        )->middleware('permission:catalog.manage');

        // --- Catalogue : produits (la Coordination écrit). ---
        Route::get('/organizations/{organization}/catalog/products', [CatalogController::class, 'products'])->middleware('permission:catalog.view');
        Route::post(
            '/organizations/{organization}/catalog/products',
            [CatalogController::class, 'storeProduct'],
        )->middleware('permission:products.manage|catalog.manage');
        Route::put(
            '/organizations/{organization}/catalog/products/{product}',
            [CatalogController::class, 'updateProduct'],
        )->middleware('permission:products.manage|catalog.manage');
        Route::delete(
            '/organizations/{organization}/catalog/products/{product}',
            [CatalogController::class, 'archiveProduct'],
        )->middleware('permission:products.manage|catalog.manage');
        Route::post(
            '/organizations/{organization}/catalog/products/archived/{product}/restore',
            [CatalogController::class, 'restoreProduct'],
        )->middleware('permission:products.manage|catalog.manage');

        // --- Catalogue : lots (la FOSA écrit). ---
        Route::get('/organizations/{organization}/catalog/batches', [CatalogController::class, 'batches'])->middleware('permission:catalog.view');
        Route::get('/organizations/{organization}/catalog/batch-origins', [CatalogController::class, 'batchOrigins'])->middleware('permission:catalog.view');
        Route::post('/organizations/{organization}/catalog/batches', [CatalogController::class, 'storeBatch'])->middleware('permission:batches.manage');
        Route::put('/organizations/{organization}/catalog/batches/{batch}', [CatalogController::class, 'updateBatch'])->middleware('permission:batches.manage');
        Route::delete(
            '/organizations/{organization}/catalog/batches/{batch}',
            [CatalogController::class, 'archiveBatch'],
        )->middleware('permission:batches.manage');
        Route::post(
            '/organizations/{organization}/catalog/batches/archived/{batch}/restore',
            [CatalogController::class, 'restoreBatch'],
        )->middleware('permission:batches.manage');

        // --- Catalogue : kits. La Coordination les gère sur le site ; ces portes-ci sont fermées. ---
        Route::post('/organizations/{organization}/catalog/kits', [CatalogController::class, 'storeKit'])->middleware('permission:kits.manage');
        Route::put('/organizations/{organization}/catalog/kits/{kit}', [CatalogController::class, 'updateKit'])->middleware('permission:kits.manage');
        Route::delete('/organizations/{organization}/catalog/kits/{kit}', [CatalogController::class, 'archiveKit'])->middleware('permission:kits.manage');
        Route::post(
            '/organizations/{organization}/catalog/kits/archived/{kit}/restore',
            [CatalogController::class, 'restoreKit'],
        )->middleware('permission:kits.manage');

        // --- Catalogue : listes de produits (la Coordination écrit). ---
        Route::get('/organizations/{organization}/catalog/lists', [CatalogController::class, 'lists'])->middleware('permission:catalog.view');
        Route::post(
            '/organizations/{organization}/catalog/lists',
            [CatalogController::class, 'storeList'],
        )->middleware('permission:standard_lists.manage|catalog.manage');
        Route::put(
            '/organizations/{organization}/catalog/lists/{standardList}',
            [CatalogController::class, 'updateList'],
        )->middleware('permission:standard_lists.manage|catalog.manage');
        Route::delete(
            '/organizations/{organization}/catalog/lists/{standardList}',
            [CatalogController::class, 'archiveList'],
        )->middleware('permission:standard_lists.manage|catalog.manage');
        Route::post(
            '/organizations/{organization}/catalog/lists/archived/{standardList}/restore',
            [CatalogController::class, 'restoreList'],
        )->middleware('permission:standard_lists.manage|catalog.manage');
        Route::post(
            '/organizations/{organization}/catalog/lists/{standardList}/versions',
            [CatalogController::class, 'newListVersion'],
        )->middleware('permission:standard_lists.manage|catalog.manage');
        Route::post(
            '/organizations/{organization}/catalog/lists/{standardList}/versions/{version}/publish',
            [CatalogController::class, 'publishListVersion'],
        )->middleware('permission:catalog.publish');

        // --- Liste standard d'un projet. ---
        Route::get('/standard-lists', [ProjectStandardListController::class, 'overview'])->middleware('permission:standard_lists.view');
        Route::get('/projects/{project}/standard-list', [ProjectStandardListController::class, 'show'])->middleware('permission:standard_lists.view');
        Route::post(
            '/projects/{project}/standard-list/generate',
            [ProjectStandardListController::class, 'generate'],
        )->middleware('permission:standard_lists.manage');
        Route::post('/projects/{project}/standard-list', [ProjectStandardListController::class, 'save'])->middleware('permission:standard_lists.manage');
        Route::put(
            '/projects/{project}/standard-list/facilities/{facility}',
            [ProjectStandardListController::class, 'adjustFacility'],
        )->middleware('permission:standard_lists.manage');
        Route::post(
            '/projects/{project}/standard-list/{list}/publish',
            [ProjectStandardListController::class, 'publish'],
        )->middleware('permission:standard_lists.manage');
        Route::put(
            '/projects/{project}/standard-list/products/{product}/mappings',
            [ProjectStandardListController::class, 'mapProduct'],
        )->middleware('permission:standard_lists.manage');
    });
});
