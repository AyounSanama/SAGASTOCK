<?php

namespace App\Enums;

/** L'état d'une étape de l'assistant : pas ouverte, en cours, faite… */
enum ConfigurationStepState: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Valid = 'valid';
    case NeedsCorrection = 'needs_correction';

    /** Le nom affiché à l’écran. */
    public function label(): string
    {
        return match ($this) {
            self::NotStarted => 'Non commencée',
            self::InProgress => 'En cours',
            self::Valid => 'Validée',
            self::NeedsCorrection => 'À corriger',
        };
    }
}
