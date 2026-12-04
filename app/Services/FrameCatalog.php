<?php

namespace App\Services;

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

    private const CACHE_KEY = 'frame_catalog_v3';

    private const LAST_GOOD_KEY = 'frame_catalog_last_good';

    public function configured(): bool
    {
        return $this->folderId() !== '' && $this->apiKey() !== '';
    }

    /**
     * Every frame in the folder and its sub-folders, newest first.
     *
     * @return array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool}>
     */
    public function frames(): array
    {
        if (! $this->configured()) {
            return [];
        }

        // One list for every visitor. Older than cache_minutes: still shown right away, and
        // refreshed from Drive after the page has been sent, so nobody waits for Drive.
        $fresh = max(1, (int) config('services.frames.cache_minutes', 10)) * 60;

        return Cache::flexible(self::CACHE_KEY, [$fresh, 7 * 24 * 3600], fn (): array => $this->fetchOrLastGood());
    }

    /**
     * The list from Drive; when Drive fails, the last list that worked.
     *
     * @return array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool}>
     */
    private function fetchOrLastGood(): array
    {
        try {
            $frames = $this->fetch();
        } catch (Throwable $e) {
            Log::warning('[frames] Drive list failed: '.$e->getMessage());
            $last = Cache::get(self::LAST_GOOD_KEY);

            return is_array($last) ? $last : [];
        }
        Cache::forever(self::LAST_GOOD_KEY, $frames);

        return $frames;
    }

    /**
     * @return array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool}>
     */
    private function fetch(): array
    {
        $newSince = Carbon::now()->subDays(max(0, (int) config('services.frames.new_days', 14)));
        $items = [];

        foreach ($this->children($this->folderId()) as $item) {
            $name = (string) ($item['name'] ?? '');
            if ($name === '' || str_starts_with($name, '_')) {
                continue;                              // "_arsip" and the like stay off the page
            }
            if (($item['mimeType'] ?? '') === self::FOLDER_MIME) {
                array_push($items, ...$this->children((string) $item['id']));
            } else {
                $items[] = $item;
            }
        }

        return array_map(function (array $frame): array {
            unset($frame['created']);

            return $frame;
        }, $this->toFrames($items, $newSince));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array{id: string, name: string, image: string, srcset: string, fallback: string, new: bool, created: string}>
     */
    private function toFrames(array $items, Carbon $newSince): array
    {
        $frames = [];
        foreach ($items as $item) {
            $name = (string) ($item['name'] ?? '');
            if (! preg_match('/\.(png|jpe?g|webp)$/i', $name) || str_starts_with($name, '_')) {
                continue;
            }
            $id = (string) ($item['id'] ?? '');
            if (! preg_match('/^[A-Za-z0-9_-]{10,}$/', $id)) {
                continue;
            }
            $created = (string) ($item['createdTime'] ?? '');
            $frames[] = [
                'id' => $id,
                'name' => $this->label((string) preg_replace('/\.[^.]+$/', '', $name)),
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
            $response = Http::timeout(15)->acceptJson()->get(self::DRIVE_API, $query)->throw();
            $out = array_merge($out, $response->json('files', []));
            $token = $response->json('nextPageToken');
        } while ($token);

        return $out;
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
