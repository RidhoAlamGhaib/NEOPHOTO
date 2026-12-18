<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The frames the booths use, read from the same public Google Drive folder the booths
 * sync from (PNGs in its sub-folders, all shown together). Nothing is stored on the
 * website: only the list is cached, the pictures are shown from Google's servers.
 */
class FrameCatalog
{
    private const DRIVE_API = 'https://www.googleapis.com/drive/v3/files';

    private const FOLDER_MIME = 'application/vnd.google-apps.folder';

    private const CACHE_KEY = 'frame_catalog_v4';

    private const LAST_GOOD_KEY = 'frame_catalog_last_good_v2';

    private const ERROR_KEY = 'frame_catalog_last_error';

    public function configured(): bool
    {
        return $this->folderId() !== '' && $this->apiKey() !== '';
    }

    /**
     * The frames per Drive sub-folder (its name is the product type, e.g. "101"),
     * newest frame first in each; frames loose in the main folder come last as "".
     *
     * @return array<int, array{folder: string, frames: array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool}>}>
     */
    public function groups(): array
    {
        if (! $this->configured()) {
            return [];
        }

        // One list for every visitor. Older than cache_minutes: still shown right away, and
        // refreshed from Drive after the page has been sent, so nobody waits for Drive.
        $fresh = max(1, (int) config('services.frames.cache_minutes', 10)) * 60;

        try {
            return Cache::flexible(self::CACHE_KEY, [$fresh, 7 * 24 * 3600], fn (): array => $this->fetchOrLastGood());
        } catch (Throwable) {
            return [];      // nothing has worked yet: not cached, a later visit tries again
        }
    }

    /**
     * The list from Drive; when Drive fails, the last list that worked.
     *
     * @return array<int, array{folder: string, frames: array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool}>}>
     */
    private function fetchOrLastGood(): array
    {
        $last = Cache::get(self::LAST_GOOD_KEY);
        $error = Cache::get(self::ERROR_KEY);
        if (! is_array($last) && is_array($error) && ($error['ts'] ?? 0) > now()->getTimestamp() - 60) {
            // Failed less than a minute ago and nothing to show: don't make this visitor wait.
            throw new \RuntimeException('Drive failed recently');
        }
        try {
            $frames = $this->fetch();
        } catch (Throwable $e) {
            Log::warning('[frames] Drive list failed: '.$e->getMessage());
            Cache::put(self::ERROR_KEY, ['ts' => now()->getTimestamp(), 'at' => now()->toDateTimeString(),
                'message' => mb_substr($e->getMessage(), 0, 500)], now()->addDay());
            if (is_array($last)) {
                return $last;
            }
            throw $e;
        }
        Cache::forever(self::LAST_GOOD_KEY, $frames);
        Cache::forget(self::ERROR_KEY);

        return $frames;
    }

    /**
     * For the dashboard check page: what is set, what Drive answers right now, and what
     * to do about it. A working answer also refreshes the catalog at once.
     *
     * @return array<string, mixed>
     */
    public function diagnose(): array
    {
        $out = [
            'folder_set' => $this->folderId() !== '',
            'key_set' => $this->apiKey() !== '',
            'folder' => $this->mask($this->folderId()),
            'key' => $this->mask($this->apiKey()),
            'config_cached' => app()->configurationIsCached(),
            'last_error' => Cache::get(self::ERROR_KEY),
            'shown' => self::countFrames((array) Cache::get(self::LAST_GOOD_KEY, [])),
            'live' => null,
            'ok' => false,
        ];
        if (! $this->configured()) {
            $out['hint'] = 'Isi FRAMES_DRIVE_FOLDER_ID dan FRAMES_DRIVE_API_KEY di file .env website '
                .'(nilainya sama dengan "ID folder frame" dan "Google API key" di Setting mesin).'
                .($out['config_cached'] ? ' Config website sedang ter-cache, jadi isi .env belum terbaca: '
                    .'hapus file bootstrap/cache/config.php lewat File Manager Plesk, lalu buka halaman ini lagi.' : '');

            return $out;
        }

        $start = microtime(true);
        try {
            $response = $this->request([
                'q' => "'{$this->folderId()}' in parents and trashed = false",
                'key' => $this->apiKey(),
                'fields' => 'files(id, name, mimeType)',
                'pageSize' => 200,
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
            ]);
            $ms = (int) round((microtime(true) - $start) * 1000);
            $files = $response->successful() ? (array) $response->json('files', []) : [];
            $out['live'] = [
                'status' => $response->status(),
                'ms' => $ms,
                'error' => (string) $response->json('error.message', ''),
                'folders' => count(array_filter($files, fn ($f) => ($f['mimeType'] ?? '') === self::FOLDER_MIME)),
                'items' => count($files),
            ];
        } catch (Throwable $e) {
            $out['live'] = ['status' => 0, 'ms' => (int) round((microtime(true) - $start) * 1000),
                'error' => mb_substr($e->getMessage(), 0, 300), 'folders' => 0, 'items' => 0];
        }

        $live = $out['live'];
        $error = strtolower($live['error']);
        if ($live['status'] === 0) {
            $out['hint'] = 'Server hosting tidak bisa menghubungi www.googleapis.com (koneksi keluar diblok atau '
                .'terlalu lama). Minta pihak hosting membuka akses keluar HTTPS ke www.googleapis.com.';
        } elseif (str_contains($error, 'referer') || str_contains($error, 'referrer')) {
            $out['hint'] = 'API key dibatasi "HTTP referrer", jadi ditolak saat dipakai dari server. Google Cloud '
                .'Console > Credentials > API key itu > Application restrictions: pilih "None" (atau "IP addresses" '
                .'dengan IP server website). API restrictions tetap "Google Drive API".';
        } elseif (str_contains($error, 'has not been used') || str_contains($error, 'disabled')) {
            $out['hint'] = 'Google Drive API belum di-enable di project API key ini: Google Cloud Console > '
                .'APIs & Services > Library > Google Drive API > Enable.';
        } elseif (str_contains($error, 'api key not valid') || str_contains($error, 'api_key_invalid')) {
            $out['hint'] = 'API key salah ketik atau sudah dihapus. Salin ulang dari Google Cloud Console > Credentials.';
        } elseif ($live['status'] !== 200) {
            $out['hint'] = 'Google menolak permintaan (HTTP '.$live['status'].'): '.$live['error'];
        } elseif ($live['items'] === 0) {
            $out['hint'] = 'Folder terbaca kosong: ID folder salah, atau folder belum dibagikan ke publik. Di Google '
                .'Drive: klik kanan folder > Bagikan > Akses umum: "Siapa saja yang memiliki link" > Viewer.';
        } else {
            try {
                Cache::forget(self::CACHE_KEY);
                Cache::forget('illuminate:cache:flexible:created:'.self::CACHE_KEY);
                Cache::forget(self::ERROR_KEY);
                $out['shown'] = self::countFrames($this->groups());
                $out['ok'] = $out['shown'] > 0;
                $out['hint'] = $out['ok']
                    ? 'Beres. Daftar frame sudah diperbarui, halaman Katalog Frame sudah menampilkan '.$out['shown'].' frame.'
                    : 'Folder terbaca, tapi belum ada file PNG/JPG di dalamnya atau di subfoldernya.';
            } catch (Throwable $e) {
                $out['hint'] = 'Folder terbaca, tapi mengambil isi subfolder gagal: '.mb_substr($e->getMessage(), 0, 200);
            }
        }

        return $out;
    }

    /**
     * Total frames in groups().
     *
     * @param  array<int, array{folder: string, frames: array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool}>}>  $groups
     */
    public static function countFrames(array $groups): int
    {
        return array_sum(array_map(fn (array $group): int => count($group['frames']), $groups));
    }

    /**
     * @return array<int, array{folder: string, frames: array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool}>}>
     */
    private function fetch(): array
    {
        $newSince = Carbon::now()->subDays(max(0, (int) config('services.frames.new_days', 14)));
        $groups = [];
        $loose = [];

        foreach ($this->children($this->folderId()) as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '' || str_starts_with($name, '_')) {
                continue;                              // "_arsip" and the like stay off the page
            }
            if (($item['mimeType'] ?? '') === self::FOLDER_MIME) {
                $frames = $this->toFrames($this->children((string) $item['id']), $newSince);
                if ($frames !== []) {
                    $groups[] = ['folder' => $name, 'frames' => $frames];
                }
            } else {
                $loose[] = $item;
            }
        }
        $frames = $this->toFrames($loose, $newSince);
        if ($frames !== []) {
            $groups[] = ['folder' => '', 'frames' => $frames];
        }

        return array_map(fn (array $group): array => [
            'folder' => $group['folder'],
            'frames' => array_map(function (array $frame): array {
                unset($frame['created']);

                return $frame;
            }, $group['frames']),
        ], $groups);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool, created: string}>
     */
    private function toFrames(array $items, Carbon $newSince): array
    {
        $frames = [];
        foreach ($items as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            // Drive's file type decides, not the name: a copy named "Salinan X" (no ".png")
            // is still a frame.
            $mime = (string) ($item['mimeType'] ?? '');
            $isImage = $mime !== '' ? str_starts_with($mime, 'image/') : (bool) preg_match('/\.(png|jpe?g|webp)$/i', $name);
            if (! $isImage || $name === '' || str_starts_with($name, '_')) {
                continue;
            }
            $id = (string) ($item['id'] ?? '');
            if (! preg_match('/^[A-Za-z0-9_-]{10,}$/', $id)) {
                continue;
            }
            $created = (string) ($item['createdTime'] ?? '');
            $frames[] = [
                'id' => $id,
                'name' => $this->label((string) preg_replace('/\.(png|jpe?g|webp|gif|heic)$/i', '', $name)),
                // Google's image server directly (no redirect), sized for the grid.
                'image' => 'https://lh3.googleusercontent.com/d/'.$id.'=w480',
                'srcset' => 'https://lh3.googleusercontent.com/d/'.$id.'=w360 360w, '
                    .'https://lh3.googleusercontent.com/d/'.$id.'=w720 720w',
                'fallback' => 'https://drive.google.com/thumbnail?id='.$id.'&sz=w480',
                'new' => $created !== '' && Carbon::parse($created)->greaterThanOrEqualTo($newSince),
                'created' => $created,
            ];
        }
        usort($frames, fn (array $a, array $b): int => strcmp($b['created'], $a['created']));

        return $frames;
    }

    /**
     * Children of a public Drive folder (every page).
     *
     * @return array<int, array<string, mixed>>
     */
    private function children(string $folderId): array
    {
        $out = [];
        $token = null;
        do {
            $query = [
                'q' => "'{$folderId}' in parents and trashed = false",
                'key' => $this->apiKey(),
                'fields' => 'nextPageToken, files(id, name, mimeType, createdTime)',
                'pageSize' => 1000,
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
            ];
            if ($token) {
                $query['pageToken'] = $token;
            }
            $response = $this->request($query)->throw();
            $out = array_merge($out, $response->json('files', []));
            $token = $response->json('nextPageToken');
        } while ($token);

        return $out;
    }

    /**
     * One Drive API call; short time limits so a visitor never waits long on a bad link.
     *
     * @param  array<string, mixed>  $query
     */
    private function request(array $query): Response
    {
        return Http::connectTimeout(4)->timeout(8)->acceptJson()->get(self::DRIVE_API, $query);
    }

    private function mask(string $value): string
    {
        return strlen($value) <= 8 ? ($value === '' ? '' : '••••') : substr($value, 0, 4).'…'.substr($value, -4);
    }

    /**
     * "santa-merah_2" -> "Santa merah 2"
     */
    private function label(string $name): string
    {
        $name = trim((string) preg_replace('/[\s_\-]+/', ' ', $name));

        return $name === '' ? 'Frame' : mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    private function folderId(): string
    {
        return trim((string) config('services.frames.folder_id', ''));
    }

    private function apiKey(): string
    {
        return trim((string) config('services.frames.api_key', ''));
    }
}
