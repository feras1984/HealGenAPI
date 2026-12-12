<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientTest extends Model
{
    protected $table = 'PatientTests';
    protected $primaryKey = 'Id';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    protected $fillable = [
        'PatientHeaderId',
        'DrugId',
        'Substance',
        'SoftwareResult',
        'VisualResult',
    ];

    protected $casts = [
        'DrugId' => 'integer',
    ];

    public function patientHeader(): BelongsTo
    {
        return $this->belongsTo(PatientHeader::class, 'PatientHeaderId', 'Id');
    }

    public function drug(): BelongsTo
    {
        return $this->belongsTo(Drug::class, 'DrugId', 'id');
    }
}
