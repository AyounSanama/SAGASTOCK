<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Une réception de produits. */
class Receipt extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['organization_id', 'site_id', 'supplier_id', 'reference', 'order_reference', 'received_on', 'status', 'notes', 'created_by', 'validated_by', 'validated_at',
        'refused_by', 'refused_at', 'refusal_reason'];

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['received_on' => 'date', 'validated_at' => 'datetime', 'refused_at' => 'datetime'];
    }

    /** L’organisation. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Le site. */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /** Le fournisseur. */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** La personne qui a refusé, même si son compte est rangé aux archives. */
    public function refuser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refused_by')->withTrashed();
    }

    /**
     * Le brouillon reçoit sa réponse : validé ou refusé, une seule fois.
     * Si deux personnes répondent en même temps, seule la première compte.
     */
    public function leaveDraft(array $answer): void
    {
        $changed = static::whereKey($this->id)->where('status', 'draft')->update($answer);
        $this->refresh();
        if ($changed !== 1) {
            throw ValidationException::withMessages(['receipt' => $this->status === 'refused'
                ? 'Cette réception a déjà été refusée.'
                : 'Cette réception a déjà été validée.']);
        }
    }

    /** Les lignes. */
    public function items(): HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }
}
