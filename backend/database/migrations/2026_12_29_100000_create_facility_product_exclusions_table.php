<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Les articles de la Liste standard qu'une FOSA ne doit pas utiliser. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_product_exclusions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('health_facility_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->text('reason');
            $table->foreignId('excluded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // Un article est retiré une seule fois par FOSA.
            $table->unique(['health_facility_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_product_exclusions');
    }
};
