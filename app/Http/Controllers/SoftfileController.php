<?php

namespace App\Http\Controllers;

use App\Models\CustomerMembership;
use App\Models\SoftfileSession;
use App\Services\SoftfileDrive;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Soft file page: the QR on the print opens /s/{code}. The customer sees the session's
 * photos and videos (from its Google Drive folder), how long they stay, and can keep
 * them for months by being a member.
 *
 * The booth (X-Api-Key, through the hidden bridge page like the other /booth calls):
 *   POST /booth/softfile      {code, folder_id, session_id, booth_name, outlet, created_ts}
 *   POST /booth/softfile/due  {booth_name, deleted: [folder_id, ...]}
 *        -> {due: [folder_id, ...], held: [folder_id, ...]}: remove the due ones from
 *           Drive and report them in "deleted" next time; never remove a held one.
 */
class SoftfileController extends Controller
{
    public const CODE_PATTERN = '[A-Za-z0-9]{6,16}';

    private const HOLD_SESSION_KEY = 'softfile_hold_code';

    // ── Booth ───────────────────────────────────────────────────────────────

    private function authorized(Request $r): bool
    {
        $key = (string) config('services.booth.key', '');

        return $key !== '' && hash_equals($key, (string) $r->header('X-Api-Key', ''));
    }

    private static function str(Request $r, string $k, int $max): string
    {
        $v = $r->input($k);

        return is_scalar($v) ? mb_substr(trim((string) $v), 0, $max, 'UTF-8') : '';
    }

    public function register(Request $r): JsonResponse
    {
        if (! $this->authorized($r)) {
            return response()->json(['error' => 'unauthorized'], 401);
        }
        $code = self::str($r, 'code', 16);
        $folder = self::str($r, 'folder_id', 80);
        if (! preg_match('/^'.self::CODE_PATTERN.'$/', $code) || ! preg_match('/^[A-Za-z0-9_-]{10,80}$/', $folder)) {
            return response()->json(['error' => 'code or folder_id invalid'], 422);
        }

        $existing = SoftfileSession::query()->where('folder_id', $folder)->first();
        if (! $existing && SoftfileSession::query()->where('code', $code)->exists()) {
            return response()->json(['error' => 'code already used'], 409);
        }
        if ($existing) {
            return $this->registered($existing, true);
        }

        // Sent late (the booth was offline)? The free days count from the session itself.
        $created = now();
        $ts = $r->input('created_ts');
        if (is_numeric($ts)) {
            $at = now()->setTimestamp((int) $ts);
            if ($at->lessThan($created) && $at->greaterThan(now()->subDays(30))) {
                $created = $at;
            }
        }

        try {
            $row = SoftfileSession::create([
                'code' => $code,
                'folder_id' => $folder,
                'session_name' => self::str($r, 'session_id', 120) ?: null,
                'machine' => self::str($r, 'booth_name', 80) ?: null,
                'outlet' => self::str($r, 'outlet', 120) ?: null,
                'expires_at' => $created->copy()->addDays(self::days()),
            ]);
        } catch (QueryException) {
            // Sent twice at the same moment: the other request saved it.
            $row = SoftfileSession::query()->where('folder_id', $folder)->first();
            if (! $row) {
                return response()->json(['error' => 'code already used'], 409);
            }

            return $this->registered($row, true);
        }

        return $this->registered($row, false);
    }

    private function registered(SoftfileSession $row, bool $duplicate): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'code' => $row->code,
            'url' => route('softfile.show', $row->code),
            'expires_at' => $row->expires_at->toIso8601String(),
            'duplicate' => $duplicate,
        ]);
    }

    public function due(Request $r): JsonResponse
    {
        if (! $this->authorized($r)) {
            return response()->json(['error' => 'unauthorized'], 401);
        }
        $deleted = array_values(array_filter(
            (array) $r->input('deleted', []),
            fn ($id) => is_string($id) && preg_match('/^[A-Za-z0-9_-]{10,80}$/', $id)
        ));
        if ($deleted !== []) {
            // Only folders that were due: a held one reported by mistake stays listed.
            SoftfileSession::query()->due()->whereIn('folder_id', array_slice($deleted, 0, 500))
                ->update(['deleted_at' => now()]);
        }

        // This booth's own folders first; ones no booth removed for two days go to any booth.
        $machine = self::str($r, 'booth_name', 80);
        $due = SoftfileSession::query()->due()
            ->where(fn ($q) => $q->where('machine', $machine)->orWhere('expires_at', '<=', now()->subDays(2)))
            ->orderByRaw('CASE WHEN machine = ? THEN 0 ELSE 1 END', [$machine])
            ->orderBy('expires_at')->limit(200)->pluck('folder_id');
        $held = SoftfileSession::query()->held()->pluck('folder_id');

        return response()->json(['ok' => true, 'due' => $due, 'held' => $held]);
    }

    // ── Customer page ───────────────────────────────────────────────────────

    public function show(Request $r, string $code, SoftfileDrive $drive): Response
    {
        $row = SoftfileSession::query()->with('member')->where('code', $code)->first();
        $member = $r->user('member');
        $member = $member instanceof CustomerMembership ? $member : null;

        if (! $row) {
            // Normally the booth's message arrives within seconds of the print.
            return response()->view('softfile.show', [
                'state' => 'pending', 'row' => null, 'files' => null, 'member' => $member,
                'contact' => null, 'code' => $code, 'days' => self::days(), 'holdDays' => self::holdDays(),
            ], 404)->header('Cache-Control', 'no-store');
        }

        // Came back logged in after registering or logging in from this page: keep it now.
        if ($member && $r->session()->pull(self::HOLD_SESSION_KEY) === $row->code && ! $row->isGone()) {
            $this->hold($row, $member);
            $r->session()->flash('softfileStatus', 'held');
        }
        if (! $member) {
            $r->session()->put(self::HOLD_SESSION_KEY, $row->code);
        }

        $state = $row->isGone() ? 'gone' : 'ready';
        $files = $state === 'ready' ? $drive->files($row->folder_id) : null;

        return response()->view('softfile.show', [
            'state' => $state, 'row' => $row, 'files' => $files, 'member' => $member,
            // Hanya untuk yang belum masuk: form daftar diisi awal dari data pesanannya.
            'contact' => $member === null ? $row->orderContact() : null,
            'code' => $row->code, 'days' => self::days(), 'holdDays' => self::holdDays(),
        ])->header('Cache-Control', 'no-store');
    }

    public function keep(Request $r, string $code): RedirectResponse
    {
        $row = SoftfileSession::query()->where('code', $code)->firstOrFail();
        $member = $r->user('member');
        abort_unless($member instanceof CustomerMembership, 403);

        if ($row->isGone()) {
            return redirect()->route('softfile.show', $code);
        }
        $this->hold($row, $member);

        return redirect()->route('softfile.show', $code)->with('softfileStatus', 'held');
    }

    private function hold(SoftfileSession $row, CustomerMembership $member): void
    {
        $until = now()->addDays(self::holdDays());
        $row->forceFill([
            'held_until' => $row->held_until && $row->held_until->greaterThan($until) ? $row->held_until : $until,
            'member_id' => $row->member_id ?? $member->id,
        ])->save();
    }

    private static function days(): int
    {
        return max(1, (int) config('services.softfile.days', 3));
    }

    private static function holdDays(): int
    {
        return max(1, (int) config('services.softfile.hold_days', 90));
    }
}
