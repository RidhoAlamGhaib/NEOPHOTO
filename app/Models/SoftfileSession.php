<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One booth session's soft file: a Google Drive folder the customer reaches through
 * /s/{code}. Kept for a few days (expires_at); a member can keep it for months (held_until).
 * The booth removes the Drive folder once it is no longer kept and reports deleted_at.
 *
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $held_until
 * @property CarbonInterface|null $deleted_at
 */
class SoftfileSession extends Model
{
    protected $fillable = [
        'code',
        'folder_id',
        'session_name',
        'machine',
        'outlet',
        'expires_at',
        'held_until',
        'member_id',
        'deleted_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'held_until' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(CustomerMembership::class, 'member_id');
    }

    /** Until when the photos stay: the later of the free period and a member's hold. */
    public function keepUntil(): CarbonInterface
    {
        return $this->held_until && $this->held_until->greaterThan($this->expires_at)
            ? $this->held_until
            : $this->expires_at;
    }

    public function isHeld(): bool
    {
        return $this->held_until !== null && $this->held_until->isFuture();
    }

    public function isGone(): bool
    {
        return $this->deleted_at !== null || $this->keepUntil()->isPast();
    }

    /** Past their time and not removed yet: the booth should remove these. */
    public function scopeDue(Builder $query): Builder
    {
        $now = now();

        return $query->whereNull('deleted_at')
            ->where('expires_at', '<=', $now)
            ->where(fn (Builder $q) => $q->whereNull('held_until')->orWhere('held_until', '<=', $now));
    }

    /** Kept by a member right now. */
    public function scopeHeld(Builder $query): Builder
    {
        return $query->whereNull('deleted_at')->where('held_until', '>', now());
    }
}
