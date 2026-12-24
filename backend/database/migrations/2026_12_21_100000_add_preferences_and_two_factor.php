<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** On ajoute de nouvelles cases dans la base. Rien n'est effacé. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // L'apparence choisie : clair, sombre ou comme l'appareil. Vide = le choix de l'application.
            $table->string('theme_preference', 10)->nullable()->after('preferred_locale');
            // Le secret partagé avec le téléphone de la personne. Il est chiffré : illisible dans la base.
            $table->text('two_factor_secret')->nullable();
            // Les codes de secours. On garde seulement leur empreinte, jamais les codes eux-mêmes.
            $table->text('two_factor_recovery_codes')->nullable();
            // La date où la double authentification a été confirmée. Vide = pas encore active.
            $table->timestamp('two_factor_confirmed_at')->nullable();
            // Le dernier code utilisé : le même code ne peut pas servir deux fois.
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
        });

        // Les réglages valables pour toute l'application : un nom et une valeur par ligne.
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->string('key', 80)->primary();
            $table->string('value', 190)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'theme_preference', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step',
        ]));
    }
};
