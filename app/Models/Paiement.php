<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Paiement extends Model
{
    use HasUuids;

    protected $fillable = [
        'facture_id',
        'reference_recu',
        'montant',
        'mode_paiement',
        'date_paiement',
        'reference_transaction',
    ];

    protected $casts = [
        'montant'       => 'decimal:2',
        'date_paiement' => 'datetime',
    ];

    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }
}