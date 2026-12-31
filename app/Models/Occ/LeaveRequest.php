<?php

namespace App\Models\Occ;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property Carbon|null $replacement_accepted_at
 * @property Carbon|null $manager_approved_at
 * @property Carbon|null $final_approved_at
 * @property Carbon|null $rejected_at
 */
class LeaveRequest extends Model
{
    public const TYPES = [
        'annual' => 'Annual',
        'sick' => 'Sick',
        'emergency' => 'Emergency',
        'unpaid' => 'Unpaid',
        'other' => 'Other',
    ];

    public const STATUSES = [
        'awaiting_replacement' => 'Waiting for replacement',
        'awaiting_manager' => 'Waiting for branch manager',
        'awaiting_final' => 'Waiting for admin / owner',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ];

    protected $fillable = [
        'user_id', 'branch_id', 'replacement_user_id', 'type', 'start_date', 'end_date', 'reason',
        'attachment_path', 'status', 'replacement_accepted_at', 'manager_id', 'manager_approved_at',
        'final_id', 'final_approved_at', 'rejected_by', 'rejected_at', 'reject_reason',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'replacement_accepted_at' => 'datetime',
            'manager_approved_at' => 'datetime',
            'final_approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /** Requests that are not rejected and share at least one day with the range. */
    public function scopeOverlapping(Builder $query, string $start, string $end): Builder
    {
        return $query->where('status', '!=', 'rejected')
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function replacement(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replacement_user_id')->withTrashed();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}
