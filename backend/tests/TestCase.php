<?php

namespace Tests;

use App\Models\Donor;
use App\Models\Project;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Donne un bailleur au projet : sans lui, rien n'entre en stock (lot A6). */
    protected function giveDonor(Project $project, string $name = 'NGOSSO'): Donor
    {
        $donor = Donor::firstOrCreate(['organization_id' => $project->organization_id, 'code' => strtoupper($name)], ['name' => $name, 'is_active' => true]);
        $project->donors()->sync([$donor->id]);

        return $donor;
    }
}
