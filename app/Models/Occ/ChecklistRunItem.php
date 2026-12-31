<?php

namespace App\Models\Occ;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ChecklistRunItem extends Model
{
    protected $fillable = ['checklist_run_id', 'label', 'photo_required', 'is_done', 'skip_reason', 'note', 'sort_order'];

    protected function casts(): array
    {
        return ['photo_required' => 'boolean', 'is_done' => 'boolean'];
    }

    /** @return BelongsTo<ChecklistRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ChecklistRun::class, 'checklist_run_id');
    }

    /** @return MorphMany<CapturePhoto, $this> */
    public function photos(): MorphMany
    {
        return $this->morphMany(CapturePhoto::class, 'subject');
    }
}
