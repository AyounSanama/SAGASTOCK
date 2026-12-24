<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Un petit message pour la cloche. */
class OperationalNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly array $payload) {}

    /** Où envoyer le message : dans la cloche. */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** Ce que contient le message. */
    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }
}
