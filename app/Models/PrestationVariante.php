<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrestationVariante extends Model
{
    use HasUuids;

    protected $fillable = [
        'prestation_id',
        'nom',
        'valeurs',
        'est_actif',
    ];

    protected $casts = [
        'valeurs' => 'array',
        'est_actif' => 'boolean',
    ];

    public function prestation(): BelongsTo
    {
        return $this->belongsTo(Prestation::class);
    }
}