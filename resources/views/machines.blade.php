<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <meta name="robots" content="noindex"/>
  <meta http-equiv="refresh" content="30"/>
  <title>Kondisi Mesin – Neo Photo</title>
  <style>
    :root{--ink:#2D1B3D;--muted:#7A608C;--line:#F2DCEB;--bg:#FFF6FA;--ok:#1E8E5A;--ok-bg:#E3F7EF;--warn:#B76200;--warn-bg:#FFF1DE;--bad:#B3203F;--bad-bg:#FDE7EC;--busy:#5B3FD1;--busy-bg:#ECE8FF;--off:#8A8496;--off-bg:#F0EEF3}
    *{box-sizing:border-box}
    body{margin:0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:var(--ink);background:var(--bg)}
    .wrap{max-width:1180px;margin:0 auto;padding:24px 16px 40px}
    header{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:18px}
    h1{margin:0;font-size:26px}
    .sub{margin:4px 0 0;color:var(--muted);font-size:14px}
    .back{color:var(--ink);font-weight:700;font-size:14px;text-decoration:none;border:1px solid var(--line);background:#fff;padding:8px 14px;border-radius:99px}
    .sum{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:22px}
    .pill{padding:8px 14px;border-radius:12px;background:#fff;border:1px solid var(--line);font-size:14px;font-weight:700}
    .pill b{font-size:18px;margin-right:4px}
    h2{margin:22px 0 10px;font-size:16px;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
    .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px}
    .card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px}
    .card.off{background:#FBFAFC}
    .top{display:flex;align-items:center;justify-content:space-between;gap:8px}
    .name{font-size:17px;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .badge{flex:none;padding:4px 10px;border-radius:99px;font-size:12px;font-weight:800}
    .b-idle{background:var(--ok-bg);color:var(--ok)}
    .b-session{background:var(--busy-bg);color:var(--busy)}
    .b-admin{background:var(--warn-bg);color:var(--warn)}
    .b-off{background:var(--off-bg);color:var(--off)}
    .b-problem{background:var(--bad-bg);color:var(--bad)}
    .screen{margin:6px 0 12px;color:var(--muted);font-size:13px;min-height:18px}
    .paper{display:flex;justify-content:space-between;align-items:baseline;font-size:13px;color:var(--muted)}
    .paper strong{font-size:20px;color:var(--ink)}
    .bar{height:8px;margin:6px 0 12px;border-radius:99px;background:#F4EEF3;overflow:hidden}
    .bar i{display:block;height:100%;border-radius:99px;background:var(--ok)}
    .lv-low .bar i{background:var(--warn)} .lv-low strong{color:var(--warn)}
    .lv-empty .bar i{background:var(--bad)} .lv-empty strong{color:var(--bad)}
    dl{display:grid;grid-template-columns:auto 1fr;gap:4px 10px;margin:0;font-size:13px}
    dt{color:var(--muted)} dd{margin:0;text-align:right;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .bad{color:var(--bad);font-weight:700}
    .empty{padding:28px;border:1px dashed var(--line);border-radius:16px;background:#fff;color:var(--muted);text-align:center;line-height:1.6}
    .foot{margin-top:24px;color:var(--muted);font-size:13px;line-height:1.6}
  </style>
</head>
<body>
@php
    $label = ['idle' => 'Siap', 'session' => 'Ada customer', 'admin' => 'Menu admin', 'problem' => 'Perlu dicek', 'off' => 'Mati / offline'];
    $online = collect($machines)->where('online', true)->count();
    $busy = collect($machines)->where('status', 'session')->count();
    $lowPaperCount = collect($machines)->where('online', true)->whereIn('paper_level', ['low', 'empty'])->count();
    $printerBad = collect($machines)->where('online', true)->where('printer_ok', false)->count();
@endphp
<div class="wrap">
  <header>
    <div>
      <h1>Kondisi Mesin</h1>
      <p class="sub">Status terakhir tiap booth (dikirim tiap 1 menit). Halaman ini refresh sendiri tiap 30 detik.</p>
    </div>
    <a class="back" href="{{ route('dashboard') }}">← Dashboard</a>
  </header>

  @if ($machines === [])
    <div class="empty">
      Belum ada mesin yang mengirim status.<br>
      Status dikirim oleh aplikasi booth versi 2026.12.3 atau lebih baru, selama mesin menyala dan terhubung internet.
    </div>
  @else
    <div class="sum">
      <span class="pill"><b>{{ $online }}</b>/ {{ count($machines) }} menyala</span>
      <span class="pill"><b>{{ $busy }}</b>ada customer</span>
      <span class="pill" @if ($lowPaperCount) style="color:var(--warn)" @endif><b>{{ $lowPaperCount }}</b>kertas menipis (≤{{ $lowPaper }})</span>
      <span class="pill" @if ($printerBad) style="color:var(--bad)" @endif><b>{{ $printerBad }}</b>printer bermasalah</span>
    </div>

    @foreach (collect($machines)->groupBy('outlet') as $outlet => $list)
      <h2>{{ $outlet !== '' ? $outlet : 'Tanpa outlet' }}</h2>
      <div class="grid">
        @foreach ($list as $m)
          <div class="card {{ $m['online'] ? '' : 'off' }} lv-{{ $m['paper_level'] }}">
            <div class="top">
              <span class="name" title="{{ $m['machine'] }}">{{ $m['machine'] }}</span>
              <span class="badge b-{{ $m['status'] }}">{{ $label[$m['status']] }}</span>
            </div>
            <p class="screen">{{ $m['online'] ? $m['screen'] : 'Terakhir terlihat '.$m['seen_ago'].' ('.$m['seen_at'].')' }}</p>

            <div class="paper">
              <span>Sisa kertas</span>
              <span>
                @if ($m['paper_left'] === null)
                  <strong>–</strong>
                @else
                  <strong>{{ $m['paper_left'] <= 0 ? 'Habis' : number_format($m['paper_left']) }}</strong>@if ($m['paper_total']) / {{ number_format($m['paper_total']) }}@endif
                @endif
              </span>
            </div>
            <div class="bar"><i style="width: {{ $m['paper_pct'] ?? 0 }}%"></i></div>

            <dl>
              <dt>Printer</dt>
              <dd class="{{ $m['printer_ok'] === false ? 'bad' : '' }}" title="{{ $m['printer'] }}">{{ $m['printer'] !== '' ? $m['printer'] : '–' }}</dd>
              <dt>Sesi terakhir</dt>
              <dd>{{ $m['last_session_min'] === null ? '–' : ($m['last_session_min'] < 60 ? $m['last_session_min'].' menit lalu' : intdiv($m['last_session_min'], 60).' jam lalu') }}</dd>
              <dt>Disk kosong</dt>
              <dd class="{{ $m['disk_free_gb'] !== null && $m['disk_free_gb'] < 10 ? 'bad' : '' }}">{{ $m['disk_free_gb'] === null ? '–' : $m['disk_free_gb'].' GB' }}</dd>
              <dt>Versi app</dt>
              <dd>{{ $m['version'] !== '' ? $m['version'] : '–' }}</dd>
              <dt>Update terakhir</dt>
              <dd>{{ $m['seen_ago'] }}</dd>
            </dl>
          </div>
        @endforeach
      </div>
    @endforeach
  @endif

  <p class="foot">
    "Mati / offline" = tidak ada kabar lebih dari 3 menit: PC mati, aplikasi tertutup, atau internet putus.
    Sisa kertas dibaca langsung dari printer DNP; "–" berarti printer tidak terbaca.
  </p>
</div>
</body>
</html>
