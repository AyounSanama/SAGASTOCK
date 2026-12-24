<?php

namespace Tests\Feature;

use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** L'heure du Cameroun (UTC + 1) : « aujourd'hui », les bornes d'un jour, l'affichage. */
class LocalTimeTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_today_changes_at_midnight_in_cameroon(): void
    {
        Carbon::setTestNow('2026-12-22 22:59:00');
        $this->assertSame('2026-12-22', LocalTime::today()->toDateString());
        Carbon::setTestNow('2026-12-22 23:00:00');
        $this->assertSame('2026-12-23', LocalTime::today()->toDateString());
    }

    public function test_a_day_goes_from_midnight_to_midnight(): void
    {
        $this->assertSame('2026-12-22 23:00:00', LocalTime::startOfDay('2026-12-23')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-23 22:59:59', LocalTime::endOfDay('2026-12-23')->format('Y-m-d H:i:s'));
    }

    /** Afficher une date ne doit jamais modifier la date d'origine. */
    public function test_showing_a_date_never_changes_it(): void
    {
        $date = \Carbon\Carbon::parse('2026-12-22 23:30:00', 'UTC');
        $this->assertSame('23/12/2026 00:30', $date->local()->format('d/m/Y H:i'));
        $this->assertSame('2026-12-22 23:30', $date->format('Y-m-d H:i'));
    }

    public function test_only_a_time_typed_on_the_site_is_translated(): void
    {
        $this->assertSame('2026-12-23T08:30:00Z', LocalTime::fromForm('2026-12-23T09:30'));
        // L'heure du téléphone dit déjà son fuseau : on n'y touche pas.
        $this->assertSame('2026-12-23T08:30:00.000Z', LocalTime::fromForm('2026-12-23T08:30:00.000Z'));
        $this->assertSame('bonjour', LocalTime::fromForm('bonjour'));
        $this->assertNull(LocalTime::fromForm(null));
    }
}
