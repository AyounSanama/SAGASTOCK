<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un réglage valable pour toute l'application. Exemple : la langue de départ. */
class AppSetting extends Model
{
    // Chaque réglage est rangé sous son nom, pas sous un numéro.
    protected $primaryKey = 'key';
    protected $keyType = 'string';
    public $incrementing = false;
    protected $fillable = ['key', 'value'];
}
