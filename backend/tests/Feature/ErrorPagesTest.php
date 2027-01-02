<?php

namespace Tests\Feature;

use App\Http\Middleware\ApplyUserLocale;
use App\Services\AppSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Les pages d'erreur : en clair, dans la bonne langue, et sans secret. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return [
            [403, 'Accès refusé', 'Access denied'], [404, 'Page introuvable', 'Page not found'],
            [419, 'La page a expiré', 'The page has expired'], [429, 'Trop d’essais', 'Too many attempts'],
            [500, 'Un problème est survenu', 'Something went wrong'], [503, 'PharmaCare revient bientôt', 'PharmaCare will be back soon'],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_page_speaks_french_then_english(int $code, string $french, string $english): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/essai-erreur', fn () => abort($code, 'détail secret'));

        $this->get('/essai-erreur')->assertStatus($code)->assertSee($french)->assertSee('<a href=', false)->assertDontSee('détail secret');
        $this->withCookie(ApplyUserLocale::COOKIE, 'en')->get('/essai-erreur')->assertStatus($code)->assertSee($english)->assertDontSee($french);
    }

    public function test_an_unknown_address_keeps_the_language_and_the_site_colours(): void
    {
        // Ici les cookies ne sont pas encore ouverts : la page ouvre seule celui de la langue.
        $this->get('/adresse-qui-n-existe-pas')->assertNotFound()->assertSee('Page introuvable')->assertSee('PC_THEME', false);
        $this->withCookie(ApplyUserLocale::COOKIE, 'en')->get('/adresse-qui-n-existe-pas')->assertSee('Page not found');
        // Un faux cookie ne casse rien.
        app()->setLocale('fr');
        $this->withUnencryptedCookie(ApplyUserLocale::COOKIE, 'n-importe-quoi')->get('/adresse-qui-n-existe-pas')->assertNotFound()->assertSee('Page introuvable');
    }

    public function test_the_breakdown_page_works_without_the_database_and_hides_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/essai-panne', fn () => throw new RuntimeException('mot de passe de la base'));
        $asked = 0;
        DB::listen(function () use (&$asked): void {
            $asked++;
        });

        $this->get('/essai-panne')->assertStatus(500)->assertSee('Un problème est survenu')
            ->assertDontSee('mot de passe de la base')->assertDontSee('RuntimeException');
        $this->assertSame(0, $asked);
    }

    public function test_an_unknown_address_during_a_breakdown_still_has_its_page(): void
    {
        config(['app.debug' => false]);
        $this->mock(AppSettingsService::class)->shouldReceive('all')->andThrow(new RuntimeException('base en panne'));

        $this->get('/adresse-qui-n-existe-pas')->assertNotFound()->assertSee('Page introuvable')->assertDontSee('base en panne');
    }

    public function test_the_button_reopens_the_form_but_never_another_site(): void
    {
        Route::post('/essai-envoi', fn () => abort(419));
        $here = url('/dispensations');

        $this->post('/essai-envoi', [], ['referer' => $here])->assertStatus(419)->assertSee('<a href="'.$here.'"', false);
        $this->post('/essai-envoi', [], ['referer' => 'https://pirate.test/piege'])->assertDontSee('pirate.test');
        $this->post('/essai-envoi', [], ['referer' => rtrim(url('/'), '/').'.pirate.test/piege'])->assertDontSee('pirate.test');
    }

    public function test_the_phone_still_receives_json(): void
    {
        $this->getJson('/api/v1/adresse-qui-n-existe-pas')->assertNotFound()->assertJsonStructure(['message']);
    }
}
