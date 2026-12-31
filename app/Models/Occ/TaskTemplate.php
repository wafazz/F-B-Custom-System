<?php

namespace App\Models\Occ;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskTemplate extends Model
{
    protected $fillable = [
        'branch_id', 'name', 'instruction', 'frequency', 'weekday', 'month_day', 'due_time',
        'needs_photos', 'needs_approval', 'assignee_user_id', 'assignee_role', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'needs_photos' => 'boolean',
            'needs_approval' => 'boolean',
            'is_active' => 'boolean',
            'weekday' => 'integer',
            'month_day' => 'integer',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }
}
