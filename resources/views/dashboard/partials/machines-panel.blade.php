{{-- Machine status cards (POST /booth/heartbeat). Used on /dashboard/machines and in the dashboards. --}}
@php
    $label = ['idle' => 'Siap', 'session' => 'Ada customer', 'admin' => 'Menu admin', 'problem' => 'Perlu dicek', 'off' => 'Mati / offline'];
    $online = collect($machines)->where('online', true)->count();
    $busy = collect($machines)->where('status', 'session')->count();
    $lowPaperCount = collect($machines)->where('online', true)->whereIn('paper_level', ['low', 'empty'])->count();
    $printerBad = collect($machines)->where('online', true)->where('printer_ok', false)->count();
@endphp
<div class="mp">
<style>
.mp{font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:var(--ink)}
.mp{--ink:#2D1B3D;--muted:#7A608C;--line:#F2DCEB;--bg:#FFF6FA;--ok:#1E8E5A;--ok-bg:#E3F7EF;--warn:#B76200;--warn-bg:#FFF1DE;--bad:#B3203F;--bad-bg:#FDE7EC;--busy:#5B3FD1;--busy-bg:#ECE8FF;--off:#8A8496;--off-bg:#F0EEF3}
.mp-sum{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:22px}
.mp-pill{padding:8px 14px;border-radius:12px;background:#fff;border:1px solid var(--line);font-size:14px;font-weight:700}
.mp-pill b{font-size:18px;margin-right:4px}
.mp-h{margin:22px 0 10px;font-size:16px;color:var(--muted);text-transform:uppercase;letter-spacing:.06em}
.mp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px}
.mp-card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px}
.mp-card.mp-off{background:#FBFAFC}
.mp-top{display:flex;align-items:center;justify-content:space-between;gap:8px}
.mp-name{font-size:17px;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.mp-badge{flex:none;padding:4px 10px;border-radius:99px;font-size:12px;font-weight:800}
.mp-b-idle{background:var(--ok-bg);color:var(--ok)}
.mp-b-session{background:var(--busy-bg);color:var(--busy)}
.mp-b-admin{background:var(--warn-bg);color:var(--warn)}
.mp-b-off{background:var(--off-bg);color:var(--off)}
.mp-b-problem{background:var(--bad-bg);color:var(--bad)}
.mp-screen{margin:6px 0 12px;color:var(--muted);font-size:13px;min-height:18px}
.mp-paper{display:flex;justify-content:space-between;align-items:baseline;font-size:13px;color:var(--muted)}
.mp-paper strong{font-size:20px;color:var(--ink)}
.mp-bar{height:8px;margin:6px 0 12px;border-radius:99px;background:#F4EEF3;overflow:hidden}
.mp-bar i{display:block;height:100%;border-radius:99px;background:var(--ok)}
.mp-lv-low .mp-bar i{background:var(--warn)} .mp-lv-low strong{color:var(--warn)}
.mp-lv-empty .mp-bar i{background:var(--bad)} .mp-lv-empty strong{color:var(--bad)}
.mp dl{display:grid;grid-template-columns:auto 1fr;gap:4px 10px;margin:0;padding:0;font-size:13px}
.mp dt{color:var(--muted);font-weight:400;margin:0;padding:0} .mp dd{margin:0;text-align:right;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.mp-bad{color:var(--bad);font-weight:700}
.mp-warn{color:var(--warn);font-weight:700}
.mp-empty{padding:28px;border:1px dashed var(--line);border-radius:16px;background:#fff;color:var(--muted);text-align:center;line-height:1.6}
.mp-foot{margin-top:24px;color:var(--muted);font-size:13px;line-height:1.6}
</style>
  @if ($machines === [])
    <div class="mp-empty">
      Belum ada mesin yang mengirim status.<br>
      Status dikirim oleh aplikasi booth versi 2026.12.3 atau lebih baru, selama mesin menyala dan terhubung internet.
    </div>
  @else
    <div class="mp-sum">
      <span class="mp-pill"><b>{{ $online }}</b>/ {{ count($machines) }} menyala</span>
      <span class="mp-pill"><b>{{ $busy }}</b>ada customer</span>
      <span class="mp-pill" @if ($lowPaperCount) style="color:var(--warn)" @endif><b>{{ $lowPaperCount }}</b>kertas menipis (≤{{ $lowPaper }})</span>
      <span class="mp-pill" @if ($printerBad) style="color:var(--bad)" @endif><b>{{ $printerBad }}</b>printer bermasalah</span>
    </div>

    @foreach (collect($machines)->groupBy('outlet') as $outlet => $list)
      <h3 class="mp-h">{{ $outlet !== '' ? $outlet : 'Tanpa outlet' }}</h3>
      <div class="mp-grid">
        @foreach ($list as $m)
          <div class="mp-card {{ $m['online'] ? '' : 'mp-off' }} mp-lv-{{ $m['paper_level'] }}">
            <div class="mp-top">
              <span class="mp-name" title="{{ $m['machine'] }}">{{ $m['machine'] }}</span>
              <span class="mp-badge mp-b-{{ $m['status'] }}">{{ $label[$m['status']] }}</span>
            </div>
            <p class="mp-screen">{{ $m['online'] ? $m['screen'] : 'Terakhir terlihat '.$m['seen_ago'].' ('.$m['seen_at'].')' }}</p>

            <div class="mp-paper">
              <span>Sisa kertas</span>
              <span>
                @if ($m['paper_left'] === null)
                  <strong>–</strong>
                @else
                  <strong>{{ $m['paper_left'] <= 0 ? 'Habis' : number_format($m['paper_left']) }}</strong>@if ($m['paper_total']) / {{ number_format($m['paper_total']) }}@endif
                @endif
              </span>
            </div>
            <div class="mp-bar"><i style="width: {{ $m['paper_pct'] ?? 0 }}%"></i></div>

            <dl>
              @if ($m['err_count'] > 0)
                <dt>Cetak via cadangan</dt>
                <dd class="mp-warn">{{ number_format($m['err_count']) }} lembar</dd>
                <dt>Kertas di printer</dt>
                <dd>{{ $m['paper_left_printer'] === null ? '–' : number_format($m['paper_left_printer']) }}</dd>
              @endif
              <dt>Printer</dt>
              <dd class="{{ $m['printer_ok'] === false ? 'mp-bad' : '' }}" title="{{ $m['printer'] }}">{{ $m['printer'] !== '' ? $m['printer'] : '–' }}</dd>
              <dt>Sesi terakhir</dt>
              <dd>{{ $m['last_session_min'] === null ? '–' : ($m['last_session_min'] < 60 ? $m['last_session_min'].' menit lalu' : intdiv($m['last_session_min'], 60).' jam lalu') }}</dd>
              <dt>Disk kosong</dt>
              <dd class="{{ $m['disk_free_gb'] !== null && $m['disk_free_gb'] < 10 ? 'mp-bad' : '' }}">{{ $m['disk_free_gb'] === null ? '–' : $m['disk_free_gb'].' GB' }}</dd>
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

  <p class="mp-foot">
    "Mati / offline" = tidak ada kabar lebih dari 3 menit: PC mati, aplikasi tertutup, atau internet putus.
    Sisa kertas = hitungan printer DNP + lembar yang dicetak lewat server cadangan (sesi yang tidak
    tercatat di database pusat), supaya cocok dengan catatan pusat. "–" berarti printer tidak terbaca.
  </p>
</div>
