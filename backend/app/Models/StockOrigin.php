<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** D'où viennent les boîtes : l'ONG qui les apporte et le bailleur qui les paie. */
class StockOrigin extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'organization_id', 'ngo_name', 'donor_id', 'donor_name'];

    /** Ce que le téléphone reçoit : le numéro et le nom, rien de plus. */
    protected $visible = ['id', 'label'];

    protected $appends = ['label'];

    /** Le nom à montrer : « ONG Essai Santé / NGOSSO ». */
    public function getLabelAttribute(): string
    {
        return $this->ngo_name.' / '.$this->donor_name;
    }
}
