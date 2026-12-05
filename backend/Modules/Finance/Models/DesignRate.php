<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;

class DesignRate extends Model
{
    protected $fillable = [
        'work_type',
        'label',
        'unit_rate',
    ];

    protected $casts = [
        'unit_rate' => 'decimal:2',
    ];
}
