<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Une date de naissance calculée à partir d'un âge n'est pas une vraie date : on le note. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', fn (Blueprint $table) => $table->boolean('date_of_birth_estimated')->default(false));
    }

    public function down(): void
    {
        Schema::table('patients', fn (Blueprint $table) => $table->dropColumn('date_of_birth_estimated'));
    }
};
