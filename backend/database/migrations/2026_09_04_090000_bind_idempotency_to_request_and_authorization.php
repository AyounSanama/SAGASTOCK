<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lie une demande déjà faite à son contenu et aux droits de la personne.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_idempotency_keys', function (Blueprint $table): void {
            $table->string('request_hash', 64)->nullable()->after('path');
            $table->string('authorization_hash', 64)->nullable()->after('request_hash');
        });
    }

    public function down(): void
    {
        Schema::table('api_idempotency_keys', function (Blueprint $table): void {
            $table->dropColumn(['request_hash', 'authorization_hash']);
        });
    }
};
