<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Drug extends Model
{
    protected $table = 'drugs';

    protected $fillable = [
        'name',
        'code',
        'cut_off',
    ];

    protected $casts = [
        'cut_off' => 'integer',
    ];

    public function patientTests(): HasMany
    {
        return $this->hasMany(PatientTest::class, 'DrugId', 'id');
    }
}
