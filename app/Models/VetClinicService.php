<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VetClinicService extends Model
{
    protected $table = 'vet_clinic_services';

    public $timestamps = false;

    public $incrementing = false;

    protected $fillable = [
        'vet_profile_id',
        'service',
    ];

    public function vetProfile(): BelongsTo
    {
        return $this->belongsTo(VetProfile::class, 'vet_profile_id');
    }
}
