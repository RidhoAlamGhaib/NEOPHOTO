<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BcaQrisController;
use App\Http\Controllers\BoothController;
use App\Http\Controllers\BoothRemoteController;
use App\Http\Controllers\BoothUsageController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerMembershipController;
use App\Http\Controllers\FrameCatalogController;
use App\Http\Controllers\MachineStatusController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\ProductController;
use App\Http\Middleware\DenyKaryawanAccess;
use App\Http\Middleware\EnsureDashboardAccess;
use App\Http\Middleware\EnsureKaryawanAccess;
use Illuminate\Support\Facades\Route;

// Route::get('/', [Controller::class, 'index']);
Route::get('/store', [ProductController::class, 'view'])->name('store')->middleware(DenyKaryawanAccess::class);
Route::get('/', function () {
    return view('index');
})->name('index');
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
Route::post('/membership/logout', [CustomerMembershipController::class, 'logout'])
    ->middleware('auth:member')
    ->name('membership.logout');
Route::get('/members', [MemberController::class, 'index'])
    ->middleware('auth:member')
    ->name('members.index');
Route::get('/members/profile/edit', [MemberController::class, 'editProfile'])
    ->middleware('auth:member')
    ->name('members.profile.edit');
Route::patch('/members/profile/edit', [MemberController::class, 'updateProfile'])
    ->middleware('auth:member')
    ->name('members.profile.details.update');
Route::post('/members/profile/edit', [MemberController::class, 'updateProfilePicture'])
    ->middleware(['auth:member', 'throttle:6,1'])
    ->name('members.profile.update');
Route::view('/about', 'about')->name('about');
Route::get('/frames', [FrameCatalogController::class, 'index'])->name('frames')->middleware('throttle:60,1,frames');
Route::get('/dashboard/frames-check', [FrameCatalogController::class, 'check'])->name('frames.check')
    ->middleware(['auth', EnsureDashboardAccess::class, 'throttle:20,1,frames-check']);
Route::get('/db', function () {
    return redirect('https://docs.google.com/spreadsheets/d/1q6eQ7FPGr89_bXqp8Kf_ra1E_1omKGfd/edit?gid=512633841#gid=512633841');
})->middleware(DenyKaryawanAccess::class);
Route::get('/appr', [ProductController::class, 'updateappr'])->middleware(DenyKaryawanAccess::class);
Route::get('/run', [ProductController::class, 'runcommand'])->middleware(DenyKaryawanAccess::class);
Route::get('/login', [CustomerController::class, 'index'])->name('login');
Route::get('/logout', [CustomerController::class, 'logout'])->name('customer.logout');
Route::get('/dashboard', [CustomerController::class, 'dashboard'])
    ->middleware(EnsureDashboardAccess::class)
    ->name('dashboard');
Route::get('/checkout/{id}', [ProductController::class, 'index'])->name('checkout')->middleware(DenyKaryawanAccess::class);
Route::get('/test/{id}', [ProductController::class, 'test'])->name('test')->middleware(DenyKaryawanAccess::class);
Route::get('/customer', [CustomerController::class, 'index'])->name('customer');
Route::get('/order/export/{id}', [CustomerController::class, 'exportSingle'])
    ->name('orders.export.single')
    ->middleware(DenyKaryawanAccess::class);
Route::get('/dashboard/export-orders', [CustomerController::class, 'export'])
    ->name('orders.export')
    ->middleware(['auth', EnsureDashboardAccess::class]);
Route::get('/dashboard/machines', [MachineStatusController::class, 'index'])
    ->name('machines')
    ->middleware(DenyKaryawanAccess::class);
Route::get('/dashboard/machines/panel', [MachineStatusController::class, 'panel'])
    ->name('machines.panel')
    ->middleware([DenyKaryawanAccess::class, 'throttle:120,1,machines-panel']);
Route::get('/dashboard/export-code-usage', [BoothUsageController::class, 'export'])
    ->name('booth-usage.export')
    ->middleware(['auth', EnsureDashboardAccess::class]);

Route::get('/booth/bridge', [BoothController::class, 'bridge']);
Route::post('/booth/session', [BoothController::class, 'session'])->middleware('throttle:120,1');
Route::post('/booth/promo', [BoothController::class, 'promo'])->middleware('throttle:60,1');
Route::post('/booth/coupon', [BoothController::class, 'coupon'])->middleware('throttle:60,1');
Route::post('/booth/coupon/use', [BoothController::class, 'couponUse'])->middleware('throttle:60,1');
Route::post('/booth/coupon/done', [BoothController::class, 'couponDone'])->middleware('throttle:60,1,booth-coupon-done');
Route::post('/booth/heartbeat', [BoothController::class, 'heartbeat'])->middleware('throttle:30,1,booth-heartbeat');

$rk = '[A-Za-z0-9_-]{24,64}';
Route::post('/booth/remote/open', [BoothRemoteController::class, 'open'])->middleware('throttle:60,1,rm-open');
Route::post('/booth/remote/sync', [BoothRemoteController::class, 'sync'])->middleware('throttle:900,1,rm-sync');
Route::post('/booth/remote/close', [BoothRemoteController::class, 'close'])->middleware('throttle:60,1,rm-close');
Route::get('/r/{key}', [BoothRemoteController::class, 'page'])->where('key', $rk)
    ->middleware('throttle:120,1,rm-page');
Route::get('/r/{key}/state', [BoothRemoteController::class, 'state'])->where('key', $rk)
    ->middleware('throttle:900,1,rm-state');
Route::post('/r/{key}/cmd', [BoothRemoteController::class, 'cmd'])->where('key', $rk)
    ->middleware('throttle:180,1,rm-cmd');
Route::get('/r/{key}/photo/{n}', [BoothRemoteController::class, 'photo'])->where('key', $rk)
    ->whereNumber('n')->middleware('throttle:900,1,rm-photo');

require __DIR__.'/settings.php';

// BCA SNAP QRIS: BCA asks for a token, then reports each QRIS payment (CSRF skipped in bootstrap/app.php).
Route::post('/openapi/v1.0/access-token/b2b', [BcaQrisController::class, 'token'])
    ->middleware('throttle:60,1,bca-token');
Route::post('/openapi/v1.0/qr/qr-mpm-notify', [BcaQrisController::class, 'notify'])
    ->middleware('throttle:300,1,bca-notify');

// ── Absensi karyawan ───────────────────────────────────────────────────────
// Karyawan login dengan akunnya sendiri; outlet diambil dari akun itu, jadi
// tidak ada pilihan outlet yang bisa salah pilih.
Route::get('/absen', fn () => view('attendance.absen'))
    ->name('absen')
    ->middleware([EnsureKaryawanAccess::class, 'throttle:60,1,absen']);

Route::get('/dashboard/absensi', [AttendanceController::class, 'index'])
    ->name('attendance.dashboard')
    ->middleware(['auth', EnsureDashboardAccess::class]);

Route::get('/dashboard/absensi/export', [AttendanceController::class, 'export'])
    ->name('attendance.export')
    ->middleware(['auth', EnsureDashboardAccess::class, 'throttle:20,1,absen-export']);

// Foto absen tidak disimpan di docroot. Admin boleh melihat semuanya,
// karyawan hanya fotonya sendiri; pengecekannya di controller.
Route::get('/absen/foto/{attendance}/{which}', [AttendanceController::class, 'photo'])
    ->whereIn('which', ['in', 'out'])
    ->name('attendance.photo')
    ->middleware(['auth', 'throttle:120,1,absen-foto']);
