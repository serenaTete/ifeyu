<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Facture extends Model
{
    use HasUuids;

    protected $fillable = [
        'numero', 'client_id', 'date', 'prestations', 'produits',
        'sous_total', 'remise', 'montant_total', 'montant_paye', 'reste_a_payer', 'statut',
    ];

    protected $casts = [
        'prestations' => 'array',
        'produits'    => 'array',
    ];

    

    public function client()    { return $this->belongsTo(Client::class); }
    public function paiements() { return $this->hasMany(Paiement::class); }
    public function creance()   { return $this->hasOne(Creance::class); }
}