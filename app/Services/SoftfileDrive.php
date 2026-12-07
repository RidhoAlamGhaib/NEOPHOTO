<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The files in one session's public Google Drive folder (and its "foto-individu"
 * sub-folder), for the soft file page. Read with the Drive API key; the pictures are
 * shown and downloaded from Google, nothing is stored on the website.
 */
class SoftfileDrive
{
    private const DRIVE_API = 'https://www.googleapis.com/drive/v3/files';

    private const FOLDER_MIME = 'application/vnd.google-apps.folder';

    private const LABELS = [
        'foto' => 'Foto cetak',
        'behind-the-scene' => 'Behind the scene',
        'moving-picture' => 'Live photo',
    ];

    public function configured(): bool
    {
        return $this->apiKey() !== '';
    }

    /**
     * @return array{ok: bool, main: array<int, array<string, mixed>>, videos: array<int, array<string, mixed>>, individual: array<int, array<string, mixed>>}
     */
    public function files(string $folderId): array
    {
        $empty = ['ok' => false, 'main' => [], 'videos' => [], 'individual' => []];
        if (! $this->configured() || ! preg_match('/^[A-Za-z0-9_-]{10,80}$/', $folderId)) {
            return $empty;
        }
        $seconds = max(10, (int) config('services.softfile.cache_seconds', 60));

        try {
            return Cache::remember('softfile_files:'.$folderId, $seconds, fn (): array => $this->fetch($folderId));
        } catch (Throwable $e) {
            Log::warning('[softfile] Drive list failed for '.$folderId.': '.$e->getMessage());

            return $empty;                       // not cached: the next visit tries again
        }
    }

    /**
     * @return array{ok: bool, main: array<int, array<string, mixed>>, videos: array<int, array<string, mixed>>, individual: array<int, array<string, mixed>>}
     */
    private function fetch(string $folderId): array
    {
        $out = ['ok' => true, 'main' => [], 'videos' => [], 'individual' => []];
        foreach ($this->children($folderId) as $item) {
            if (($item['mimeType'] ?? '') === self::FOLDER_MIME) {
                foreach ($this->children((string) $item['id']) as $child) {
                    if ($file = $this->toFile($child)) {
                        $out[$file['kind'] === 'video' ? 'videos' : 'individual'][] = $file;
                    }
                }

                continue;
            }
            if ($file = $this->toFile($item)) {
                $out[$file['kind'] === 'video' ? 'videos' : 'main'][] = $file;
            }
        }
        $byName = fn (array $a, array $b): int => strnatcasecmp($a['file'], $b['file']);
        usort($out['main'], $byName);
        usort($out['videos'], $byName);
        usort($out['individual'], $byName);
        foreach ($out['individual'] as $i => $file) {
            $out['individual'][$i]['label'] = 'Foto '.($i + 1);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{id: string, file: string, label: string, kind: string, picked: bool, thumb: string, large: string, preview: string, download: string}|null
     */
    private function toFile(array $item): ?array
    {
        $name = (string) ($item['name'] ?? '');
        $id = (string) ($item['id'] ?? '');
        if (! preg_match('/^[A-Za-z0-9_-]{10,}$/', $id) || str_starts_with($name, '_')
            || preg_match('/^thank[_-]?you/i', $name)) {
            return null;
        }
        $mime = (string) ($item['mimeType'] ?? '');
        $video = str_starts_with($mime, 'video/') || preg_match('/\.(mp4|mov|webm)$/i', $name);
        $image = str_starts_with($mime, 'image/') || preg_match('/\.(png|jpe?g|webp|gif)$/i', $name);
        if (! $video && ! $image) {
            return null;
        }
        $stem = strtolower((string) preg_replace('/\.[^.]+$/', '', $name));

        return [
            'id' => $id,
            'file' => $name,
            'label' => self::LABELS[$stem] ?? ucfirst(trim((string) preg_replace('/[\s_\-]+/', ' ', $stem))),
            'kind' => $video ? 'video' : 'image',
            'picked' => (bool) preg_match('/_(dipilih|favorit)/', $stem),
            'thumb' => $video
                ? 'https://drive.google.com/thumbnail?id='.$id.'&sz=w640'
                : 'https://lh3.googleusercontent.com/d/'.$id.'=w640',
            'large' => 'https://lh3.googleusercontent.com/d/'.$id.'=w1600',
            'preview' => 'https://drive.google.com/file/d/'.$id.'/preview',
            'download' => 'https://drive.usercontent.google.com/download?id='.$id.'&export=download',
        ];
    }

    /**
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
                'fields' => 'nextPageToken, files(id, name, mimeType)',
                'pageSize' => 200,
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
            ];
            if ($token) {
                $query['pageToken'] = $token;
            }
            $response = Http::connectTimeout(4)->timeout(8)->acceptJson()->get(self::DRIVE_API, $query)->throw();
            $out = array_merge($out, $response->json('files', []));
            $token = $response->json('nextPageToken');
        } while ($token);

        return $out;
    }

    private function apiKey(): string
    {
        return trim((string) config('services.softfile.api_key', ''));
    }
}
