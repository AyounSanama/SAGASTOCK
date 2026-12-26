<?php

namespace Tests\Feature\Web;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Le navigateur ne doit jamais traduire le site une deuxième fois. */
class BrowserTranslationTest extends TestCase
{
    use RefreshDatabase;

    /** On ouvre chaque page complète du site et on cherche les deux consignes. */
    public function test_every_full_page_forbids_browser_translation(): void
    {
        $pages = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($file) => str_contains($file->getContents(), '<html'));

        $this->assertNotEmpty($pages);
        foreach ($pages as $page) {
            $this->assertStringContainsString('translate="no" class="notranslate"', $page->getContents(), $page->getFilename());
            $this->assertStringContainsString('<x-no-browser-translation />', $page->getContents(), $page->getFilename());
        }
    }

    /** La page reçue par le navigateur porte bien la consigne, une seule fois. */
    public function test_the_login_page_carries_the_instruction(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('translate="no"', $html);
        $this->assertSame(1, substr_count($html, '<meta name="google" content="notranslate">'));
    }

    /** Chaque page complète porte le logo PharmaCare sur son onglet, et les images existent. */
    public function test_every_full_page_has_the_application_icon(): void
    {
        foreach (File::allFiles(resource_path('views')) as $page) {
            if (str_contains($page->getContents(), '<html')) {
                $this->assertStringContainsString('<x-app-icon />', $page->getContents(), $page->getFilename());
            }
        }
        $this->get('/login')->assertOk()->assertSee('images/icone-32.png', false);
        foreach ([32, 180, 192] as $size) {
            $this->assertSame([$size, $size], array_slice(getimagesize(public_path("images/icone-$size.png")), 0, 2));
        }
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
    }
}
