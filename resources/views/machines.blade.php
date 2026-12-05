<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <meta name="robots" content="noindex"/>
  <title>Kondisi Mesin – Neo Photo</title>
  <style>
    body{margin:0;background:#FFF6FA}
    .wrap{max-width:1180px;margin:0 auto;padding:24px 16px 40px;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#2D1B3D}
    header{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:18px}
    h1{margin:0;font-size:26px}
    .sub{margin:4px 0 0;color:#7A608C;font-size:14px}
    .acts{display:flex;gap:8px}
    .back.upd{background:#E8458A;border-color:#E8458A;color:#fff}
    .back{color:#2D1B3D;font-weight:700;font-size:14px;text-decoration:none;border:1px solid #F2DCEB;background:#fff;padding:8px 14px;border-radius:99px}
  </style>
</head>
<body>
<div class="wrap">
  <header>
    <div>
      <h1>Kondisi Mesin</h1>
      <p class="sub">Status terakhir tiap booth (dikirim tiap 1 menit). Tekan Update untuk data terbaru.</p>
    </div>
    <div class="acts">
      <a class="back upd" href="{{ route('machines') }}"
         onclick="this.href += '?outlet=' + encodeURIComponent(window.__mpOutlet !== undefined ? window.__mpOutlet : ((document.querySelector('.mp') || {dataset: {}}).dataset.selected || ''))">Update</a>
      <a class="back" href="{{ route('dashboard') }}">← Dashboard</a>
    </div>
  </header>
  @include('dashboard.partials.machines-panel', ['selected' => $selected ?? ''])
</div>
</body>
</html>
