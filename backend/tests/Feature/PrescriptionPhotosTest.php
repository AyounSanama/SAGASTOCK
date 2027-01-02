<?php

namespace Tests\Feature;

use App\Services\PrescriptionPhotos;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Les photos d'ordonnances sont fermées à clé sur le serveur. */
class PrescriptionPhotosTest extends TestCase
{
    private PrescriptionPhotos $photos;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->photos = app(PrescriptionPhotos::class);
    }

    public function test_a_new_photo_is_locked_and_opens_with_the_key(): void
    {
        $file = UploadedFile::fake()->image('ordonnance.jpg');
        $path = $this->photos->keep($file, 'prescriptions');

        $this->assertMatchesRegularExpression('#^private/prescriptions/[0-9a-f-]{36}\.jpg$#', $path);
        $this->assertSame([$path], Storage::allFiles());
        // Sur le disque, ce n'est plus une image.
        $this->assertFalse(@getimagesizefromstring(Storage::get($path)));
        $this->assertStringNotContainsString($file->get(), Storage::get($path));
        $this->assertSame($file->get(), $this->photos->open($path));
        $this->assertNull($this->photos->keep(null, 'prescriptions'));
    }

    public function test_the_biggest_photo_fits(): void
    {
        $content = random_bytes(5 * 1024 * 1024);
        $path = $this->photos->keep(UploadedFile::fake()->createWithContent('grande.jpg', $content), 'dispensations');

        $this->assertSame($content, $this->photos->open($path));
    }

    public function test_another_key_or_a_changed_file_opens_nothing(): void
    {
        $path = $this->photos->keep(UploadedFile::fake()->image('ordonnance.jpg'), 'prescriptions');
        $good = Crypt::getFacadeRoot();
        Crypt::swap(new Encrypter(random_bytes(32), 'AES-256-CBC'));
        try {
            $this->photos->open($path);
            $this->fail('Une autre clé a ouvert la photo.');
        } catch (DecryptException) {
        }
        Crypt::swap($good);
        Storage::put($path, substr(Storage::get($path), 0, -8));
        $this->expectException(DecryptException::class);
        $this->photos->open($path);
    }

    public function test_old_photos_are_locked_once_and_nothing_else_moves(): void
    {
        Storage::put('private/prescriptions/a.jpg', 'ancienne photo');
        Storage::put('private/dispensations/b.png', 'autre photo');
        Storage::put('private/dispensations/b.png.en-cours', 'reste d’une panne');
        Storage::put('imports-produits/liste', 'pas une photo');

        $this->artisan('pharmacare:photos:chiffrer')->expectsOutput('Photos fermées à clé : 2.')->assertSuccessful();

        $this->assertSame('ancienne photo', $this->photos->open('private/prescriptions/a.jpg'));
        $this->assertSame('autre photo', $this->photos->open('private/dispensations/b.png'));
        $this->assertSame('pas une photo', Storage::get('imports-produits/liste'));
        $this->assertCount(3, Storage::allFiles());
        // Une deuxième fois : rien ne change.
        $before = Storage::get('private/prescriptions/a.jpg');
        $this->artisan('pharmacare:photos:chiffrer')->expectsOutput('Photos fermées à clé : 0.')->assertSuccessful();
        $this->assertSame($before, Storage::get('private/prescriptions/a.jpg'));
    }

    public function test_a_full_disk_says_so_and_keeps_the_old_photo(): void
    {
        $disk = \Mockery::mock(Storage::disk())->makePartial();
        $disk->put('private/prescriptions/a.jpg', 'ancienne photo');
        $disk->shouldReceive('put')->andReturn(false);
        Storage::set(config('filesystems.default'), $disk);
        try {
            $this->photos->lockOldPhotos();
            $this->fail('La panne n’a pas été signalée.');
        } catch (RuntimeException) {
        }
        $this->assertSame(['private/prescriptions/a.jpg'], $disk->allFiles());
        $this->assertSame('ancienne photo', $disk->get('private/prescriptions/a.jpg'));
    }
}
