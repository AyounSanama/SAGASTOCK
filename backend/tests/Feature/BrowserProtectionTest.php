<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Vérifie les protections du navigateur et les réglages de production (lot F4). */
class BrowserProtectionTest extends TestCase
{
    use RefreshDatabase;

    /** La page porte la règle, et chaque script écrit dans la page porte le mot secret, nouveau à chaque fois. */
    public function test_a_page_only_runs_our_scripts(): void
    {
        $first = $this->get('/login')->assertOk();
        $policy = (string) $first->headers->get('Content-Security-Policy');

        $this->assertSame(1, preg_match("/script-src 'self' 'nonce-([A-Za-z0-9]{40})';/", $policy, $found));
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringContainsString("frame-ancestors 'self'", $policy);

        preg_match_all('/<script\b[^>]*>/', (string) $first->getContent(), $scripts);
        $this->assertNotEmpty($scripts[0]);
        foreach ($scripts[0] as $script) {
            $this->assertStringContainsString("nonce=\"{$found[1]}\"", $script);
        }

        $this->assertNotSame($policy, $this->get('/login')->headers->get('Content-Security-Policy'));
    }

    /** Un script sans mot secret, ou écrit dans un bouton, serait bloqué : on refuse d'en ajouter. */
    public function test_no_view_contains_code_the_browser_would_block(): void
    {
        foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $view) {
            $source = $view->getContents();
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=\s*["\']/', $source, $view->getRelativePathname().' : code écrit dans un bouton');
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*(nonce=|application\/json))/', $source, $view->getRelativePathname().' : script sans « nonce »');
            $this->assertDoesNotMatchRegularExpression('/javascript:/i', $source, $view->getRelativePathname());
        }
    }

    /** Un essai peut signaler sans bloquer ; l'API ne charge rien. */
    public function test_policy_depends_on_the_kind_of_answer(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        config(['security.csp_report_only' => true]);
        $page = $this->get('/login')->assertHeaderMissing('Content-Security-Policy');
        $this->assertNotNull($page->headers->get('Content-Security-Policy-Report-Only'));
    }

    /** Aucun autre site ne peut lire l'API, sauf s'il est dans la liste. */
    public function test_other_websites_cannot_read_the_api(): void
    {
        $this->getJson('/api/v1/health', ['Origin' => 'https://pirate.example'])->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');
        $this->options('/api/v1/auth/login', [], ['Origin' => 'https://pirate.example', 'Access-Control-Request-Method' => 'POST'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');

        config(['cors.allowed_origins' => ['https://ami.example', 'https://autre.example']]);
        $this->getJson('/api/v1/health', ['Origin' => 'https://ami.example'])->assertHeader('Access-Control-Allow-Origin', 'https://ami.example');
        $this->getJson('/api/v1/health', ['Origin' => 'https://pirate.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    /** On ne croit « je suis en HTTPS » que si cela vient du portier connu. */
    public function test_only_the_known_proxy_is_believed(): void
    {
        Route::get('/essai-https', fn () => request()->isSecure() ? 'oui' : 'non');
        $this->get('/essai-https', ['X-Forwarded-Proto' => 'https'])->assertSeeText('non');

        config(['trustedproxy.proxies' => '127.0.0.1']);
        $this->get('/essai-https', ['X-Forwarded-Proto' => 'https'])->assertSeeText('oui');
    }

    /** En production : seulement le vrai nom du site, erreurs cachées et cookie en HTTPS, même si on a oublié de les régler. */
    public function test_production_is_safe_by_default(): void
    {
        config(['app.url' => 'https://pharmacare.example']);
        $hosts = app(TrustHosts::class)->hosts();
        $allowed = fn (string $host): bool => collect($hosts)->contains(fn ($pattern) => preg_match('{'.$pattern.'}i', $host) === 1);
        $this->assertTrue($allowed('pharmacare.example'));
        $this->assertTrue($allowed('127.0.0.1'));
        $this->assertFalse($allowed('pirate.example'));
        $this->assertFalse($allowed('pharmacare.example.pirate.org'));

        $old = [$_ENV['APP_ENV'] ?? null, $_ENV['APP_DEBUG'] ?? null, $_SERVER['APP_ENV'] ?? null, $_SERVER['APP_DEBUG'] ?? null];
        try {
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
            $_ENV['APP_DEBUG'] = $_SERVER['APP_DEBUG'] = 'true';
            $this->assertFalse((require config_path('app.php'))['debug']);
            $this->assertTrue((require config_path('session.php'))['secure']);
        } finally {
            foreach ([['APP_ENV', 0, 2], ['APP_DEBUG', 1, 3]] as [$name, $env, $server]) {
                if ($old[$env] === null) {
                    unset($_ENV[$name]);
                } else {
                    $_ENV[$name] = $old[$env];
                }
                if ($old[$server] === null) {
                    unset($_SERVER[$name]);
                } else {
                    $_SERVER[$name] = $old[$server];
                }
            }
        }
    }

    /** La commande de contrôle voit les mauvais réglages, puis dit que tout est bon. Elle n'affiche pas la clé. */
    public function test_production_check_command(): void
    {
        config(['app.key' => 'cle-tres-secrete']);
        User::factory()->create(['email' => 'essai@pharmacare.test']);
        $this->artisan('pharmacare:production:check')
            ->expectsOutputToContain('À CORRIGER')
            ->doesntExpectOutputToContain('cle-tres-secrete')
            ->assertFailed();

        User::query()->forceDelete();
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'app.url' => 'https://pharmacare.example', 'session.secure' => true, 'session.http_only' => true, 'session.encrypt' => true,
            'logging.channels.single.level' => 'warning', 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.org']);
        $this->artisan('pharmacare:production:check')->doesntExpectOutputToContain('À CORRIGER')->assertSuccessful();
    }
}
