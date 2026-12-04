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

    private const CACHE_KEY = 'frame_catalog_v2';

    public function configured(): bool
    {
        return $this->folderId() !== '' && $this->apiKey() !== '';
    }

    /**
     * Every frame in the folder and its sub-folders, newest first.
     *
     * @return array<int, array{id: string, name: string, image: string, new: bool}>
     */
    public function frames(): array
    {
        if (! $this->configured()) {
            return [];
        }

        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $frames = $this->fetch();
        } catch (Throwable $e) {
            Log::warning('[frames] Drive list failed: '.$e->getMessage());
            Cache::put(self::CACHE_KEY, [], now()->addMinute());

            return [];
        }

        $minutes = max(1, (int) config('services.frames.cache_minutes', 10));
        Cache::put(self::CACHE_KEY, $frames, now()->addMinutes($minutes));

        return $frames;
    }

    /**
     * @return array<int, array{id: string, name: string, image: string, new: bool}>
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
     * @return array<int, array{id: string, name: string, image: string, new: bool, created: string}>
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
                'image' => 'https://drive.google.com/thumbnail?id='.$id.'&sz=w700',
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
