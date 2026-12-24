<?php

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * Quand un mot de passe change, les pages Web ouvertes avec l'ancien mot de
 * passe sont déconnectées. Laravel sait déjà le faire : on lui dit seulement
 * de regarder la porte « web », car les téléphones ont leurs propres jetons.
 */
class CloseOldSessions extends AuthenticateSession
{
    /** Dit quelle porte de connexion surveiller. */
    protected function guard()
    {
        // La porte du site Web, toujours celle-là.
        return $this->auth->guard('web');
    }
}
