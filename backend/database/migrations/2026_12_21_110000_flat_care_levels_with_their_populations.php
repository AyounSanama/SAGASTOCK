<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Niveaux de soins : tous au même rang, avec « Programme Laboratoire ».
 *
 * 1. Chaque programme (VIH, Paludisme, Malnutrition, Tuberculose) existe une seule fois.
 * 2. Chaque niveau d'un projet a ses populations, et chaque population ses pathologies.
 * 3. Une FOSA peut suivre plusieurs niveaux.
 * 4. Une version de Liste Standard garde une photo des réglages qui l'ont produite.
 *
 * Rien n'est supprimé du référentiel : les anciens éléments sont seulement éteints.
 */
return new class extends Migration
{
    /** Les nouveaux éléments : code => nom. */
    private const PROGRAMS = [
        'PEC-VIH' => 'Programme PEC VIH',
        'PEC-PALU' => 'Programme PEC Paludisme',
        'PEC-MALNUT' => 'Programme PEC Malnutrition',
        'PEC-TB' => 'Programme PEC Tuberculose',
        'PROG-LABO' => 'Programme Laboratoire',
    ];

    public function up(): void
    {
        Schema::create('project_care_level_populations', function (Blueprint $table): void {
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('care_level_id')->constrained('catalog_references')->restrictOnDelete();
            $table->foreignUuid('target_population_id')->constrained('catalog_references')->restrictOnDelete();
            $table->timestamps();
            $table->primary(['project_id', 'care_level_id', 'target_population_id'], 'project_level_population_primary');
        });
        Schema::create('project_care_level_pathologies', function (Blueprint $table): void {
            $table->foreignUuid('project_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('care_level_id')->constrained('catalog_references')->restrictOnDelete();
            $table->foreignUuid('target_population_id')->constrained('catalog_references')->restrictOnDelete();
            $table->foreignUuid('pathology_id')->constrained('catalog_references')->restrictOnDelete();
            $table->timestamps();
            $table->primary(['project_id', 'care_level_id', 'target_population_id', 'pathology_id'], 'project_level_pathology_primary');
        });
        Schema::create('health_facility_care_levels', function (Blueprint $table): void {
            $table->foreignUuid('health_facility_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('care_level_id')->constrained('catalog_references')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['health_facility_id', 'care_level_id']);
        });
        Schema::table('standard_list_versions', fn (Blueprint $table) => $table->json('configuration')->nullable());

        DB::transaction(function (): void {
            $replacements = $this->replacements($this->createPrograms());
            $this->moveFacilities($replacements);
            $this->moveProjects($replacements);
            $this->moveProductLinks($replacements);
            $this->copyProjectChoicesToEachLevel();

            // On éteint les anciens éléments communs, puis on remonte les services des ONG au premier rang.
            DB::table('catalog_references')->whereNull('organization_id')->where('reference_type', 'care_level')
                ->where('depth', '>', 1)->update(['is_active' => false, 'updated_at' => now()]);
            DB::table('catalog_references')->whereNotNull('organization_id')->where('reference_type', 'care_level')
                ->where('depth', '>', 1)->update(['parent_id' => null, 'depth' => 1, 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // Les choix déjà déplacés restent sur les nouveaux programmes :
        // pour revenir vraiment en arrière, il faut reprendre la sauvegarde.
        DB::table('catalog_references')->whereNull('organization_id')->where('reference_type', 'care_level')->update(['is_active' => true]);
        Schema::table('standard_list_versions', fn (Blueprint $table) => $table->dropColumn('configuration'));
        Schema::dropIfExists('health_facility_care_levels');
        Schema::dropIfExists('project_care_level_pathologies');
        Schema::dropIfExists('project_care_level_populations');
    }

    private function dates(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }

    /** @return array<string, string> code => identifiant, sans le Laboratoire (il ne remplace rien) */
    private function createPrograms(): array
    {
        $ids = [];
        foreach (self::PROGRAMS as $code => $name) {
            $ids[$code] = DB::table('catalog_references')->whereNull('organization_id')->where('reference_type', 'care_level')->where('code', $code)->value('id');
            if (! $ids[$code]) {
                $ids[$code] = (string) Str::uuid();
                DB::table('catalog_references')->insert(['id' => $ids[$code], 'organization_id' => null, 'reference_type' => 'care_level',
                    'parent_id' => null, 'depth' => 1, 'code' => $code, 'name' => $name, 'is_active' => true, ...$this->dates()]);
            }
        }
        unset($ids['PROG-LABO']);

        return $ids;
    }

    /**
     * Ancien élément => ceux qui le remplacent. « Primaire » et « Secondaire » restent,
     * et reçoivent les quatre programmes qu'ils contenaient : aucun produit n'est perdu.
     *
     * @return array<string, list<string>>
     */
    private function replacements(array $programs): array
    {
        $ids = DB::table('catalog_references')->whereNull('organization_id')->where('reference_type', 'care_level')->pluck('id', 'code');
        $replacements = [];
        foreach (['SSP', 'SSS'] as $level) {
            if (isset($ids[$level])) {
                $replacements[$ids[$level]] = [$ids[$level], ...array_values($programs)];
            }
            if (isset($ids["$level-PEC"])) {
                $replacements[$ids["$level-PEC"]] = array_values($programs);
            }
            foreach ($programs as $code => $id) {
                if (isset($ids["$level-$code"])) {
                    $replacements[$ids["$level-$code"]] = [$id];
                }
            }
        }

        return $replacements;
    }

    /** La FOSA garde son niveau, et les programmes qu'il contenait avant. */
    private function moveFacilities(array $replacements): void
    {
        foreach (DB::table('health_facilities')->whereNotNull('care_level_id')->get(['id', 'care_level_id']) as $facility) {
            $levels = $replacements[$facility->care_level_id] ?? [$facility->care_level_id];
            DB::table('health_facilities')->where('id', $facility->id)->update(['care_level_id' => $levels[0]]);
            foreach ($levels as $level) {
                DB::table('health_facility_care_levels')->insertOrIgnore(['health_facility_id' => $facility->id, 'care_level_id' => $level, ...$this->dates()]);
            }
        }
    }

    private function moveProjects(array $replacements): void
    {
        foreach (DB::table('project_care_levels')->get() as $row) {
            $levels = $replacements[$row->care_level_id] ?? [$row->care_level_id];
            if (! in_array($row->care_level_id, $levels, true)) {
                DB::table('project_care_levels')->where('project_id', $row->project_id)->where('care_level_id', $row->care_level_id)->delete();
            }
            foreach ($levels as $level) {
                DB::table('project_care_levels')->insertOrIgnore(['project_id' => $row->project_id, 'care_level_id' => $level, ...$this->dates()]);
            }
        }
    }

    /** Les liens des produits suivent, sans doublon. « Primaire » et « Secondaire » ne changent pas. */
    private function moveProductLinks(array $replacements): void
    {
        $columns = ['organization_id', 'product_id', 'care_level_id', 'target_population_id', 'pathology_id', 'laboratory_exam_id', 'facility_category_id'];
        foreach (DB::table('product_standard_mappings')->whereIn('care_level_id', array_keys($replacements))->get() as $link) {
            $levels = $replacements[$link->care_level_id];
            if (in_array($link->care_level_id, $levels, true)) {
                continue;
            }
            DB::table('product_standard_mappings')->where('id', $link->id)->delete();
            foreach ($levels as $level) {
                $new = [...collect((array) $link)->only($columns)->all(), 'care_level_id' => $level];
                if (! DB::table('product_standard_mappings')->where($new)->exists()) {
                    DB::table('product_standard_mappings')->insert(['id' => (string) Str::uuid(), ...$new, ...$this->dates()]);
                }
            }
        }
    }

    /** Avant, les choix valaient pour tout le projet : chaque niveau en reçoit une copie. */
    private function copyProjectChoicesToEachLevel(): void
    {
        foreach (DB::table('project_care_levels')->get() as $level) {
            $key = ['project_id' => $level->project_id, 'care_level_id' => $level->care_level_id];
            foreach (DB::table('project_target_populations')->where('project_id', $level->project_id)->pluck('target_population_id') as $population) {
                DB::table('project_care_level_populations')->insertOrIgnore([...$key, 'target_population_id' => $population, ...$this->dates()]);
            }
            foreach (DB::table('project_pathology_populations')->where('project_id', $level->project_id)->get() as $link) {
                DB::table('project_care_level_pathologies')->insertOrIgnore([...$key, 'target_population_id' => $link->target_population_id, 'pathology_id' => $link->pathology_id, ...$this->dates()]);
            }
        }
    }
};
