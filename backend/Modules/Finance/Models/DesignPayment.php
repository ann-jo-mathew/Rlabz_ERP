<?php

namespace Modules\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Modules\Project\Models\Project;

class DesignPayment extends Model
{
    protected $fillable = [
        'student_id',
        'project_id',
        'design_ticket_id',
        'amount',
        'breakdown_json',
        'payment_date',
        'notes',
        'paid_by',
    ];

    protected $casts = [
        'amount'         => 'decimal:2',
        'breakdown_json' => 'array',
        'payment_date'   => 'date',
    ];

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function paidByUser()
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
