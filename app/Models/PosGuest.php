<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An unregistered walk-in customer, identified by phone across all branches.
 *
 * @property int $id
 * @property string $phone
 * @property string $nickname
 * @property int|null $first_seen_branch_id
 * @property int|null $linked_user_id
 * @property int $visit_count
 * @property Carbon|null $last_visit_at
 * @property bool $marketing_consent
 * @property Carbon|null $consented_at
 */
class PosGuest extends Model
{
    protected $fillable = [
        'phone',
        'nickname',
        'first_seen_branch_id',
        'linked_user_id',
        'visit_count',
        'last_visit_at',
        'marketing_consent',
        'consented_at',
        'messages_opted_out_at',
    ];

    protected function casts(): array
    {
        return [
            'visit_count' => 'integer',
            'last_visit_at' => 'datetime',
            'marketing_consent' => 'boolean',
            'consented_at' => 'datetime',
            'messages_opted_out_at' => 'datetime',
        ];
    }

    /**
     * Normalise a Malaysian-style phone to E.164 (+60…).
     * Returns null when the input cannot be a valid phone number.
     */
    public static function normalisePhone(string $raw): ?string
    {
        $digits = preg_replace('/[\s\-\(\)\.]/', '', trim($raw)) ?? '';

        if (str_starts_with($digits, '+')) {
            $candidate = '+'.preg_replace('/\D/', '', substr($digits, 1));
        } elseif (str_starts_with($digits, '00')) {
            $candidate = '+'.preg_replace('/\D/', '', substr($digits, 2));
        } elseif (str_starts_with($digits, '0')) {
            $candidate = '+60'.preg_replace('/\D/', '', substr($digits, 1));
        } else {
            $candidate = '+'.preg_replace('/\D/', '', $digits);
        }

        return preg_match('/^\+\d{8,15}$/', $candidate) ? $candidate : null;
    }

    public function firstSeenBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'first_seen_branch_id');
    }

    public function linkedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_user_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'pos_guest_id');
    }
}
