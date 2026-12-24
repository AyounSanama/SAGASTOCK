<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use RuntimeException;
use Tests\TestCase;

class TestAccountsSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        // Un mot de passe inventé, seulement pour ce test.
        Env::getRepository()->set('SAGASTOCK_TEST_PASSWORD', 'Essai-1234!');
    }

    protected function tearDown(): void
    {
        Env::getRepository()->clear('SAGASTOCK_TEST_PASSWORD');
        parent::tearDown();
    }

    public function test_accounts_are_created_once_even_if_we_run_it_twice(): void
    {
        $this->seed(TestAccountsSeeder::class);
        $counts = [User::count(), Patient::count()];
        $this->seed(TestAccountsSeeder::class);

        // Rien en double.
        $this->assertSame($counts, [User::count(), Patient::count()]);
        $this->assertTrue(User::where('username', 'coord.lecture')->firstOrFail()->read_only);
    }

    public function test_two_organizations_never_see_each_other(): void
    {
        $this->seed(TestAccountsSeeder::class);

        // L'agent de l'ONG Vie voit son patient, jamais ceux de l'ONG Santé.
        $this->actingAs(User::where('username', 'agent.vie')->firstOrFail())->get('/dispensations')
            ->assertOk()->assertSee('ZOGO')->assertDontSee('ABENA')->assertDontSee('MAHAMAT')->assertDontSee('ONG Essai Santé');
    }

    public function test_test_accounts_are_forbidden_on_the_real_site(): void
    {
        // On fait semblant d'être sur le vrai site.
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        $this->app->make(TestAccountsSeeder::class)->run();
    }
}
