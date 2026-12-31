<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BcaQrisController;
use App\Http\Controllers\BoothController;
use App\Http\Controllers\BoothRemoteController;
use App\Http\Controllers\BoothUsageController;
use App\Http\Controllers\CodeBatchController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerMembershipController;
use App\Http\Controllers\DashboardAccessController;
use App\Http\Controllers\FrameCatalogController;
use App\Http\Controllers\KeyGeneratorController;
use App\Http\Controllers\MachineStatusController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\OfficeUserController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SoftfileController;
use App\Http\Middleware\DenyKaryawanAccess;
use App\Http\Middleware\EnsureDashboardAccess;
use App\Http\Middleware\EnsureDashboardSection;
use App\Http\Middleware\EnsureKaryawanAccess;
use Illuminate\Support\Facades\Route;

/*
|------------------------------------------------------------------------------
| Daftar isi
|------------------------------------------------------------------------------
| 1. Halaman publik        tanpa login
| 2. Member                guard 'member', buat pelanggan
| 3. Login kasir dan admin guard 'web'
| 4. Halaman kasir         butuh login, akun karyawan ditolak
| 5. Dashboard kantor      tiap bagian diatur di "Hak Akses Dashboard"
| 6. Absensi karyawan      halaman absen dan laporannya
| 7. Booth                 dipanggil aplikasi booth, bukan browser
| 8. Remote HP             pelanggan mengendalikan booth dari HP
| 9. Integrasi BCA         webhook SNAP QRIS
|
| Siapa boleh masuk mana diatur middleware ini:
|   EnsureDashboardAccess  /dashboard: semua akun kantor (isinya per bagian)
|   EnsureDashboardSection satu bagian dashboard, diatur di /dashboard/hak-akses
|   DenyKaryawanAccess     wajib login, karyawan ke /absen, hrd ke absensi
|   EnsureKaryawanAccess   hanya akun karyawan yang masih aktif
*/

// ── 1. Halaman publik ───────────────────────────────────────────────────────

Route::get('/', fn () => view('index'))->name('index');
Route::view('/about', 'about')->name('about');

Route::get('/frames', [FrameCatalogController::class, 'index'])
    ->middleware('throttle:60,1,frames')
    ->name('frames');

// Soft file sesi booth: QR di hasil cetak membuka halaman ini. Disimpan beberapa
// hari, member bisa menyimpannya beberapa bulan.
Route::get('/s/{code}', [SoftfileController::class, 'show'])
    ->where('code', SoftfileController::CODE_PATTERN)
    ->middleware('throttle:120,1,softfile')
    ->name('softfile.show');
Route::post('/s/{code}/simpan', [SoftfileController::class, 'keep'])
    ->where('code', SoftfileController::CODE_PATTERN)
    ->middleware(['auth:member', 'throttle:20,1,softfile-keep'])
    ->name('softfile.keep');

// ── 2. Member ───────────────────────────────────────────────────────────────

// Throttle-nya beda-beda: yang mengirim email lebih mahal daripada yang hanya
// memeriksa kode.
Route::post('/membership/register', [CustomerMembershipController::class, 'register'])
    ->middleware('throttle:6,1')
    ->name('membership.register');
Route::post('/membership/verify-email', [CustomerMembershipController::class, 'verifyEmail'])
    ->middleware('throttle:10,1')
    ->name('membership.verify-email');
Route::post('/membership/resend-verification', [CustomerMembershipController::class, 'resendVerification'])
    ->middleware('throttle:3,1')
    ->name('membership.resend-verification');
Route::post('/membership/login', [CustomerMembershipController::class, 'login'])
    ->middleware('throttle:6,1')
    ->name('membership.login');

Route::middleware('auth:member')->group(function (): void {
    Route::post('/membership/logout', [CustomerMembershipController::class, 'logout'])
        ->name('membership.logout');

    Route::get('/members', [MemberController::class, 'index'])->name('members.index');
    Route::get('/members/profile/edit', [MemberController::class, 'editProfile'])
        ->name('members.profile.edit');
    Route::patch('/members/profile/edit', [MemberController::class, 'updateProfile'])
        ->name('members.profile.details.update');
    Route::post('/members/profile/edit', [MemberController::class, 'updateProfilePicture'])
        ->middleware('throttle:6,1')
        ->name('members.profile.update');
});

// ── 3. Login kasir dan admin ────────────────────────────────────────────────

Route::get('/login', [CustomerController::class, 'index'])->name('login');
Route::get('/customer', [CustomerController::class, 'index'])->name('customer');
Route::get('/logout', [CustomerController::class, 'logout'])->name('customer.logout');

// ── 4. Halaman kasir ────────────────────────────────────────────────────────

// Wajib login, dan akun karyawan ditolak: mereka hanya boleh membuka /absen.
Route::middleware(DenyKaryawanAccess::class)->group(function (): void {
    Route::get('/store', [ProductController::class, 'view'])->name('store');
    Route::get('/checkout/{id}', [ProductController::class, 'index'])->name('checkout');
    Route::get('/test/{id}', [ProductController::class, 'test'])->name('test');

    Route::get('/order/export/{id}', [CustomerController::class, 'exportSingle'])
        ->name('orders.export.single');

    Route::get('/dashboard/machines', [MachineStatusController::class, 'index'])
        ->name('machines');
    Route::get('/dashboard/machines/panel', [MachineStatusController::class, 'panel'])
        ->middleware('throttle:120,1,machines-panel')
        ->name('machines.panel');

    // Jalan pintas operasional yang sudah dipakai sejak lama.
    Route::get('/db', fn () => redirect('https://docs.google.com/spreadsheets/d/1q6eQ7FPGr89_bXqp8Kf_ra1E_1omKGfd/edit?gid=512633841#gid=512633841'));
    Route::get('/appr', [ProductController::class, 'updateappr']);
    Route::get('/run', [ProductController::class, 'runcommand']);
});

// ── 5. Dashboard kantor ─────────────────────────────────────────────────────

// Semua akun kantor masuk ke sini; bagian mana yang tampil diatur per peran dan per
// orang di "Hak Akses Dashboard" (App\Services\DashboardAccess). Superadmin lihat semua.
Route::get('/dashboard', [CustomerController::class, 'dashboard'])
    ->middleware(EnsureDashboardAccess::class)
    ->name('dashboard');

Route::post('/dashboard/key-generator', [KeyGeneratorController::class, 'store'])
    ->middleware(['auth', EnsureDashboardSection::class.':key_generator'])
    ->name('dashboard.key-generator.store');

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard/export-orders', [CustomerController::class, 'export'])
        ->middleware(EnsureDashboardSection::class.':export_orders')
        ->name('orders.export');
    Route::get('/dashboard/export-code-usage', [BoothUsageController::class, 'export'])
        ->middleware(EnsureDashboardSection::class.':export_code_usage')
        ->name('booth-usage.export');
    Route::get('/dashboard/frames-check', [FrameCatalogController::class, 'check'])
        ->middleware([EnsureDashboardSection::class.':frames_check', 'throttle:20,1,frames-check'])
        ->name('frames.check');

    // Absensi dipegang admin dan HRD (awalnya juga marketing).
    Route::get('/dashboard/absensi', [AttendanceController::class, 'index'])
        ->middleware(EnsureDashboardSection::class.':absensi')
        ->name('attendance.dashboard');
    Route::get('/dashboard/absensi/pantau', [AttendanceController::class, 'monitor'])
        ->middleware(EnsureDashboardSection::class.':absensi_monitor')
        ->name('attendance.monitor');
    Route::get('/dashboard/absensi/export', [AttendanceController::class, 'export'])
        ->middleware([EnsureDashboardSection::class.':absensi_export', 'throttle:20,1,absen-export'])
        ->name('attendance.export');

    // Khusus superadmin: akun orang kantor, bulk kode, dan siapa lihat apa.
    Route::middleware(EnsureDashboardSection::class.':users')->group(function (): void {
        Route::get('/dashboard/pengguna', [OfficeUserController::class, 'index'])->name('office-users.index');
        Route::post('/dashboard/pengguna', [OfficeUserController::class, 'store'])->name('office-users.store');
        Route::put('/dashboard/pengguna/{user}', [OfficeUserController::class, 'update'])->name('office-users.update');
        Route::patch('/dashboard/pengguna/{user}/aktif', [OfficeUserController::class, 'toggle'])->name('office-users.toggle');
    });
    Route::middleware(EnsureDashboardSection::class.':code_batches')->group(function (): void {
        Route::get('/dashboard/bulk-kode', [CodeBatchController::class, 'index'])->name('code-batches.index');
        Route::post('/dashboard/bulk-kode', [CodeBatchController::class, 'store'])
            ->middleware('throttle:10,1,bulk-kode')
            ->name('code-batches.store');
        Route::get('/dashboard/bulk-kode/{batch}/export', [CodeBatchController::class, 'export'])->name('code-batches.export');
        Route::delete('/dashboard/bulk-kode/{batch}', [CodeBatchController::class, 'destroy'])->name('code-batches.destroy');
    });
    Route::middleware(EnsureDashboardSection::class.':access')->group(function (): void {
        Route::get('/dashboard/hak-akses', [DashboardAccessController::class, 'index'])->name('dashboard-access.index');
        Route::put('/dashboard/hak-akses', [DashboardAccessController::class, 'update'])->name('dashboard-access.update');
        Route::post('/dashboard/hak-akses/orang', [DashboardAccessController::class, 'storeException'])->name('dashboard-access.exceptions.store');
        Route::delete('/dashboard/hak-akses/orang/{exception}', [DashboardAccessController::class, 'destroyException'])
            ->whereNumber('exception')
            ->name('dashboard-access.exceptions.destroy');
    });
});

// ── 6. Absensi karyawan ─────────────────────────────────────────────────────

// Karyawan login dengan akunnya sendiri; outlet dan shift diambil dari akun
// itu, jadi tidak ada pilihan yang bisa salah pilih.
Route::get('/absen', fn () => view('attendance.absen'))
    ->middleware([EnsureKaryawanAccess::class, 'throttle:60,1,absen'])
    ->name('absen');

// Foto absen tidak disimpan di docroot. Admin boleh melihat semuanya, karyawan
// hanya fotonya sendiri; pengecekannya di controller.
Route::get('/absen/foto/{attendance}/{which}', [AttendanceController::class, 'photo'])
    ->whereIn('which', ['in', 'break_out', 'break_in', 'out'])
    ->middleware(['auth', 'throttle:120,1,absen-foto'])
    ->name('attendance.photo');

// ── 7. Booth ────────────────────────────────────────────────────────────────

// Dipanggil aplikasi booth, bukan browser. Jangan ubah path-nya: mesin di
// outlet memanggil alamat ini apa adanya.
Route::get('/booth/bridge', [BoothController::class, 'bridge']);
Route::post('/booth/session', [BoothController::class, 'session'])
    ->middleware('throttle:120,1');
Route::post('/booth/promo', [BoothController::class, 'promo'])
    ->middleware('throttle:60,1');
Route::post('/booth/coupon', [BoothController::class, 'coupon'])
    ->middleware('throttle:60,1');
Route::post('/booth/coupon/use', [BoothController::class, 'couponUse'])
    ->middleware('throttle:60,1');
Route::post('/booth/coupon/done', [BoothController::class, 'couponDone'])
    ->middleware('throttle:60,1,booth-coupon-done');
Route::post('/booth/heartbeat', [BoothController::class, 'heartbeat'])
    ->middleware('throttle:30,1,booth-heartbeat');
Route::post('/booth/softfile', [SoftfileController::class, 'register'])
    ->middleware('throttle:120,1,booth-softfile');
Route::post('/booth/softfile/due', [SoftfileController::class, 'due'])
    ->middleware('throttle:30,1,booth-softfile-due');

// ── 8. Remote HP ────────────────────────────────────────────────────────────

Route::post('/booth/remote/open', [BoothRemoteController::class, 'open'])
    ->middleware('throttle:60,1,rm-open');
Route::post('/booth/remote/sync', [BoothRemoteController::class, 'sync'])
    ->middleware('throttle:900,1,rm-sync');
Route::post('/booth/remote/close', [BoothRemoteController::class, 'close'])
    ->middleware('throttle:60,1,rm-close');

// Halaman yang dibuka pelanggan di HP-nya. Kuncinya dibuat server saat sesi
// dibuka: 24-64 karakter aman-URL. state dan photo di-poll terus selama sesi
// foto, jadi throttle-nya longgar.
Route::prefix('r/{key}')->where(['key' => '[A-Za-z0-9_-]{24,64}'])->group(function (): void {
    Route::get('/', [BoothRemoteController::class, 'page'])
        ->middleware('throttle:120,1,rm-page');
    Route::get('/state', [BoothRemoteController::class, 'state'])
        ->middleware('throttle:900,1,rm-state');
    Route::post('/cmd', [BoothRemoteController::class, 'cmd'])
        ->middleware('throttle:180,1,rm-cmd');
    Route::get('/photo/{n}', [BoothRemoteController::class, 'photo'])
        ->whereNumber('n')
        ->middleware('throttle:900,1,rm-photo');
});

// ── 9. Integrasi BCA ────────────────────────────────────────────────────────

// BCA minta token dulu, lalu melaporkan tiap pembayaran QRIS.
// CSRF-nya dilewati di bootstrap/app.php.
Route::post('/openapi/v1.0/access-token/b2b', [BcaQrisController::class, 'token'])
    ->middleware('throttle:60,1,bca-token');
Route::post('/openapi/v1.0/qr/qr-mpm-notify', [BcaQrisController::class, 'notify'])
    ->middleware('throttle:300,1,bca-notify');

// ── Pengaturan akun: profil, password, 2FA ──────────────────────────────────

require __DIR__.'/settings.php';
