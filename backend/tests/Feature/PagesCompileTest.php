<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Chaque page du site doit se lire sans faute, même celles qu'aucun autre test n'ouvre. */
class PagesCompileTest extends TestCase
{
    public function test_toutes_les_pages_se_lisent_sans_faute(): void
    {
        $broken = [];
        foreach (File::allFiles(resource_path('views')) as $page) {
            try {
                token_get_all(Blade::compileString($page->getContents()), TOKEN_PARSE);
            } catch (\ParseError $error) {
                $broken[] = $page->getRelativePathname().' : '.$error->getMessage();
            }
        }

        $this->assertSame([], $broken);
    }

    /** Dans un texte donné à une pièce du site, « {{ }} » protège deux fois : on lirait « &amp; ». On écrit « :title » à la place. */
    public function test_aucun_titre_n_est_protege_deux_fois(): void
    {
        $twice = [];
        foreach (File::allFiles(resource_path('views')) as $page) {
            if (preg_match('/<x-[a-z.-]+ [^>]*?(?<![:\w-])(title|description|label)="[^"]*\{\{/u', $page->getContents())) {
                $twice[] = $page->getRelativePathname();
            }
        }

        $this->assertSame([], $twice);
    }
}
