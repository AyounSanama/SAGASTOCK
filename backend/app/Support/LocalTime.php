<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * L'heure du pays (Cameroun par défaut).
 *
 * La base garde toutes les heures en temps universel (UTC), et le téléphone
 * les envoie ainsi. Ici, on passe à l'heure du pays quand une personne lit
 * ou écrit une date : « aujourd'hui », les bornes d'un jour, l'affichage.
 */
class LocalTime
{
    /** Le fuseau du pays, par exemple « Africa/Douala ». */
    public static function zone(): string
    {
        return config('app.local_timezone', 'Africa/Douala');
    }

    /** Maintenant, à l'heure du pays. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone());
    }

    /**
     * Le jour d'aujourd'hui dans le pays, pour le comparer aux dates sans
     * heure (péremption, réception…), qui sont lues à minuit.
     */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::now()->toDateString());
    }

    /** Le début d'un jour du pays (2026-12-23 → 2026-12-22 23:00 UTC). */
    public static function startOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::zone())->startOfDay()->utc();
    }

    /** La fin d'un jour du pays, en temps universel. */
    public static function endOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, self::zone())->endOfDay()->utc();
    }

    /**
     * Une heure tapée sur le site (« 2026-12-23T09:30 ») devient une heure
     * universelle. Une heure qui dit déjà son fuseau, ou un texte qui n'est
     * pas une heure, reste comme elle est (la validation s'en occupe).
     */
    public static function fromForm(mixed $value): mixed
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value)) {
            return $value;
        }
        try {
            return CarbonImmutable::parse($value, self::zone())->utc()->toIso8601ZuluString();
        } catch (\Throwable) {
            return $value;
        }
    }
}
