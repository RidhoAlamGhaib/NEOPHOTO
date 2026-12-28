<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Services\AttendancePhotoStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public function index(): View
    {
        return view('attendance.dashboard');
    }

    /** Papan pantau kehadiran hari ini, dipakai HRD dan admin. */
    public function monitor(): View
    {
        return view('attendance.pantau');
    }

    /**
     * Tampilkan selfie absen. Foto ada di disk privat, jadi aksesnya dicek di
     * sini: admin dan HRD boleh melihat semua, karyawan hanya fotonya sendiri.
     */
    public function photo(
        Request $request,
        Attendance $attendance,
        string $which,
        AttendancePhotoStorage $photos,
    ): Response {
        $user = $request->user();
        abort_unless($user->canManageAbsensi() || $attendance->user_id === $user->id, 403);

        $path = $attendance->photoPath($which);

        abort_if($path === null || ! $photos->exists($path), 404);

        return response((string) $photos->contents($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => 'inline; filename="absen-'.$attendance->id.'-'.$which.'.jpg"',
        ]);
    }

    /**
     * Unduh data absensi sebagai CSV. Satu baris = satu sesi kerja, lengkap
     * dengan koordinat dan link peta untuk mengecek lokasi absen.
     */
    public function export(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'outlet' => ['nullable', 'string', 'max:255'],
        ]);

        $from = isset($validated['from'])
            ? Carbon::parse($validated['from'])->startOfDay()
            : Carbon::now()->startOfMonth();

        $to = isset($validated['to'])
            ? Carbon::parse($validated['to'])->endOfDay()
            : Carbon::now()->endOfDay();

        $query = Attendance::query()
            ->with('user:id,name,outlet', 'shift:id,nama,jam_masuk')
            ->whereBetween('clock_in_at', [$from, $to])
            ->orderBy('clock_in_at');

        // Outlet disimpan di baris absen, bukan diambil dari akun, supaya
        // riwayat tetap benar kalau karyawannya dipindah outlet.
        if (! empty($validated['outlet']) && $validated['outlet'] !== 'all') {
            $query->where('outlet', $validated['outlet']);
        }

        $filename = 'absensi-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');

            // BOM supaya Excel membaca UTF-8 dengan benar.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Tanggal', 'Nama', 'Outlet', 'Shift',
                'Jam Masuk', 'Jam Pulang', 'Lama Kerja (jam)', 'Telat (menit)',
                'Lat Masuk', 'Lng Masuk', 'Akurasi Masuk (m)', 'Peta Masuk', 'Foto Masuk',
                'Jam Break Out', 'Akurasi Break Out (m)', 'Peta Break Out', 'Foto Break Out',
                'Jam Break In', 'Akurasi Break In (m)', 'Peta Break In', 'Foto Break In',
                'Lat Pulang', 'Lng Pulang', 'Akurasi Pulang (m)', 'Peta Pulang', 'Foto Pulang',
                'Catatan Pulang',
            ]);

            $query->chunk(500, function ($rows) use ($handle): void {
                foreach ($rows as $row) {
                    $worked = $row->workedMinutes();

                    fputcsv($handle, [
                        $row->clock_in_at->format('Y-m-d'),
                        $row->user->name ?? '—',
                        $row->outlet ?? '—',
                        $row->shift?->label() ?? '—',
                        $row->clock_in_at->format('H:i:s'),
                        $row->clock_out_at?->format('H:i:s') ?? 'belum absen pulang',
                        $worked === null ? '' : number_format($worked / 60, 2, '.', ''),
                        $row->late_minutes ?? '',
                        $row->clock_in_lat ?? '',
                        $row->clock_in_lng ?? '',
                        $row->clock_in_accuracy ?? '',
                        $row->mapsUrl('in') ?? '',
                        $row->hasPhoto('in') ? route('attendance.photo', [$row, 'in']) : '',
                        $row->break_out_at?->format('H:i:s') ?? '',
                        $row->break_out_accuracy ?? '',
                        $row->mapsUrl('break_out') ?? '',
                        $row->hasPhoto('break_out') ? route('attendance.photo', [$row, 'break_out']) : '',
                        $row->break_in_at?->format('H:i:s') ?? '',
                        $row->break_in_accuracy ?? '',
                        $row->mapsUrl('break_in') ?? '',
                        $row->hasPhoto('break_in') ? route('attendance.photo', [$row, 'break_in']) : '',
                        $row->clock_out_lat ?? '',
                        $row->clock_out_lng ?? '',
                        $row->clock_out_accuracy ?? '',
                        $row->mapsUrl('out') ?? '',
                        $row->hasPhoto('out') ? route('attendance.photo', [$row, 'out']) : '',
                        $row->clock_out_note ?? '',
                    ]);
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
