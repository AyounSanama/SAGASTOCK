<?php

namespace Tests\Feature\Api;

use App\Models\ApiIdempotencyKey;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Vérifie qu'une demande envoyée deux fois ne compte qu'une fois. */
class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_mutating_api_request_is_executed_only_once(): void
    {
        $calls = 0;
        Route::post('/api/v1/test-idempotency', function () use (&$calls) {
            $calls++;

            return response()->json(['calls' => $calls], 201);
        })->middleware(['auth:sanctum', 'idempotency']);

        Sanctum::actingAs(User::factory()->create());
        $key = '3d6f0a66-7a62-4cb1-999c-81435c806997';

        $this->postJson('/api/v1/test-idempotency', [], ['Idempotency-Key' => $key])
            ->assertCreated()
            ->assertJsonPath('calls', 1);

        $this->postJson('/api/v1/test-idempotency', [], ['Idempotency-Key' => $key])
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true')
            ->assertJsonPath('calls', 1);

        $this->assertSame(1, $calls);
        $this->assertDatabaseCount('api_idempotency_keys', 1);

        $this->postJson('/api/v1/test-idempotency', ['changed' => true], ['Idempotency-Key' => $key])
            ->assertConflict();
    }

    /** Un envoi refusé, corrigé sur le téléphone, repart avec la même clé et doit passer une seule fois. */
    public function test_refused_request_can_be_corrected_and_sent_again(): void
    {
        $saved = 0;
        Route::post('/api/v1/test-idempotency-fix', function (Request $request) use (&$saved) {
            $request->validate(['code' => ['required', 'not_in:pris']]);
            $saved++;

            return response()->json(['saved' => $saved], 201);
        })->middleware(['auth:sanctum', 'idempotency']);

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $headers = ['Idempotency-Key' => '5d6f0a66-7a62-4cb1-999c-81435c806999'];

        // Un ancien refus gardé avant cette règle ne bloque plus non plus.
        ApiIdempotencyKey::create(['user_id' => $user->id, 'key' => $headers['Idempotency-Key'], 'method' => 'POST', 'path' => '/api/v1/test-idempotency-fix',
            'request_hash' => 'ancien', 'authorization_hash' => 'ancien', 'response_status' => 422, 'response_body' => '{}', 'content_type' => 'application/json', 'expires_at' => now()->addDay()]);

        $this->postJson('/api/v1/test-idempotency-fix', ['code' => 'pris'], $headers)->assertUnprocessable();
        $this->assertDatabaseCount('api_idempotency_keys', 0);
        $this->postJson('/api/v1/test-idempotency-fix', ['code' => 'libre'], $headers)->assertCreated();
        $this->postJson('/api/v1/test-idempotency-fix', ['code' => 'libre'], $headers)->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertSame(1, $saved);
    }

    public function test_cached_response_is_rejected_after_authorization_context_changes(): void
    {
        Route::post('/api/v1/test-idempotency-scope', fn () => response()->json(['private' => true]))
            ->middleware(['auth:sanctum', 'idempotency']);

        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $key = '1d6f0a66-7a62-4cb1-999c-81435c806998';

        $this->postJson('/api/v1/test-idempotency-scope', [], ['Idempotency-Key' => $key])
            ->assertOk();

        $permission = Permission::create(['code' => 'scope.changed', 'name' => 'Scope changed']);
        $user->directPermissions()->attach($permission);

        $this->postJson('/api/v1/test-idempotency-scope', [], ['Idempotency-Key' => $key])
            ->assertConflict();
    }
}
