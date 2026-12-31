<?php

namespace App\Models\Occ;

use Illuminate\Database\Eloquent\Model;

class ChecklistTemplateItem extends Model
{
    protected $fillable = ['checklist_template_id', 'label', 'photo_required', 'sort_order'];

    protected function casts(): array
    {
        return ['photo_required' => 'boolean'];
    }
}
