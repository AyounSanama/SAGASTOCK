<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Retient où en est la configuration.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('setup_progress', function (Blueprint $table) {
            $table->id();
            $table->json('completed_steps')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_progress');
    }
};
