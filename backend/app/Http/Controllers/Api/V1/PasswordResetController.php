<?php

namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PasswordPolicy;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
/** Le mot de passe oublié. */
class PasswordResetController extends Controller
{
    /**
     * Envoie le lien par e-mail. La réponse ne dit jamais si le compte existe.
     *
     * Adresse : POST /auth/forgot-password.
     * Qui : tout le monde, sans être connecté.
     * Téléphone : page « Mot de passe oublié », bouton « Envoyer le lien ».
     * Site : page « Mot de passe oublié ».
     * Change : rien dans le compte. Un e-mail part si le compte existe.
     * Protection : 6 essais par minute. La réponse est toujours la même : on ne peut pas deviner qui a un compte.
     */
    public function forgot(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->string('email')))]);
        $data = $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink(['email' => $data['email']]);
        return response()->json(['message' => 'Si un compte correspond à cette adresse, un lien de réinitialisation a été envoyé.']);
    }

    /**
     * Enregistre le nouveau mot de passe.
     *
     * Adresse : POST /auth/reset-password.
     * Qui : tout le monde, avec le code reçu par e-mail.
     * Téléphone : page « Nouveau mot de passe », avec le code reçu par e-mail.
     * Site : page « Nouveau mot de passe ».
     * Change : le mot de passe. Tous les téléphones de la personne sont déconnectés.
     * Protection : il faut l’e-mail et le bon code, qui finit par expirer. 6 essais par minute.
     */
    public function reset(Request $request): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->string('email')))]);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordPolicy::rule()],
        ]);
        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'must_change_password' => false,
                'password_changed_at' => now(),
            ])->setRememberToken(Str::random(60));
            $user->save();
            $user->tokens()->delete();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => 'Le lien est invalide ou a expiré.'], 422);
        }
        return response()->json(['message' => 'Mot de passe réinitialisé. Vous pouvez vous connecter.']);
    }
}
