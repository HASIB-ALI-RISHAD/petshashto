<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VetAcceptedSpecies extends Model
{
    protected $table = 'vet_accepted_species';

    public $timestamps = false;

    public $incrementing = false;

    protected $fillable = [
        'vet_profile_id',
        'species',
    ];

    public function vetProfile(): BelongsTo
    {
        return $this->belongsTo(VetProfile::class, 'vet_profile_id');
    }
}
