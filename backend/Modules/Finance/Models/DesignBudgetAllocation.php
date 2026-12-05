<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class DesignBudgetAllocation extends Model
{
    protected $fillable = [
        'amount_added',
        'previous_total',
        'new_total',
        'note',
        'created_by',
    ];

    protected $casts = [
        'amount_added'   => 'decimal:2',
        'previous_total' => 'decimal:2',
        'new_total'      => 'decimal:2',
    ];

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
