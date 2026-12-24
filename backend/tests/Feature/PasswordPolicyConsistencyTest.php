<?php

namespace Tests\Feature;

use App\Support\PasswordPolicy;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Vérifie que la règle du mot de passe est la même partout. */
class PasswordPolicyConsistencyTest extends TestCase
{
    public function test_seven_characters_are_rejected_and_eight_secure_characters_are_accepted(): void
    {
        $rules = ['password' => ['required', 'confirmed', PasswordPolicy::rule()]];

        $this->assertTrue(Validator::make([
            'password' => 'Aa1!aaa',
            'password_confirmation' => 'Aa1!aaa',
        ], $rules)->fails());

        $this->assertFalse(Validator::make([
            'password' => 'Aa1!aaaa',
            'password_confirmation' => 'Aa1!aaaa',
        ], $rules)->fails());
    }
}
