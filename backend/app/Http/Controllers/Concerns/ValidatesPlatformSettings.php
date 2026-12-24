<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Contrôle les réglages de la plateforme avant de les enregistrer. */
trait ValidatesPlatformSettings
{
    /** Vérifie les réglages, selon leur famille. */
    private function validatedSettings(Request $request, string $category): array
    {
        $rules = match ($category) {
            'general' => [
                'settings.default_language' => ['required', 'string', 'max:10'],
                'settings.additional_languages' => ['nullable', 'array'],
                'settings.additional_languages.*' => ['string', 'max:10'],
                'settings.timezone' => ['required', 'timezone:all'],
                'settings.locale' => ['required', Rule::in(['fr_FR', 'en_US', 'es_ES', 'pt_PT'])],
                'settings.date_format' => ['required', Rule::in(['d/m/Y', 'Y-m-d', 'm/d/Y'])],
                'settings.time_format' => ['required', Rule::in(['H:i', 'h:i A'])],
            ],
            'access' => [
                'settings.allowed_profiles' => ['required', 'array', 'min:1'],
                'settings.allowed_profiles.*' => [Rule::in(['ADMIN_COORDINATION', 'ADMIN_PROJECT', 'ADMIN_SITE'])],
            ],
            'security' => [
                'settings.session_duration_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
                'settings.logout_after_inactivity' => ['required', 'boolean'],
                'settings.maximum_login_attempts' => ['required', 'integer', 'min:1', 'max:20'],
                'settings.temporary_lock_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
                'settings.authentication_policy' => ['required', Rule::in(['standard', 'strict'])],
            ],
            'synchronization' => [
                'settings.automatic_sync' => ['required', 'boolean'],
                'settings.sync_on_reconnect' => ['required', 'boolean'],
                'settings.offline_enabled' => ['required', 'boolean'],
                'settings.configuration_download' => ['required', Rule::in(['automatic', 'manual'])],
                'settings.sync_interval_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            ],
            'platform' => [
                'settings.notifications_enabled' => ['required', 'boolean'],
                'settings.maintenance_messages' => ['required', 'boolean'],
                'settings.default_page_size' => ['required', 'integer', Rule::in([10, 25, 50])],
                'settings.support_contact_visible' => ['required', 'boolean'],
            ],
        };

        return (array) $request->validate($rules)['settings'];
    }
}
