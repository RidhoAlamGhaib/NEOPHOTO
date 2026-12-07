<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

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

    /**
     * Nama, email, dan nomor HP yang dipakai pelanggan saat sesi ini dibayar.
     *
     * Booth mengirim session_id yang sama ke /booth/session (tersimpan sebagai
     * orders.`order-UC`) dan ke /booth/softfile (tersimpan sebagai session_name),
     * jadi keduanya bisa disambungkan. Dipakai untuk mengisi awal form member di
     * halaman soft file: kode OTP dikirim ke email yang memang sudah dia pakai.
     *
     * @return array{name: ?string, email: ?string, phone: ?string}|null
     */
    public function orderContact(): ?array
    {
        if ($this->session_name === null || $this->session_name === '') {
            return null;
        }

        $row = DB::table('orders')
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->where('orders.order-UC', $this->session_name)
            ->orderByDesc('orders.id')
            ->first(['customers.name', 'customers.email', 'customers.telp']);

        if ($row === null) {
            return null;
        }

        $clean = static fn (?string $value): ?string => ($value = trim((string) $value)) === '' || $value === '-'
            ? null
            : $value;

        $contact = [
            'name' => $clean($row->name),
            'email' => $clean($row->email),
            'phone' => $clean($row->telp),
        ];

        return $contact['email'] === null && $contact['phone'] === null ? null : $contact;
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
