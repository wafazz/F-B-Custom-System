<?php

namespace App\Models\Occ;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $business_date
 * @property Carbon|null $opens_at
 * @property Carbon $deadline_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $alerted_at
 */
class ChecklistRun extends Model
{
    protected $fillable = [
        'checklist_template_id', 'branch_id', 'name', 'type', 'business_date', 'opens_at', 'deadline_at',
        'submitted_by', 'submitted_at', 'is_late', 'cover_note', 'reminded_at', 'alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'business_date' => 'date',
            'opens_at' => 'datetime',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reminded_at' => 'datetime',
            'alerted_at' => 'datetime',
            'is_late' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    /** @return HasMany<ChecklistRunItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ChecklistRunItem::class)->orderBy('sort_order');
    }
}
