<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * L'e-mail « Choisissez votre mot de passe », en français.
 *
 * Deux cas :
 * - la personne a cliqué sur « Mot de passe oublié » ;
 * - son responsable a réinitialisé son mot de passe. Décision du porteur
 *   (22/12/2026) : c'est la personne elle-même qui choisit son nouveau mot
 *   de passe, personne d'autre ne le connaît.
 */
class ChoosePasswordNotification extends ResetPassword
{
    public function __construct(string $token, private bool $byManager = false)
    {
        parent::__construct($token);
    }

    /** Le texte de l'e-mail. */
    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject($this->byManager ? 'PharmaCare : choisissez votre nouveau mot de passe' : 'PharmaCare : mot de passe oublié')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line($this->byManager
                ? 'Votre responsable a réinitialisé le mot de passe de votre compte PharmaCare. Votre ancien mot de passe ne marche plus.'
                : 'Vous avez demandé à changer le mot de passe de votre compte PharmaCare.')
            ->action('Choisir mon mot de passe', $this->resetUrl($notifiable))
            ->line("Ce lien marche pendant {$minutes} minutes, une seule fois.")
            ->line($this->byManager
                ? 'Si le lien a expiré, utilisez « Mot de passe oublié » sur la page de connexion.'
                : 'Si vous n’avez rien demandé, ignorez cet e-mail : votre mot de passe ne change pas.')
            ->salutation('L’équipe PharmaCare');
    }
}
