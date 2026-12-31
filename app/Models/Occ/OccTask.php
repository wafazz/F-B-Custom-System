<?php

namespace App\Models\Occ;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $business_date
 * @property Carbon $due_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $approved_at
 * @property Carbon|null $rejected_at
 * @property Carbon|null $reminded_at
 */
class OccTask extends Model
{
    public const STATUSES = [
        'due' => 'Due',
        'pending_approval' => 'Pending approval',
        'done' => 'Done',
        'overdue' => 'Overdue',
    ];

    protected $fillable = [
        'task_template_id', 'branch_id', 'user_id', 'role', 'name', 'instruction', 'needs_photos', 'needs_approval',
        'business_date', 'due_at', 'status', 'note', 'submitted_by', 'submitted_at', 'is_late',
        'approved_by', 'approved_at', 'rejected_at', 'reject_reason', 'cover_note', 'reminded_at',
    ];

    protected function casts(): array
    {
        return [
            'needs_photos' => 'boolean',
            'needs_approval' => 'boolean',
            'is_late' => 'boolean',
            'business_date' => 'date',
            'due_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    /** @return MorphMany<CapturePhoto, $this> */
    public function photos(): MorphMany
    {
        return $this->morphMany(CapturePhoto::class, 'subject');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['due', 'overdue'], true);
    }
}
