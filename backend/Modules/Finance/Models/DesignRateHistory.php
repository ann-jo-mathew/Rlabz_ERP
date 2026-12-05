<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class DesignRateHistory extends Model
{
    protected $fillable = [
        'work_type',
        'old_rate',
        'new_rate',
        'changed_by',
    ];

    protected $casts = [
        'old_rate' => 'decimal:2',
        'new_rate' => 'decimal:2',
    ];

    public function changedByUser()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
