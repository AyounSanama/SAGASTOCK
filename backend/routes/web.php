<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CatalogController;
use App\Http\Controllers\Web\FundingController;
use App\Http\Controllers\Web\MissionController;
use App\Http\Controllers\Web\OrganizationController;
use App\Http\Controllers\Web\PasswordResetController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\ProjectController;
use App\Http\Controllers\Web\ProjectStandardListController;
use App\Http\Controllers\Web\ReceiptController;
use App\Http\Controllers\Web\SecurityController;
use App\Http\Controllers\Web\ModulePlaceholderController;
use App\Http\Controllers\Web\MissionConfigurationController;
use App\Http\Controllers\Web\ConfigurationWizardController;
use App\Http\Controllers\Web\ControlCenterController;
use App\Http\Controllers\Web\OrganizationConfigurationController;
use App\Http\Controllers\Web\PlatformStandardController;
use App\Http\Controllers\Web\PlatformStandardAssignmentController;
use App\Http\Controllers\Web\StockController;
use App\Http\Controllers\Web\StructureController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DispensationController;
use App\Http\Controllers\Web\InventoryController;
use App\Http\Controllers\Web\SupplyOrderController;
use App\Http\Controllers\Web\UserController as WebUserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});
// Les mots anglais du site, sans aucune donnée privée. Sans session : le navigateur peut les garder.
Route::get('/langue/en', \App\Http\Controllers\Web\EnglishTextsController::class)->withoutMiddleware('web')->name('language.en');
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    // S-09 : 60 essais par minute pour un même réseau (en plus du verrou par compte, après 5 erreurs).
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
    // La deuxième porte : le code du téléphone (mêmes 5 erreurs, même limite par réseau).
    Route::get('/two-factor-challenge', [\App\Http\Controllers\Web\TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [\App\Http\Controllers\Web\TwoFactorChallengeController::class, 'store'])->middleware('throttle:login')->name('two-factor.verify');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});
Route::middleware('auth')->group(function () {
    // Les propositions sous les barres de recherche.
    Route::get('/suggestions/{source}', \App\Http\Controllers\SuggestionController::class)->middleware('throttle:120,1')->name('suggestions');
    Route::get('/profile/notifications', [\App\Http\Controllers\Web\NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/profile/notifications/news', [\App\Http\Controllers\Web\NotificationController::class, 'news'])->name('notifications.news');
    Route::post('/profile/notifications/read-all', [\App\Http\Controllers\Web\NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('/profile/notifications/{notification}/read', [\App\Http\Controllers\Web\NotificationController::class, 'read'])->name('notifications.read');
    Route::redirect('/setup', '/configuration/organization')->name('setup.index');
    Route::get('/configuration', [ControlCenterController::class, 'show'])
        ->middleware('permission:configuration.view')->name('configuration.index');
    Route::get('/configuration/start/{flowType}', [ConfigurationWizardController::class, 'start'])
        ->whereIn('flowType', array_column(\App\Enums\ConfigurationFlowType::cases(), 'value'))
        ->middleware('permission:configuration.view')
        ->name('configuration.workflow.start');
    Route::post('/configuration/workflows/{workflow}/draft', [ConfigurationWizardController::class, 'saveDraft'])
        ->whereUuid('workflow')
        ->middleware('permission:configuration.view')
        ->name('configuration.workflow.draft');
    Route::get('/configuration/organization', [OrganizationConfigurationController::class, 'show'])->middleware('permission:configuration.view')->name('configuration.organization');
    Route::post('/configuration/organization', [OrganizationConfigurationController::class, 'save'])->middleware('permission:configuration.view')->name('configuration.organization.save');
    Route::put('/configuration/organization/{organization}', [OrganizationConfigurationController::class, 'update'])->middleware('permission:configuration.view')->name('configuration.organization.update');
    Route::delete('/configuration/organization/{organization}', [OrganizationConfigurationController::class, 'archive'])->middleware('permission:configuration.view')->name('configuration.organization.archive');
    Route::get('/configuration/platform-standards', [PlatformStandardController::class, 'index'])->middleware(['role:sago_admin', 'permission:platform_standards.view'])->name('configuration.platform-standards.index');
    Route::get('/configuration/platform-standards/organizations/{organization}', [PlatformStandardController::class, 'assist'])->middleware(['role:sago_admin', 'permission:platform_standards.view'])->name('configuration.platform-standards.organizations.assist');
    Route::get('/configuration/platform-standards/history/{configuration}', [PlatformStandardController::class, 'historyDetail'])->middleware(['role:sago_admin', 'permission:platform_standards.view'])->name('configuration.platform-standards.history.show');
    Route::post('/configuration/platform-standards/manual/preview', [PlatformStandardAssignmentController::class, 'previewManual'])->middleware(['role:sago_admin', 'permission:standards.assign'])->name('configuration.platform-standards.manual.preview');
    Route::post('/configuration/platform-standards/manual/publish', [PlatformStandardAssignmentController::class, 'publishManual'])->middleware(['role:sago_admin', 'permission:standards.assign'])->name('configuration.platform-standards.manual.publish');
    Route::post('/configuration/platform-standards/history/{configuration}/restore', [PlatformStandardAssignmentController::class, 'restoreManual'])->middleware(['role:sago_admin', 'permission:standards.assign'])->name('configuration.platform-standards.history.restore');
    Route::get('/configuration/mission', [MissionConfigurationController::class, 'show'])->middleware('permission:configuration.view')->name('configuration.mission');
    Route::post('/configuration/mission', [MissionConfigurationController::class, 'save'])->middleware('permission:configuration.view')->name('configuration.mission.save');
    Route::delete('/configuration/mission/{mission}/archive', [MissionConfigurationController::class, 'archive'])->middleware('permission:configuration.view')->name('configuration.mission.archive');
    Route::post('/configuration/mission/archived/{mission}/restore', [MissionConfigurationController::class, 'restore'])->middleware('permission:configuration.view')->name('configuration.mission.restore');
    Route::post('/configuration/users-access/accounts', [ConfigurationWizardController::class, 'storeUserAccount'])->middleware('throttle:accounts')->middleware('permission:configuration.view')->name('configuration.users.store');
    Route::post('/configuration/users-access/accounts/{user}/load', [ConfigurationWizardController::class, 'loadUserAccount'])->middleware('permission:configuration.view')->name('configuration.users.load');
    Route::get('/configuration/{step}', [ConfigurationWizardController::class, 'show'])
        ->whereIn('step', array_keys(ConfigurationWizardController::STEPS))->middleware('permission:configuration.view')->name('configuration.step');
    Route::post('/configuration/{step}', [ConfigurationWizardController::class, 'save'])
        ->whereIn('step', array_keys(ConfigurationWizardController::STEPS))->middleware('permission:configuration.view')->name('configuration.step.save');
    Route::delete('/configuration/{step}/archive', [ConfigurationWizardController::class, 'archive'])
        ->whereIn('step', array_keys(ConfigurationWizardController::STEPS))->middleware('permission:configuration.view')->name('configuration.step.archive');
    Route::post('/configuration/{step}/archived/{id}/restore', [ConfigurationWizardController::class, 'restore'])
        ->whereIn('step', array_keys(ConfigurationWizardController::STEPS))->middleware('permission:configuration.view')->name('configuration.step.restore');
    Route::get('/control-center', [ControlCenterController::class, 'show'])->middleware('permission:configuration.view')->name('control-center');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/sago/dashboard', [DashboardController::class, 'index'])->middleware('role:sago_admin')->name('sago.dashboard');
    Route::get('/projects', [ProjectController::class, 'home'])->middleware('permission:projects.view')->name('modules.projects');
    // Les produits de l'organisation : lire avec « voir », changer avec « gérer ».
    Route::controller(\App\Http\Controllers\Web\ProductController::class)->prefix('/projects/products')->name('projects.products.')->group(function (): void {
        Route::middleware('permission:products.view')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/excel', 'export')->name('export');
        });
        Route::middleware('permission:products.manage')->group(function (): void {
            Route::get('/import', 'showImport')->name('import');
            Route::post('/import', 'previewImport')->middleware('throttle:20,1')->name('import.preview');
            Route::post('/import/confirm', 'confirmImport')->name('import.confirm');
            Route::delete('/import', 'cancelImport')->name('import.cancel');
            Route::post('/', 'store')->name('store');
            Route::put('/{product}', 'update')->name('update');
            Route::delete('/{product}', 'archive')->name('archive');
            Route::post('/{id}/restore', 'restore')->name('restore');
        });
    });
    Route::get('/projects/medical-references', [\App\Http\Controllers\Web\MedicalReferenceController::class, 'show'])->middleware('permission:standard_lists.view')->name('projects.medical-references');
    Route::post('/projects/medical-references/care-levels', [\App\Http\Controllers\Web\MedicalReferenceController::class, 'storeCareLevel'])->middleware('permission:standard_lists.manage')->name('projects.medical-references.care-levels.store');
    Route::delete('/projects/medical-references/care-levels/{reference}', [\App\Http\Controllers\Web\MedicalReferenceController::class, 'archiveCareLevel'])->middleware('permission:standard_lists.manage')->name('projects.medical-references.care-levels.archive');
    Route::post('/projects/medical-references/{type}', [\App\Http\Controllers\Web\MedicalReferenceController::class, 'storeReference'])->whereIn('type', ['target_population', 'pathology'])->middleware('permission:standard_lists.manage')->name('projects.medical-references.store');
    Route::get('/projects/{project}/medical-configuration', [\App\Http\Controllers\Web\ProjectMedicalConfigurationController::class, 'show'])->middleware('permission:projects.view')->name('projects.medical-configuration');
    Route::put('/projects/{project}/medical-configuration', [\App\Http\Controllers\Web\ProjectMedicalConfigurationController::class, 'update'])->middleware('permission:standard_lists.manage')->name('projects.medical-configuration.update');
    Route::get('/projects/{project}/standard-list', [ProjectStandardListController::class, 'show'])->middleware('permission:standard_lists.view')->name('projects.standard-list.show');
    Route::post('/projects/{project}/standard-list/generate', [ProjectStandardListController::class, 'generate'])->middleware('permission:standard_lists.manage')->name('projects.standard-list.generate');
    Route::post('/projects/{project}/standard-list', [ProjectStandardListController::class, 'save'])->middleware('permission:standard_lists.manage')->name('projects.standard-list.save');
    Route::get('/projects/{project}/standard-list/facilities/{facility}', [ProjectStandardListController::class, 'facility'])->middleware('permission:standard_lists.view')->name('projects.standard-list.facility');
    Route::put('/projects/{project}/standard-list/facilities/{facility}', [ProjectStandardListController::class, 'adjustFacility'])->middleware('permission:standard_lists.manage')->name('projects.standard-list.facility.update');
    Route::post('/projects/{project}/standard-list/{list}/publish', [ProjectStandardListController::class, 'publish'])->middleware('permission:standard_lists.manage')->name('projects.standard-list.publish');
    Route::get('/missions', [MissionController::class, 'home'])->middleware('permission:missions.view')->name('modules.missions');
    // AM-172 — « Ma Coordination » : validation, refus, suspension des FOSA et des comptes.
    Route::middleware('permission:missions.view')->prefix('coordination')->name('coordination.')->group(function (): void {
        Route::post('/facilities/{facility}/validate', [\App\Http\Controllers\Web\CoordinationController::class, 'validateFacility'])->name('facilities.validate');
        Route::post('/facilities/{facility}/refuse', [\App\Http\Controllers\Web\CoordinationController::class, 'refuseFacility'])->name('facilities.refuse');
        Route::post('/facilities/{facility}/suspend', [\App\Http\Controllers\Web\CoordinationController::class, 'suspendFacility'])->name('facilities.suspend');
        Route::post('/facilities/{facility}/reactivate', [\App\Http\Controllers\Web\CoordinationController::class, 'reactivateFacility'])->name('facilities.reactivate');
        Route::post('/accounts/{user}/suspend', [\App\Http\Controllers\Web\CoordinationController::class, 'suspendAccount'])->name('accounts.suspend');
        Route::post('/accounts/{user}/reactivate', [\App\Http\Controllers\Web\CoordinationController::class, 'reactivateAccount'])->name('accounts.reactivate');
        Route::post('/accounts/{user}/unlock', [\App\Http\Controllers\Web\CoordinationController::class, 'unlockAccount'])->name('accounts.unlock');
        // Lot D3 : activer ou désactiver un droit des Admin Projet d'un projet.
        Route::put('/projects/{project}/rights/{key}', [\App\Http\Controllers\Web\SettingsController::class, 'projectRight'])->name('projects.right');
    });
    Route::get('/funding', [FundingController::class, 'home'])->middleware('permission:funding.view')->name('modules.funding');
    Route::get('/health-facilities', [StructureController::class, 'home'])->middleware('permission:health_facilities.view')->name('modules.health-facilities');
    Route::get('/dispensing-sites', [StructureController::class, 'sites'])->middleware('permission:dispensing_sites.view')->name('modules.dispensing-sites');
    Route::get('/users', [WebUserController::class, 'index'])->middleware('permission:users.view')->name('users.index');
    Route::get('/standard-lists', [ProjectStandardListController::class, 'home'])->middleware('permission:standard_lists.view')->name('modules.standard-lists');
    Route::get('/kits', [CatalogController::class, 'home'])->defaults('section', 'kits')->middleware('permission:kits.manage')->name('modules.kits');
    Route::get('/products', [CatalogController::class, 'home'])->defaults('section', 'products')->middleware('permission:products.view')->name('modules.products');
    Route::get('/stocks', [StockController::class, 'home'])->middleware('permission:stocks.view')->name('modules.stocks');
    Route::get('/receipts', [ReceiptController::class, 'home'])->middleware('permission:receipts.view')->name('modules.receipts');
    Route::get('/dispensations', [DispensationController::class, 'index'])->middleware('permission:dispensing.view')->name('modules.dispensing');
    Route::get('/inventories', [InventoryController::class, 'index'])->middleware('permission:inventories.view')->name('modules.inventories');
    Route::get('/orders', [SupplyOrderController::class, 'index'])->middleware('permission:orders.view')->name('modules.orders');
    // Les rapports opérationnels : les mêmes chiffres que le téléphone.
    // Les analyses du stock : consommation moyenne, mois de stock, ruptures.
    Route::get('/analyses', [\App\Http\Controllers\Web\StockAnalysisController::class, 'index'])->middleware('permission:reports.view')->name('modules.analyses');
    Route::get('/analyses/peremptions', [\App\Http\Controllers\Web\StockAnalysisController::class, 'expiries'])->middleware('permission:reports.view')->name('modules.analyses.expiries');
    Route::get('/reports', [\App\Http\Controllers\Web\OperationalReportController::class, 'index'])->middleware('permission:reports.view')->name('modules.reports');
    // Les rapports par période : aperçu à imprimer (PDF) et fichiers Excel, Word, CSV.
    Route::get('/reports/print', [\App\Http\Controllers\Web\OperationalReportController::class, 'print'])->middleware('permission:reports.view')->name('modules.reports.print');
    Route::get('/reports/export', [\App\Http\Controllers\Web\OperationalReportController::class, 'export'])->middleware('permission:reports.view')->name('modules.reports.export');
    Route::get('/synchronization', [\App\Http\Controllers\Web\SynchronizationController::class, 'index'])->middleware('permission:synchronization.view')->name('modules.synchronization');
    Route::get('/settings', [ModulePlaceholderController::class, 'show'])->defaults('module', 'settings')->middleware('permission:settings.view')->name('modules.settings');
    Route::get('/project-settings', [ModulePlaceholderController::class, 'show'])->defaults('module', 'project-settings')->middleware('permission:project_settings.view')->name('modules.project-settings');
    Route::get('/site-settings', [ModulePlaceholderController::class, 'show'])->defaults('module', 'site-settings')->middleware('permission:site_settings.view')->name('modules.site-settings');
    Route::get('/activity-log', [ModulePlaceholderController::class, 'show'])->defaults('module', 'activity-log')->middleware('permission:activity_logs.view')->name('modules.activity-log');
    Route::get('/activity-log-local', [ModulePlaceholderController::class, 'show'])->defaults('module', 'activity-log-local')->middleware('permission:activity_logs.view_local')->name('modules.activity-log-local');
    Route::get('/security', [SecurityController::class, 'index'])->middleware('permission:roles.manage')->name('security.index');
    Route::post('/security/roles', [SecurityController::class, 'store'])->middleware('permission:roles.manage')->name('security.roles.store');
    Route::put('/security/roles/{role}', [SecurityController::class, 'update'])->middleware('permission:roles.manage')->name('security.roles.update');
    Route::delete('/security/roles/{role}', [SecurityController::class, 'destroy'])->middleware('permission:roles.manage')->name('security.roles.destroy');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile/locale', [ProfileController::class, 'setLocale'])->name('profile.locale');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // La page Paramètres : apparence, langue et double authentification.
    Route::get('/profile/settings', [\App\Http\Controllers\Web\SettingsController::class, 'show'])->name('settings.show');
    // Lot D4 : l'Admin Projet active ou désactive un droit d'une de ses FOSA.
    Route::put('/profile/rights/sites/{site}/{key}', [\App\Http\Controllers\Web\SettingsController::class, 'siteRight'])->name('settings.sites.right');
    Route::put('/profile/rights/agents/{user}/{key}', [\App\Http\Controllers\Web\SettingsController::class, 'agentRight'])->name('settings.agents.right');
    Route::post('/profile/theme', [\App\Http\Controllers\Web\SettingsController::class, 'theme'])->name('settings.theme');
    // Si on recharge la page après un formulaire, on revient simplement aux Paramètres.
    Route::get('/profile/two-factor/{step?}', fn () => redirect()->route('settings.show'));
    // 6 essais par minute : personne ne peut deviner le mot de passe ou le code par ici.
    Route::middleware('throttle:6,1')->group(function () {
        Route::post('/profile/two-factor', [\App\Http\Controllers\Web\SettingsController::class, 'startTwoFactor'])->name('settings.two-factor.start');
        Route::post('/profile/two-factor/confirm', [\App\Http\Controllers\Web\SettingsController::class, 'confirmTwoFactor'])->name('settings.two-factor.confirm');
        Route::post('/profile/two-factor/recovery-codes', [\App\Http\Controllers\Web\SettingsController::class, 'recoveryCodes'])->name('settings.two-factor.recovery');
        Route::delete('/profile/two-factor', [\App\Http\Controllers\Web\SettingsController::class, 'disableTwoFactor'])->name('settings.two-factor.disable');
    });
    // Réservé à l'Admin Sago : les réglages de toute l'application et le journal d'audit.
    Route::middleware('role:sago_admin')->group(function () {
        Route::put('/sago/application-settings', [\App\Http\Controllers\Web\SettingsController::class, 'application'])->name('settings.application');
        // Lot D2 : activer ou désactiver un droit d'une Coordination.
        Route::put('/sago/coordinations/{mission}/rights/{key}', [\App\Http\Controllers\Web\SettingsController::class, 'coordinationRight'])->name('sago.coordinations.right');
        Route::get('/sago/audit', [\App\Http\Controllers\Web\AuditTrailController::class, 'index'])->middleware('permission:audit.view')->name('sago.audit');
        Route::post('/sago/coordinations/{mission}/restore', [OrganizationConfigurationController::class, 'restoreCoordination'])->name('sago.coordinations.restore');
        // Depuis le journal : débloquer, désactiver ou réactiver un compte Coordination.
        Route::post('/sago/accounts/{user}/unlock', [\App\Http\Controllers\Web\CoordinationController::class, 'unlockAccount'])->name('sago.accounts.unlock');
        Route::post('/sago/accounts/{user}/suspend', [\App\Http\Controllers\Web\CoordinationController::class, 'suspendAccount'])->name('sago.accounts.suspend');
        Route::post('/sago/accounts/{user}/reactivate', [\App\Http\Controllers\Web\CoordinationController::class, 'reactivateAccount'])->name('sago.accounts.reactivate');
    });
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::delete('/profile/devices/{device}', [ProfileController::class, 'revoke'])->name('profile.devices.revoke');
    Route::delete('/profile/sessions/{session}', [ProfileController::class, 'revokeSession'])->name('profile.sessions.revoke');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    // Comptes : mêmes droits que l'API. L'Admin Projet gère les comptes de ses FOSA
    // (modifier, archiver, restaurer, nouveau mot de passe), décision du 22/12/2026.
    Route::get('/users/create', [WebUserController::class, 'create'])->middleware('permission:users.manage|users.create_site_admin')->name('users.create');
    Route::get('/users/archived', [WebUserController::class, 'archived'])->middleware('permission:users.view')->name('users.archived');
    Route::get('/users/archived/{user}', [WebUserController::class, 'showArchived'])->middleware('permission:users.view')->name('users.archived.show');
    Route::post('/users/archived/{user}/restore', [WebUserController::class, 'restore'])->middleware('permission:users.manage|users.update_site_admin')->name('users.restore');
    Route::post('/users', [AuthController::class, 'createUser'])->middleware('throttle:accounts')->middleware('permission:users.manage|users.create_site_admin')->name('users.store');
    Route::get('/users/{user}', [WebUserController::class, 'show'])->middleware('permission:users.view')->name('users.show');
    Route::get('/users/{user}/edit', [WebUserController::class, 'edit'])->middleware('permission:users.manage|users.update_site_admin')->name('users.edit');
    Route::put('/users/{user}', [WebUserController::class, 'update'])->middleware('permission:users.manage|users.update_site_admin')->name('users.update');
    Route::delete('/users/{user}', [WebUserController::class, 'destroy'])->middleware('permission:users.manage|users.suspend_site_admin')->name('users.destroy');
    Route::post('/users/{user}/reset-password', [AuthController::class, 'resetUserPassword'])->middleware('permission:users.manage|users.update_site_admin')->name('users.reset-password');
    Route::delete('/users/{user}/two-factor', [AuthController::class, 'resetTwoFactor'])->middleware('permission:users.manage')->name('users.two-factor.reset');
});
Route::middleware('auth')->group(function () {
    Route::get('/organizations', [OrganizationController::class, 'index'])->middleware('permission:organizations.view')->name('organizations.index');
    Route::post('/organizations/archived/{organization}/restore', [OrganizationController::class, 'restore'])->middleware('permission:organizations.manage')->name('organizations.restore');
    Route::post('/organizations', [OrganizationController::class, 'store'])->middleware('permission:organizations.manage')->name('organizations.store');
    Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])->middleware('permission:organizations.manage')->name('organizations.update');
    Route::delete('/organizations/{organization}', [OrganizationController::class, 'destroy'])->middleware('permission:organizations.manage')->name('organizations.destroy');
    Route::post('/countries', [MissionController::class, 'storeCountry'])->name('countries.store');
    Route::get('/organizations/{organization}/missions', [MissionController::class, 'index'])->name('organizations.missions.index');
    Route::get('/organizations/{organization}/missions/{mission}', [MissionController::class, 'show'])->name('organizations.missions.show');
    Route::post('/organizations/{organization}/missions', [MissionController::class, 'store'])->name('organizations.missions.store');
    Route::put('/organizations/{organization}/missions/{mission}', [MissionController::class, 'update'])->name('organizations.missions.update');
    Route::delete('/organizations/{organization}/missions/{mission}', [MissionController::class, 'destroy'])->name('organizations.missions.destroy');
    Route::post('/organizations/{organization}/missions/archived/{mission}/restore', [MissionController::class, 'restore'])->name('organizations.missions.restore');
    Route::get('/organizations/{organization}/projects', [ProjectController::class, 'index'])->name('organizations.projects.index');
    Route::post('/organizations/{organization}/projects', [ProjectController::class, 'store'])->name('organizations.projects.store');
    Route::put('/organizations/{organization}/projects/{project}', [ProjectController::class, 'update'])->name('organizations.projects.update');
    Route::delete('/organizations/{organization}/projects/{project}', [ProjectController::class, 'destroy'])->name('organizations.projects.destroy');
    Route::post('/organizations/{organization}/projects/archived/{project}/restore', [ProjectController::class, 'restore'])->name('organizations.projects.restore');
    Route::get('/organizations/{organization}/projects/{project}/funding', [FundingController::class, 'index'])->name('organizations.projects.funding.index');
    Route::post('/organizations/{organization}/donors', [FundingController::class, 'storeDonor'])->name('organizations.donors.store');
    Route::post('/organizations/{organization}/programs', [FundingController::class, 'storeProgram'])->name('organizations.programs.store');
    Route::put('/organizations/{organization}/donors/{donor}', [FundingController::class, 'updateDonor'])->name('organizations.donors.update');
    Route::delete('/organizations/{organization}/donors/{donor}', [FundingController::class, 'archiveDonor'])->name('organizations.donors.destroy');
    Route::post('/organizations/{organization}/donors/archived/{donor}/restore', [FundingController::class, 'restoreDonor'])->name('organizations.donors.restore');
    Route::put('/organizations/{organization}/programs/{program}', [FundingController::class, 'updateProgram'])->name('organizations.programs.update');
    Route::delete('/organizations/{organization}/programs/{program}', [FundingController::class, 'archiveProgram'])->name('organizations.programs.destroy');
    Route::post('/organizations/{organization}/programs/archived/{program}/restore', [FundingController::class, 'restoreProgram'])->name('organizations.programs.restore');
    Route::post('/organizations/{organization}/projects/{project}/donors', [FundingController::class, 'attachDonor'])->name('organizations.projects.donors.attach');
    Route::post('/organizations/{organization}/projects/{project}/programs', [FundingController::class, 'attachProgram'])->name('organizations.projects.programs.attach');
    Route::delete('/organizations/{organization}/projects/{project}/donors/{donor}', [FundingController::class, 'detachDonor'])->name('organizations.projects.donors.detach');
    Route::delete('/organizations/{organization}/projects/{project}/programs/{program}', [FundingController::class, 'detachProgram'])->name('organizations.projects.programs.detach');
    Route::get('/organizations/{organization}/structures', [StructureController::class, 'index'])->name('organizations.structures.index');
    Route::get('/organizations/{organization}/facilities/create', [StructureController::class, 'createFacility'])->name('organizations.facilities.create');
    Route::post('/organizations/{organization}/facilities', [StructureController::class, 'storeFacility'])->name('organizations.facilities.store');
    Route::put('/organizations/{organization}/facilities/{facility}', [StructureController::class, 'updateFacility'])->name('organizations.facilities.update');
    Route::delete('/organizations/{organization}/facilities/{facility}', [StructureController::class, 'archiveFacility'])->name('organizations.facilities.destroy');
    Route::post('/organizations/{organization}/facilities/archived/{facility}/restore', [StructureController::class, 'restoreFacility'])->name('organizations.facilities.restore');
    Route::post('/organizations/{organization}/facilities/{facility}/departments', [StructureController::class, 'storeDepartment'])->name('organizations.facilities.departments.store');
    Route::put('/organizations/{organization}/facilities/{facility}/departments/{department}', [StructureController::class, 'updateDepartment'])->name('organizations.facilities.departments.update');
    Route::delete('/organizations/{organization}/facilities/{facility}/departments/{department}', [StructureController::class, 'archiveDepartment'])->name('organizations.facilities.departments.destroy');
    Route::post('/organizations/{organization}/facilities/{facility}/departments/archived/{department}/restore', [StructureController::class, 'restoreDepartment'])->name('organizations.facilities.departments.restore');
    Route::post('/organizations/{organization}/facilities/{facility}/pharmacies', [StructureController::class, 'storePharmacy'])->name('organizations.facilities.pharmacies.store');
    Route::put('/organizations/{organization}/facilities/{facility}/pharmacies/{pharmacy}', [StructureController::class, 'updatePharmacy'])->name('organizations.facilities.pharmacies.update');
    Route::delete('/organizations/{organization}/facilities/{facility}/pharmacies/{pharmacy}', [StructureController::class, 'archivePharmacy'])->name('organizations.facilities.pharmacies.destroy');
    Route::post('/organizations/{organization}/facilities/{facility}/pharmacies/archived/{pharmacy}/restore', [StructureController::class, 'restorePharmacy'])->name('organizations.facilities.pharmacies.restore');
    Route::post('/organizations/{organization}/facilities/{facility}/sites', [StructureController::class, 'storeSite'])->name('organizations.facilities.sites.store');
    Route::post('/organizations/{organization}/dispensing-sites', [StructureController::class, 'storeWorkspaceSite'])->name('organizations.dispensing-sites.store');
    Route::put('/organizations/{organization}/facilities/{facility}/sites/{site}', [StructureController::class, 'updateSite'])->name('organizations.facilities.sites.update');
    Route::delete('/organizations/{organization}/facilities/{facility}/sites/{site}', [StructureController::class, 'archiveSite'])->name('organizations.facilities.sites.destroy');
    Route::post('/organizations/{organization}/facilities/{facility}/sites/archived/{site}/restore', [StructureController::class, 'restoreSite'])->name('organizations.facilities.sites.restore');
    Route::put('/organizations/{organization}/module-activations', [StructureController::class, 'activation'])->name('organizations.module-activations.update');
    Route::get('/organizations/{organization}/catalog', [CatalogController::class, 'index'])->name('organizations.catalog.index');
    Route::get('/organizations/{o}/catalog/products/create', [CatalogController::class, 'createProduct'])->name('organizations.catalog.products.create');
    Route::get('/organizations/{organization}/stocks', [StockController::class, 'index'])->name('organizations.stocks.index');
    Route::get('/organizations/{organization}/stocks/movements/create', [StockController::class, 'createMovement'])->name('organizations.stocks.movements.create');
    Route::post('/organizations/{organization}/stocks/movements', [StockController::class, 'storeMovement'])->name('organizations.stocks.movements.store');
    Route::post('/organizations/{organization}/stocks/movements/{movement}/compensate', [StockController::class, 'compensate'])->name('organizations.stocks.movements.compensate');
    Route::post('/organizations/{organization}/stocks/balances/{balance}/correct', [StockController::class, 'correct'])->name('organizations.stocks.balances.correct');
    Route::post('/organizations/{organization}/stocks/transfers', [StockController::class, 'storeTransfer'])->name('organizations.stocks.transfers.store');
    Route::post('/organizations/{organization}/stocks/transfers/{transfer}/dispatch', [StockController::class, 'dispatchTransfer'])->name('organizations.stocks.transfers.dispatch');
    Route::post('/organizations/{organization}/stocks/transfers/{transfer}/receive', [StockController::class, 'receiveTransfer'])->name('organizations.stocks.transfers.receive');
    Route::post('/organizations/{organization}/stocks/holds', [StockController::class, 'storeHold'])->name('organizations.stocks.holds.store');
    Route::post('/organizations/{organization}/stocks/holds/{hold}/release', [StockController::class, 'releaseHold'])->name('organizations.stocks.holds.release');
    Route::post('/organizations/{organization}/patients', [DispensationController::class, 'storePatient'])->name('organizations.patients.store');
    Route::post('/organizations/{organization}/patients/complete', [DispensationController::class, 'completePatient'])->name('organizations.patients.complete');
    Route::post('/organizations/{organization}/prescriptions', [DispensationController::class, 'storePrescription'])->name('organizations.prescriptions.store');
    Route::get('/organizations/{organization}/prescriptions/{prescription}/photo', [DispensationController::class, 'prescriptionPhoto'])->name('organizations.prescriptions.photo');
    Route::get('/organizations/{organization}/dispensations/{dispensation}/photo', [DispensationController::class, 'dispensationPhoto'])->name('organizations.dispensations.photo');
    Route::post('/organizations/{organization}/prescriptions/{prescription}/validate', [DispensationController::class, 'validatePrescription'])->name('organizations.prescriptions.validate');
    Route::post('/organizations/{organization}/dispensations', [DispensationController::class, 'storeDispensation'])->name('organizations.dispensations.store');
    Route::post('/organizations/{organization}/dispensations/{dispensation}/return', [DispensationController::class, 'returnDispensation'])->name('organizations.dispensations.return');
    Route::post('/organizations/{organization}/inventories', [InventoryController::class, 'store'])->name('organizations.inventories.store');
    Route::post('/organizations/{organization}/inventories/{inventory}/start', [InventoryController::class, 'start'])->name('organizations.inventories.start');
    Route::post('/organizations/{organization}/inventories/{inventory}/reopen', [InventoryController::class, 'reopen'])->name('organizations.inventories.reopen');
    Route::put('/organizations/{organization}/inventories/{inventory}/count', [InventoryController::class, 'count'])->name('organizations.inventories.count');
    Route::post('/organizations/{organization}/inventories/{inventory}/submit', [InventoryController::class, 'submit'])->name('organizations.inventories.submit');
    Route::post('/organizations/{organization}/inventories/{inventory}/validate', [InventoryController::class, 'validateInventory'])->name('organizations.inventories.validate');
    Route::get('/organizations/{organization}/inventories/{inventory}/export', [InventoryController::class, 'export'])->name('organizations.inventories.export');
    Route::post('/organizations/{organization}/orders', [SupplyOrderController::class, 'store'])->name('organizations.orders.store');
    Route::post('/organizations/{organization}/orders/{order}/submit', [SupplyOrderController::class, 'submit'])->name('organizations.orders.submit');
    Route::post('/organizations/{organization}/orders/{order}/decision', [SupplyOrderController::class, 'decide'])->name('organizations.orders.decision');
    Route::post('/organizations/{organization}/orders/{order}/prepare', [SupplyOrderController::class, 'prepare'])->name('organizations.orders.prepare');
    Route::get('/organizations/{organization}/receipts', [ReceiptController::class, 'index'])->name('organizations.receipts.index');
    Route::post('/organizations/{organization}/receipts', [ReceiptController::class, 'store'])->name('organizations.receipts.store');
    Route::get('/organizations/{organization}/receipts/{receipt}', [ReceiptController::class, 'show'])->name('organizations.receipts.show');
    Route::post('/organizations/{organization}/receipts/{receipt}/validate', [ReceiptController::class, 'validateReceipt'])->name('organizations.receipts.validate');
    Route::post('/organizations/{organization}/receipts/{receipt}/refuse', [ReceiptController::class, 'refuse'])->name('organizations.receipts.refuse');
    Route::post('/organizations/{o}/catalog/references', [CatalogController::class, 'storeReference'])->name('organizations.catalog.references.store');
    Route::put('/organizations/{o}/catalog/references/{m}', [CatalogController::class, 'updateReference'])->name('organizations.catalog.references.update');
    Route::delete('/organizations/{o}/catalog/references/{m}', [CatalogController::class, 'archiveReference'])->name('organizations.catalog.references.destroy');
    Route::post('/organizations/{o}/catalog/references/archived/{id}/restore', [CatalogController::class, 'restoreReference'])->name('organizations.catalog.references.restore');
    Route::post('/organizations/{o}/catalog/suppliers', [CatalogController::class, 'storeSupplier'])->name('organizations.catalog.suppliers.store');
    Route::put('/organizations/{o}/catalog/suppliers/{m}', [CatalogController::class, 'updateSupplier'])->name('organizations.catalog.suppliers.update');
    Route::delete('/organizations/{o}/catalog/suppliers/{m}', [CatalogController::class, 'archiveSupplier'])->name('organizations.catalog.suppliers.destroy');
    Route::post('/organizations/{o}/catalog/suppliers/archived/{id}/restore', [CatalogController::class, 'restoreSupplier'])->name('organizations.catalog.suppliers.restore');
    Route::post('/organizations/{o}/catalog/products', [CatalogController::class, 'storeProduct'])->name('organizations.catalog.products.store');
    Route::put('/organizations/{o}/catalog/products/{m}', [CatalogController::class, 'updateProduct'])->name('organizations.catalog.products.update');
    Route::delete('/organizations/{o}/catalog/products/{m}', [CatalogController::class, 'archiveProduct'])->name('organizations.catalog.products.destroy');
    Route::post('/organizations/{o}/catalog/products/archived/{id}/restore', [CatalogController::class, 'restoreProduct'])->name('organizations.catalog.products.restore');
    Route::post('/organizations/{o}/catalog/batches', [CatalogController::class, 'storeBatch'])->name('organizations.catalog.batches.store');
    Route::put('/organizations/{o}/catalog/batches/{m}', [CatalogController::class, 'updateBatch'])->name('organizations.catalog.batches.update');
    Route::delete('/organizations/{o}/catalog/batches/{m}', [CatalogController::class, 'archiveBatch'])->name('organizations.catalog.batches.destroy');
    Route::post('/organizations/{o}/catalog/batches/archived/{id}/restore', [CatalogController::class, 'restoreBatch'])->name('organizations.catalog.batches.restore');
    Route::post('/organizations/{o}/catalog/kits', [CatalogController::class, 'storeKit'])->name('organizations.catalog.kits.store');
    Route::put('/organizations/{o}/catalog/kits/{m}', [CatalogController::class, 'updateKit'])->name('organizations.catalog.kits.update');
    Route::delete('/organizations/{o}/catalog/kits/{m}', [CatalogController::class, 'archiveKit'])->name('organizations.catalog.kits.destroy');
    Route::post('/organizations/{o}/catalog/kits/archived/{id}/restore', [CatalogController::class, 'restoreKit'])->name('organizations.catalog.kits.restore');
    Route::post('/organizations/{o}/catalog/lists', [CatalogController::class, 'storeList'])->name('organizations.catalog.lists.store');
    Route::put('/organizations/{o}/catalog/lists/{m}', [CatalogController::class, 'updateList'])->name('organizations.catalog.lists.update');
    Route::delete('/organizations/{o}/catalog/lists/{m}', [CatalogController::class, 'archiveList'])->name('organizations.catalog.lists.destroy');
    Route::post('/organizations/{o}/catalog/lists/archived/{id}/restore', [CatalogController::class, 'restoreList'])->name('organizations.catalog.lists.restore');
    Route::post('/organizations/{o}/catalog/lists/{list}/versions', [CatalogController::class, 'newVersion'])->name('organizations.catalog.lists.versions.store');
    Route::post('/organizations/{o}/catalog/lists/{list}/versions/{version}/publish', [CatalogController::class, 'publish'])->name('organizations.catalog.lists.versions.publish');
    Route::get('/organizations/{o}/catalog/products/export', [CatalogController::class, 'exportProducts'])->name('organizations.catalog.products.export');
    Route::get('/organizations/{o}/catalog/products/export-xlsx', [CatalogController::class, 'exportProductsExcel'])->name('organizations.catalog.products.export-xlsx');
});
