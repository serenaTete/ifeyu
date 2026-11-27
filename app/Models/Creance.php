<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Creance extends Model
{
    use HasUuids;

    protected $fillable = [
        'client_id',
        'facture_id',
        'montant_initial',
        'montant_restant',
        'date_echeance',
        'statut',
        'reglee',
    ];

    protected $casts = [
        'montant_initial' => 'decimal:2',
        'montant_restant' => 'decimal:2',
        'date_echeance'   => 'date',
        'reglee'          => 'boolean',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }
}