<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * L'e-mail « Votre compte est créé », en français, avec les identifiants.
 * Il part tout de suite : le mot de passe n'est rangé dans aucune file
 * d'attente, ni dans la base.
 */
class NewAccountNotification extends Notification
{
    public function __construct(#[\SensitiveParameter] private string $password) {}

    /** Par e-mail seulement. */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Le texte de l'e-mail. */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('PharmaCare : votre compte est créé')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Votre compte PharmaCare est créé. Voici vos identifiants :')
            ->line('Identifiant : '.($notifiable->username ?: $notifiable->email))
            ->line('Mot de passe provisoire : '.$this->password)
            ->action('Me connecter', route('login'))
            ->line('À votre première connexion, vous devez choisir votre propre mot de passe.')
            ->line('Ne donnez ce mot de passe à personne. Si vous n’attendiez pas ce compte, prévenez votre responsable.')
            ->salutation('L’équipe PharmaCare');
    }
}
