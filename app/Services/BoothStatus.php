<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Last status each booth sent (POST /booth/heartbeat, once a minute): kept in the
 * cache, one entry per machine, so no table is needed. A machine that has not
 * reported for ONLINE_SECONDS counts as off; one silent for FORGET_DAYS is dropped.
 */
class BoothStatus
{
    public const ONLINE_SECONDS = 180;

    public const LOW_PAPER = 50;

    private const INDEX_KEY = 'booth_status_index';

    private const FORGET_DAYS = 30;

    /**
     * @param  array<string, mixed>  $status
     */
    public function record(string $machine, array $status): void
    {
        $status['machine'] = $machine;
        $status['received_at'] = Carbon::now()->getTimestamp();
        Cache::forever($this->key($machine), $status);

        $index = Cache::get(self::INDEX_KEY, []);
        if (! in_array($machine, $index, true)) {
            $index[] = $machine;
            Cache::forever(self::INDEX_KEY, $index);
        }
    }

    /**
     * Every machine with its last status, by outlet then name.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $now = Carbon::now()->getTimestamp();
        $index = Cache::get(self::INDEX_KEY, []);
        $keep = [];
        $machines = [];
        foreach ($index as $machine) {
            $status = Cache::get($this->key($machine));
            if (! is_array($status) || $now - (int) ($status['received_at'] ?? 0) > self::FORGET_DAYS * 86400) {
                Cache::forget($this->key($machine));

                continue;
            }
            $keep[] = $machine;
            $machines[] = $this->describe($status, $now);
        }
        if (count($keep) !== count($index)) {
            Cache::forever(self::INDEX_KEY, $keep);
        }
        usort($machines, fn (array $a, array $b): int => strnatcasecmp((string) $a['outlet'], (string) $b['outlet'])
            ?: strnatcasecmp((string) $a['machine'], (string) $b['machine']));

        return $machines;
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     */
    private function describe(array $s, int $now): array
    {
        $ago = max(0, $now - (int) $s['received_at']);
        $online = $ago <= self::ONLINE_SECONDS;
        $state = (string) ($s['state'] ?? '');
        $left = isset($s['paper_left']) && is_numeric($s['paper_left']) ? (int) $s['paper_left'] : null;
        $total = isset($s['paper_total']) && is_numeric($s['paper_total']) ? (int) $s['paper_total'] : null;
        $printerLeft = isset($s['paper_left_printer']) && is_numeric($s['paper_left_printer']) ? (int) $s['paper_left_printer'] : null;

        return [
            'machine' => (string) $s['machine'],
            'outlet' => (string) ($s['outlet'] ?? ''),
            'online' => $online,
            'status' => match (true) {
                ! $online => 'off',
                $state === 'session' => 'session',      // a customer is on it: show that first
                ($s['printer_ok'] ?? null) === false => 'problem',
                $state === 'admin' => 'admin',
                default => 'idle',
            },
            'screen' => (string) ($s['screen'] ?? ''),
            'paper_left' => $left,
            'paper_total' => $total,
            'paper_pct' => $left !== null && $total ? (int) min(100, round($left * 100 / $total)) : null,
            'paper_level' => $left === null ? 'unknown' : ($left <= 0 ? 'empty' : ($left <= self::LOW_PAPER ? 'low' : 'ok')),
            'paper_left_printer' => $printerLeft,
            'err_count' => (int) ($s['err_count'] ?? 0),
            'printer' => (string) ($s['printer'] ?? ''),
            'printer_ok' => $s['printer_ok'] ?? null,
            'version' => (string) ($s['version'] ?? ''),
            'disk_free_gb' => $s['disk_free_gb'] ?? null,
            'last_session_min' => $s['last_session_min'] ?? null,
            'seen_ago' => $this->ago($ago),
            'seen_at' => Carbon::createFromTimestamp((int) $s['received_at'])->timezone(config('app.timezone'))->format('d M H:i'),
        ];
    }

    private function ago(int $seconds): string
    {
        return match (true) {
            $seconds < 90 => 'baru saja',
            $seconds < 3600 => intdiv($seconds, 60).' menit lalu',
            $seconds < 86400 => intdiv($seconds, 3600).' jam lalu',
            default => intdiv($seconds, 86400).' hari lalu',
        };
    }

    private function key(string $machine): string
    {
        return 'booth_status:'.md5($machine);
    }
}
