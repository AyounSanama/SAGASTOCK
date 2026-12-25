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
}
