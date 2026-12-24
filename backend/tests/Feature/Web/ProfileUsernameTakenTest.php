<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bug vu par le porteur le 22/12/2026 : changer son identifiant pour « Sago »
 * alors que « sago » existe donnait une erreur 500. Il faut un message clair.
 */
class ProfileUsernameTakenTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_taken_username_gives_a_message_not_an_error(): void
    {
        $this->seed();
        User::factory()->create(['username' => 'sago']);
        $me = User::factory()->create(['username' => 'admin1', 'email' => 'moi@example.test']);

        $this->actingAs($me)->from('/profile')->put('/profile', [
            'first_name' => 'Administrateur', 'last_name' => 'PharmaCare',
            'username' => 'Sago', 'email' => 'moi@example.test', 'phone' => '+237 600000000',
        ])->assertRedirect('/profile')->assertSessionHasErrors('username');

        $this->assertSame('admin1', $me->fresh()->username);
    }
}
