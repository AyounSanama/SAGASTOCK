<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TestAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Modifier une organisation dont la fiche a oublié ses pays, alors que des coordinations y travaillent. */
class OrganizationCountriesEditTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $_ENV['SAGASTOCK_TEST_PASSWORD'] = $_SERVER['SAGASTOCK_TEST_PASSWORD'] = 'Essai-Secret#2026';
        putenv('SAGASTOCK_TEST_PASSWORD=Essai-Secret#2026');
        $this->seed([DatabaseSeeder::class, TestAccountsSeeder::class]);
        User::query()->update(['must_change_password' => false]);
        $this->organization = Organization::where('code', 'ESSAI-SANTE')->firstOrFail();
        $this->actingAs(User::where('username', 'sago')->firstOrFail());
    }

    private function id(string $iso): string
    {
        return Country::where('iso2', $iso)->value('id');
    }

    private function send(string $access, array $isos)
    {
        return $this->put(route('configuration.organization.update', $this->organization), [
            'name' => 'ONG Essai Santé', 'code' => 'ESSAI-SANTE', 'status' => 'active',
            'geographic_access_type' => $access, 'country_ids' => array_map($this->id(...), $isos),
        ]);
    }

    public function test_the_form_shows_the_countries_where_a_coordination_already_works(): void
    {
        // La fiche ancienne : aucun pays noté, et « Unipays ».
        $this->organization->countries()->detach();
        $this->organization->update(['geographic_access_type' => 'single_country']);

        $html = $this->get(route('configuration.organization', ['edit' => $this->organization->id]))->assertOk()->getContent();
        $form = substr($html, strpos($html, 'id="edit-organization-sheet"'));

        foreach (['CM', 'TD'] as $iso) {
            $this->assertMatchesRegularExpression('/value="'.$this->id($iso).'"\s+selected/', $form);
        }
        $this->assertMatchesRegularExpression('/value="multi_country"\s+selected/', $form);
    }

    public function test_adding_a_country_works_and_removing_a_used_one_names_it(): void
    {
        $this->send('multi_country', ['CM', 'TD', 'GA'])->assertSessionHasNoErrors();
        $this->assertSame(3, $this->organization->countries()->count());

        $this->send('multi_country', ['CM', 'GA'])->assertSessionHasErrors('country_ids');
        $this->assertStringContainsString('Tchad', session('errors')->first('country_ids'));
        $this->assertSame(3, $this->organization->countries()->count());
    }

    public function test_the_test_accounts_have_their_countries(): void
    {
        $this->assertSame(['CM', 'TD'], $this->organization->countries()->orderBy('iso2')->pluck('iso2')->all());
        $this->assertSame('multi_country', $this->organization->geographic_access_type);
        $this->assertSame('single_country', Organization::where('code', 'ESSAI-VIE')->value('geographic_access_type'));
    }
}
