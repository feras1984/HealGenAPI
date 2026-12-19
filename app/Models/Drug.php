<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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

    public static function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }
}
