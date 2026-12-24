<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\User;

/** Le gardien des réglages de toute l'application. */
class AppSettingsService
{
    /** Les apparences possibles : clair, sombre, ou comme l'appareil. */
    public const THEMES = ['light', 'dark', 'system'];

    /** Les valeurs de départ, quand personne n'a encore rien choisi. */
    public const DEFAULTS = [
        'default_locale' => 'fr',
        'default_theme' => 'light',
        // Éteint au départ : l'allumer demande un nouveau code à tout le monde.
        'two_factor_required' => '0',
    ];

    /** Tous les réglages, avec les valeurs de départ pour ceux qui manquent. */
    public function all(): array
    {
        return array_replace(self::DEFAULTS, AppSetting::query()
            ->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all());
    }

    /** Est-ce que la double authentification est obligatoire pour tout le monde ? */
    public function twoFactorRequired(): bool
    {
        return $this->all()['two_factor_required'] === '1';
    }

    /** L'apparence d'une personne : son choix, sinon celui de l'application. */
    public function themeFor(?User $user): string
    {
        $theme = $user?->theme_preference ?: $this->all()['default_theme'];

        // Une valeur inconnue ne casse rien : on revient au mode clair.
        return in_array($theme, self::THEMES, true) ? $theme : 'light';
    }

    /** On enregistre les nouveaux réglages. Un nom inconnu est ignoré. */
    public function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            AppSetting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }
    }
}
