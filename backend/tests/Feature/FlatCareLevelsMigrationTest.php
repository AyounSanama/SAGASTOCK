<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\HealthFacility;
use App\Models\Mission;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductStandardMapping;
use App\Models\Project;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Passer des niveaux « en arbre » aux niveaux au même rang, sans rien perdre. */
class FlatCareLevelsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function level(string $code): string
    {
        return DB::table('catalog_references')->whereNull('organization_id')->where('reference_type', 'care_level')->where('code', $code)->value('id');
    }

    public function test_old_choices_and_product_links_are_kept(): void
    {
        $this->seed(DatabaseSeeder::class);
        $migration = require database_path('migrations/2026_12_21_110000_flat_care_levels_with_their_populations.php');
        $migration->down();

        // La base comme avant : une ONG, un projet, une FOSA, un produit et ses anciens liens.
        $organization = Organization::create(['code' => 'ONG', 'name' => 'ONG']);
        $mission = Mission::create(['organization_id' => $organization->id, 'country_id' => Country::where('iso2', 'CM')->value('id'), 'code' => 'CM', 'name' => 'Cameroun']);
        $project = Project::create(['organization_id' => $organization->id, 'mission_id' => $mission->id, 'code' => 'P', 'name' => 'Projet']);
        $facility = HealthFacility::create(['organization_id' => $organization->id, 'code' => 'F', 'name' => 'FOSA', 'facility_type' => 'clinic', 'care_level_id' => $this->level('SSP')]);
        $adults = DB::table('catalog_references')->where('code', 'POP-ADULT')->value('id');
        DB::table('project_care_levels')->insert(['project_id' => $project->id, 'care_level_id' => $this->level('SSP-PEC-VIH')]);
        DB::table('project_target_populations')->insert(['project_id' => $project->id, 'target_population_id' => $adults]);
        $product = Product::create(['organization_id' => $organization->id, 'code' => 'ARV', 'name' => 'ARV', 'product_type' => 'medicine']);
        // Deux anciens doublons du même programme : ils ne doivent donner qu'un seul lien.
        foreach (['SSP-PEC-VIH', 'SSS-PEC-VIH'] as $code) {
            ProductStandardMapping::create(['organization_id' => $organization->id, 'product_id' => $product->id, 'care_level_id' => $this->level($code)]);
        }

        $migration->up();

        $this->assertSame([$this->level('PEC-VIH')], DB::table('project_care_levels')->pluck('care_level_id')->all());
        $this->assertSame([$this->level('PEC-VIH')], DB::table('product_standard_mappings')->pluck('care_level_id')->all());
        $this->assertDatabaseHas('project_care_level_populations', ['project_id' => $project->id, 'care_level_id' => $this->level('PEC-VIH'), 'target_population_id' => $adults]);
        // « Primaire » contenait les quatre programmes : la FOSA les garde.
        $this->assertSame($this->level('SSP'), $facility->fresh()->care_level_id);
        $this->assertSame(5, $facility->careLevels()->count());
        $this->assertSame(7, DB::table('catalog_references')->where('reference_type', 'care_level')->where('is_active', true)->count());
    }
}
