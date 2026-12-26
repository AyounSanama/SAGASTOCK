<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Support\EnglishTexts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\FrenchTextScanner;
use Tests\TestCase;

/** Lot E3 : aucun texte français du site ne doit rester sans anglais. */
class EnglishTextsTest extends TestCase
{
    use RefreshDatabase;

    /** Pareils dans les deux langues, ou jamais montrés à une personne. */
    private const SAME = [
        'btn btn-outline',
        'btn btn-primary',
        'notice error',
        'main table',
        'message error',
        'AbortError',
        'ArrowDown',
        'ArrowUp',
        'Escape',
        'Enter',
        'Enable dark mode',
        'Enable light mode',
        'January',
        'February',
        'March',
        'April',
        'May',
        'June',
        'July',
        'August',
        'September',
        'October',
        'November',
        'December',
        // Morceaux d'une phrase qui est traduite entière.
        'FOSA attend',
        'FOSA attendent',
        '{} {} votre validation.',
        '{} pays sélectionné{}',
        '{} op.',
        '{} aria-label="{} : {}">',
        // Marques, noms propres et mots de l'informatique.
        'Pharma',
        'Care',
        'Français',
        'English',
        'Español',
        'Português',
        'Euro (EUR)',
        'YmdHis',
        'Ymd-His',
        'not like',
        'PRAGMA integrity_check',
        'PRAGMA journal_mode=WAL',
        'SELECT COUNT(*) FROM migrations',
        'SELECT COUNT(*) FROM users',
        'Inter',
        'Poppins',
        'PharmaCare-',
        'PharmaCare-reception-',
        'Content-Type',
        'Content-Disposition',
        'Cache-Control',
        'Idempotency-Key',
        'Idempotency-Replayed',
    ];

    /** Travaux du serveur et e-mails : pas montrés sur le site. */
    private const NOT_SHOWN = ['app/Console/', 'app/Notifications/', 'config/', 'routes/', 'app/Http/Middleware/AddSecurityHeaders'];

    public function test_every_french_text_of_the_site_has_its_english(): void
    {
        $english = EnglishTexts::all();
        $forgotten = [];
        foreach (['resources/views', 'resources/js', 'public/js', 'app'] as $folder) {
            foreach (File::allFiles(base_path($folder)) as $file) {
                $name = $folder.'/'.str_replace('\\', '/', $file->getRelativePathname());
                if (collect(self::NOT_SHOWN)->contains(fn ($start) => str_starts_with($name, $start))) {
                    continue;
                }
                $texts = match (true) {
                    str_ends_with($name, '.blade.php') => [...FrenchTextScanner::blade($file->getContents()), ...FrenchTextScanner::pageScripts($file->getContents())],
                    str_ends_with($name, '.js') => FrenchTextScanner::script($file->getContents()),
                    default => FrenchTextScanner::php($file->getContents()),
                };
                foreach ($texts as $text) {
                    $text = FrenchTextScanner::simple(str_replace(':attribute', '{}', $text));
                    // Un bout de requête à la base (« batches as b ») n'est pas un texte.
                    $technical = preg_match('/^\w+ as \w$|^case |^~/', $text) === 1;
                    if ($text !== '' && ! $technical && ! isset($english[$text]) && ! in_array($text, self::SAME, true)) {
                        $forgotten[] = $name.' : '.$text;
                    }
                }
            }
        }

        $this->assertSame([], $forgotten, "Ces textes n'ont pas d'anglais : ajoutez-les dans lang/en/pages.php.");
    }

    /** « 1 produit », « 2 produits » : les petits mots après un nombre ont aussi leur anglais. */
    public function test_the_small_words_after_a_number_have_their_english(): void
    {
        $english = EnglishTexts::all();
        $forgotten = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            $source = $file->getContents();
            // La forme « plus d'un ? 'produits' : 'produit' ».
            preg_match_all('/> *1 *\? *\'([^\']{2,})\' *: *\'([^\']{2,})\'/u', $source, $pairs);
            $words = [...$pairs[1], ...$pairs[2]];
            // La forme trans_choice('{1} :count pathologie|[2,*] :count pathologies').
            preg_match_all('/trans_choice\(\'([^\']+)\'/u', $source, $choices);
            foreach ($choices[1] as $choice) {
                foreach (explode('|', $choice) as $part) {
                    $words[] = str_replace(':count', '{}', trim(preg_replace('/^(\{\d+\}|\[[^\]]+\])/', '', $part)));
                }
            }
            foreach ($words as $word) {
                if (! isset($english[$word]) && ! in_array($word, self::SAME, true)) {
                    $forgotten[] = $file->getFilename().' : '.$word;
                }
            }
        }

        $this->assertSame([], $forgotten);
    }

    public function test_both_languages_keep_the_same_number_of_holes(): void
    {
        foreach (EnglishTexts::all() as $french => $text) {
            $this->assertNotSame('', trim($text), $french);
            $this->assertSame(substr_count($french, '{}'), substr_count($text, '{}'), $french);
        }
    }

    public function test_the_words_go_only_to_people_who_chose_english(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::factory()->create(['is_active' => true, 'must_change_password' => false, 'preferred_locale' => 'fr']);
        $this->actingAs($user)->get('/profile')->assertOk()->assertDontSee('/langue/en');
        $user->update(['preferred_locale' => 'en']);
        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('/langue/en?v='.EnglishTexts::version(), false);

        // Le fichier des mots ne contient aucune donnée privée et n'ouvre pas de session.
        auth()->logout();
        $file = $this->get('/langue/en')->assertOk();
        $this->assertStringStartsWith('window.PC_TEXTS={', $file->getContent());
        $this->assertStringContainsString('public', $file->headers->get('Cache-Control'));
        $this->assertSame([], $file->headers->getCookies());
    }

    public function test_the_phone_receives_the_entry_errors_in_its_language(): void
    {
        $this->postJson('/api/v1/auth/login', [])->assertStatus(422)->assertSee('obligatoire');
        $this->withHeader('X-Langue', 'en')->postJson('/api/v1/auth/login', [])->assertStatus(422)->assertDontSee('obligatoire')->assertSee('required');
    }

    public function test_the_refusal_page_follows_the_language(): void
    {
        app()->setLocale('en');
        $this->assertStringContainsString('Access denied', view('errors.403')->render());
        app()->setLocale('fr');
        $this->assertStringContainsString('Accès refusé', view('errors.403')->render());
    }
}
