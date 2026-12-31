<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <meta name="robots" content="noindex"/>
  <title>Absensi Karyawan – Neo Photo</title>
  <style>
    body{margin:0;background:#FFF6FA}
    .wrap{max-width:1180px;margin:0 auto;padding:24px 16px 40px;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#2D1B3D}
    header{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:18px}
    h1{margin:0;font-size:26px}
    .sub{margin:4px 0 0;color:#7A608C;font-size:14px}
    .acts{display:flex;gap:8px}
    .back{display:inline-flex;align-items:center;gap:6px;color:#2D1B3D;font-weight:700;font-size:14px;
      text-decoration:none;border:1px solid #F2DCEB;background:#fff;padding:8px 14px;border-radius:99px}
    .back:hover{border-color:#E8458A;color:#E8458A}
  </style>
  @livewireStyles
</head>
<body>
<div class="wrap">
  <header>
    <div>
      <h1>Absensi Karyawan</h1>
      <p class="sub">Jam masuk, lokasi, dan foto tiap sesi kerja. Karyawan absen sendiri dari HP di halaman /absen.</p>
    </div>
    <div class="acts">
      <a class="back" href="{{ route('attendance.monitor') }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="12" cy="12" r="3"/>
          <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
        </svg>
        Pantau hari ini
      </a>
      @if (auth()->user() && app(\App\Services\DashboardAccess::class)->seesDashboard(auth()->user()))
      <a class="back" href="{{ route('dashboard') }}">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>
        </svg>
        Dashboard
      </a>
      @endif
    </div>
  </header>

  @livewire('attendance.⚡dashboard')
</div>
@livewireScripts
</body>
</html>
