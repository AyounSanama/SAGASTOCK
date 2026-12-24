<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
/** Un téléphone relié à un compte. */
class Device extends Model {
    use HasUuids;
    public $incrementing = false; protected $keyType = 'string';
    protected $fillable = ['user_id', 'name', 'platform', 'fingerprint', 'last_seen_at', 'revoked_at'];
    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array { return ['last_seen_at' => 'datetime', 'revoked_at' => 'datetime']; }
    /** La personne. */
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
