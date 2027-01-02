<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Backup\BackupException;
use App\Services\Backup\BackupService;
use App\Services\Backup\BackupStatus;
use App\Services\Backup\BackupVault;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

/** Lot S1 : une sauvegarde doit pouvoir être rouverte, vérifiée et remise en place. */
class BackupTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'mot-de-passe-invente';

    private string $home;

    /** Une petite maison d'essai : une base, une photo, un logo et deux dossiers de copies. */
    protected function setUp(): void
    {
        parent::setUp();
        // La restauration ferme les photos à clé : jamais les vraies pendant un test.
        Storage::fake();
        $this->home = sys_get_temp_dir().'/essai-sauvegarde-'.bin2hex(random_bytes(6));
        foreach (['copie-1', 'copie-2', 'photos/prescriptions', 'logos'] as $folder) {
            mkdir("{$this->home}/{$folder}", 0700, true);
        }
        file_put_contents("{$this->home}/photos/prescriptions/a.jpg", 'photo d’essai');
        file_put_contents("{$this->home}/logos/logo.png", 'logo d’essai');
        config([
            'backups.database' => "{$this->home}/base.sqlite", 'backups.password' => self::PASSWORD,
            'backups.folder' => "{$this->home}/copie-1", 'backups.second_folder' => "{$this->home}/copie-2",
            'backups.status_file' => "{$this->home}/carnet.json",
            'backups.files' => ['ordonnances' => "{$this->home}/photos", 'logos' => "{$this->home}/logos"],
            // Un cadenas rapide, seulement pour les tests.
            'backups.key_ops' => 1, 'backups.key_memory' => 8192,
            // Fermer le site d'essai ne doit pas fermer les autres tests.
            'app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array',
        ]);
        $this->base()->exec("PRAGMA journal_mode=WAL; CREATE TABLE migrations(id INTEGER); INSERT INTO migrations VALUES (1); CREATE TABLE users(name TEXT); INSERT INTO users VALUES ('Avant')");
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->home);
        parent::tearDown();
    }

    /** La base d'essai. */
    private function base(): PDO
    {
        return new PDO("sqlite:{$this->home}/base.sqlite", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /** Les noms écrits dans la base. */
    private function names(): array
    {
        return $this->base()->query('SELECT name FROM users ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
    }

    private function backups(): BackupService
    {
        return app(BackupService::class);
    }

    public function test_a_backup_is_locked_checked_and_put_in_both_folders(): void
    {
        $this->base()->exec("INSERT INTO users VALUES ('PATIENT-SECRET')");
        $name = $this->backups()->create();

        $one = "{$this->home}/copie-1/{$name}";
        $this->assertFileEquals($one, "{$this->home}/copie-2/{$name}");
        // Rien n'est lisible sans le mot de passe.
        $this->assertStringNotContainsString('PATIENT-SECRET', file_get_contents($one));
        $this->assertStringNotContainsString('SQLite', file_get_contents($one));
        $this->assertSame(['files' => 2, 'users' => 2], array_diff_key($this->backups()->check($one), ['made_at' => 1]));
        // Aucun brouillon ne reste.
        $this->assertCount(1, glob("{$this->home}/copie-1/*"));
        $this->assertSame([], app(BackupStatus::class)->forSago()['alerts']);
    }

    public function test_a_wrong_password_or_a_damaged_file_never_opens(): void
    {
        $file = "{$this->home}/copie-1/".$this->backups()->create();
        $good = file_get_contents($file);
        $refused = function (string $content, ?string $password = null) use ($file): void {
            file_put_contents($file, $content);
            try {
                $this->backups()->check($file, $password);
                $this->fail('Ce fichier ne devait pas s’ouvrir.');
            } catch (BackupException) {
                $this->addToAssertionCount(1);
            }
        };
        $refused($good, 'un-autre-mot-de-passe');
        // Une seule lettre changée, au début, au milieu ou à la fin.
        foreach ([30, 45, intdiv(strlen($good), 2), strlen($good) - 1] as $place) {
            $bad = $good;
            $bad[$place] = chr(ord($bad[$place]) ^ 1);
            $refused($bad);
        }
        // Un fichier coupé, vide, ou avec quelque chose en plus.
        $refused(substr($good, 0, -20));
        $refused('');
        $refused($good.'x');
        file_put_contents($file, $good);
        $this->assertSame(1, $this->backups()->check($file)['users']);
    }

    /** Les tailles pièges du cadenas : vide, juste un morceau, un morceau et un peu. */
    public function test_the_vault_gives_back_exactly_the_same_file(): void
    {
        foreach ([0, 1, 65535, 65536, 65537, 131072] as $size) {
            file_put_contents("{$this->home}/clair", $size ? random_bytes($size) : '');
            app(BackupVault::class)->lock("{$this->home}/clair", "{$this->home}/ferme", self::PASSWORD);
            app(BackupVault::class)->unlock("{$this->home}/ferme", "{$this->home}/ouvert", self::PASSWORD);
            $this->assertFileEquals("{$this->home}/clair", "{$this->home}/ouvert");
        }
    }

    public function test_a_failed_backup_keeps_the_good_ones_and_warns_sago(): void
    {
        $good = $this->backups()->create();
        $this->travel(5)->hours();
        file_put_contents("{$this->home}/base.sqlite", 'plus une base');
        @unlink("{$this->home}/base.sqlite-wal");
        @unlink("{$this->home}/base.sqlite-shm");

        $this->artisan('pharmacare:sauvegarder --si-besoin')->assertFailed();
        $this->assertSame([$good], array_keys($this->backups()->all()));
        $this->assertCount(1, glob("{$this->home}/copie-1/*"));
        $this->assertStringContainsString('La sauvegarde a échoué', implode(' ', app(BackupStatus::class)->forSago()['alerts']));
    }

    public function test_the_guard_works_every_four_hours_and_repairs_the_second_copy(): void
    {
        $this->artisan('pharmacare:sauvegarder --si-besoin')->assertSuccessful();
        $this->travel(3)->hours();
        // OneDrive a perdu sa copie : elle revient, sans nouvelle sauvegarde.
        array_map('unlink', glob("{$this->home}/copie-2/*"));
        $this->artisan('pharmacare:sauvegarder --si-besoin')->assertSuccessful();
        $this->assertCount(1, $this->backups()->all());
        $this->assertCount(1, glob("{$this->home}/copie-2/*"));
        $this->travel(61)->minutes();
        $this->artisan('pharmacare:sauvegarder --si-besoin')->assertSuccessful();
        $this->assertCount(2, $this->backups()->all());
    }

    public function test_a_missing_second_folder_does_not_stop_the_first_copy(): void
    {
        config(['backups.second_folder' => "{$this->home}/absent"]);
        $this->backups()->create();
        $sago = app(BackupStatus::class)->forSago();
        $this->assertNotNull($sago['last']);
        $this->assertNull($sago['second']);
        // Un seul message pour la copie 2 : la raison.
        $this->assertSame(['Le dossier de la copie 2 est absent ou fermé à l’écriture.'], $sago['alerts']);
    }

    public function test_without_a_good_password_nothing_is_written(): void
    {
        foreach ([null, '', 'court'] as $password) {
            config(['backups.password' => $password]);
            $this->artisan('pharmacare:sauvegarder')->assertFailed();
        }
        $this->assertSame([], glob("{$this->home}/copie-1/*"));
        $this->assertStringNotContainsString('court"', file_get_contents("{$this->home}/carnet.json"));
    }

    public function test_old_copies_are_tidied_but_never_the_manual_ones(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-26 12:00', 'UTC'));
        $folder = "{$this->home}/copie-1";
        $put = fn (string $name) => file_put_contents("{$folder}/pharmacare-{$name}.sauvegarde", 'x');
        // Deux jours : tout reste. Le 20 : seulement la dernière. Juin : seulement la dernière. 2024 : rien.
        array_map($put, ['20261226-080000', '20261225-080000', '20261225-040000', '20261220-200000', '20261220-080000',
            '20260630-100000', '20260610-100000', '20241201-100000', '20240101-100000-manuelle', '20240102-100000-avant-restauration']);
        file_put_contents("{$folder}/mes-vacances.jpg", 'pas à nous');
        $this->backups()->tidy($folder);
        $left = array_map('basename', glob("{$folder}/*"));
        sort($left);
        $this->assertSame(['mes-vacances.jpg', 'pharmacare-20240101-100000-manuelle.sauvegarde', 'pharmacare-20240102-100000-avant-restauration.sauvegarde',
            'pharmacare-20260630-100000.sauvegarde', 'pharmacare-20261220-200000.sauvegarde', 'pharmacare-20261225-040000.sauvegarde',
            'pharmacare-20261225-080000.sauvegarde', 'pharmacare-20261226-080000.sauvegarde'], $left);
        // La toute dernière copie reste, même très vieille.
        $this->travel(5)->years();
        $this->backups()->tidy($folder);
        $this->assertFileExists("{$folder}/pharmacare-20261226-080000.sauvegarde");
    }

    public function test_a_backup_is_really_put_back(): void
    {
        $name = $this->backups()->create();
        $this->travel(1)->minutes();
        $this->base()->exec("DELETE FROM users; INSERT INTO users VALUES ('Après')");
        unlink("{$this->home}/photos/prescriptions/a.jpg");
        file_put_contents("{$this->home}/photos/prescriptions/nouvelle.jpg", 'plus récente');

        // Sans le mot exact, rien ne change.
        $this->artisan("pharmacare:restaurer {$name}")->expectsQuestion('Écrivez RESTAURER pour continuer', 'oui')->assertFailed();
        // Une vieille photo, encore sans cadenas.
        Storage::put('private/prescriptions/a.jpg', 'ancienne photo');
        $this->assertSame(['Après'], $this->names());

        $this->artisan("pharmacare:restaurer {$name}")->expectsQuestion('Écrivez RESTAURER pour continuer', 'RESTAURER')->assertSuccessful();
        $this->assertSame(['Avant'], $this->names());
        $this->assertStringEqualsFile("{$this->home}/photos/prescriptions/a.jpg", 'photo d’essai');
        $this->assertFileExists("{$this->home}/photos/prescriptions/nouvelle.jpg");
        $this->assertFalse(app()->isDownForMaintenance());

        // La base d'avant est gardée, et on peut y revenir.
        $rescue = collect(array_keys($this->backups()->all()))->first(fn ($file) => str_contains($file, 'avant-restauration'));
        $this->assertNotNull($rescue);
        $this->travel(1)->minutes();
        $this->assertSame('ancienne photo', app(\App\Services\PrescriptionPhotos::class)->open('private/prescriptions/a.jpg'));
        $this->artisan("pharmacare:restaurer {$rescue}")->expectsQuestion('Écrivez RESTAURER pour continuer', 'RESTAURER')->assertSuccessful();
        $this->assertSame(['Après'], $this->names());
    }

    public function test_a_broken_base_is_put_aside_before_the_repair(): void
    {
        $name = $this->backups()->create();
        foreach (['-wal', '-shm'] as $end) {
            @unlink("{$this->home}/base.sqlite{$end}");
        }
        file_put_contents("{$this->home}/base.sqlite", 'base cassée');
        $this->artisan("pharmacare:restaurer {$name}")->expectsQuestion('Écrivez RESTAURER pour continuer', 'RESTAURER')->assertSuccessful();
        $this->assertSame(['Avant'], $this->names());
        $kept = glob("{$this->home}/base.sqlite.abimee-*");
        $this->assertStringEqualsFile($kept[0], 'base cassée');
    }

    public function test_only_a_listed_name_can_be_restored(): void
    {
        $name = $this->backups()->create();
        foreach (['../copie-1/'.$name, 'autre.sauvegarde', "{$this->home}/base.sqlite"] as $trick) {
            $this->artisan('pharmacare:restaurer', ['fichier' => $trick])->assertFailed();
        }
        $this->artisan('pharmacare:restaurer', ['fichier' => $name, '--verifier' => true])->assertSuccessful();
        $this->artisan('pharmacare:restaurer')->expectsOutputToContain($name)->assertSuccessful();
    }

    public function test_sago_sees_the_dates_and_the_alerts(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sago = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $sago->roles()->attach(Role::where('code', 'sago_admin')->firstOrFail(), ['scope_type' => 'platform']);
        $this->actingAs($sago)->get('/dashboard')->assertOk()->assertSee('Aucune sauvegarde automatique n’a encore réussi.')
            // Sans organisation, il n'y a rien à compter : « — », pas « 0 % ».
            ->assertSeeInOrder(['Configurations synchronisées', '—'])->assertDontSee('0 %');
        $this->backups()->create();
        $this->get('/dashboard')->assertOk()->assertSee('Les sauvegardes sont à jour.')->assertDontSee(self::PASSWORD);
        $this->travel(25)->hours();
        $this->get('/dashboard')->assertSee('La dernière bonne sauvegarde a plus de 24 heures.')->assertDontSee('a plus de 7 jours');
        $this->travel(7)->days();
        $this->get('/dashboard')->assertSee('La copie 2 (OneDrive) a plus de 7 jours.');
    }
}
