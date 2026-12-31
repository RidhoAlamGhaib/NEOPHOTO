{{-- Dashboard box "Sisa Kode CGV": codes left per CGV site, coloured by how soon new codes must be sent. --}}
@php
    $stock = app(\App\Services\CgvCodeStock::class);
    $cgvSites = $stock->sites();
    $cgvMessage = $stock->message($cgvSites);
    $cgvLabel = ['empty' => 'Habis', 'urgent' => 'Urgent', 'low' => 'Perlu kirim', 'ok' => 'Aman'];
    $cgvCount = collect($cgvSites)->countBy('level');
@endphp
<div class="row">
    <div class="col-12 grid-margin">
        <div class="card">
            <div class="card-body">
                <h4 class="card-title mb-1">Sisa Kode CGV</h4>
                <p class="text-muted small mb-3">
                    Kode yang belum dipakai per site. Urgent: sisa &le; {{ \App\Services\CgvCodeStock::URGENT_LEFT }}
                    atau habis dalam {{ \App\Services\CgvCodeStock::URGENT_DAYS }} hari; perlu kirim: sisa
                    &le; {{ \App\Services\CgvCodeStock::LOW_LEFT }} atau habis dalam {{ \App\Services\CgvCodeStock::LOW_DAYS }} hari
                    (dari pemakaian 7 hari terakhir).
                </p>
<div class="cg">
<style>
.cg{font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#2D1B3D}
.cg{--line:#F5D0E8;--muted:#9B7FAD;--ok:#1E8E5A;--ok-bg:#E3F7EF;--low:#B76200;--low-bg:#FFF1DE;--bad:#B3203F;--bad-bg:#FDE7EC}
.cg-sum{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:16px}
.cg-pill{padding:8px 14px;border-radius:12px;background:#fff;border:1px solid var(--line);font-size:14px;font-weight:700}
.cg-pill b{font-size:18px;margin-right:4px}
.cg-pill.bad{color:var(--bad);border-color:#F7B9C7}.cg-pill.low{color:var(--low);border-color:#F6D3A6}
.cg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px}
.cg-card{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px 16px}
.cg-card.cg-empty,.cg-card.cg-urgent{border-color:#F3A3B6;background:#FFF7F9}
.cg-card.cg-low{border-color:#F6D3A6;background:#FFFBF4}
.cg-top{display:flex;align-items:flex-start;justify-content:space-between;gap:8px;margin-bottom:8px}
.cg-name{font-size:16px;font-weight:800;line-height:1.25;overflow-wrap:anywhere}
.cg-badge{flex:none;padding:3px 10px;border-radius:99px;font-size:12px;font-weight:800}
.cg-b-empty,.cg-b-urgent{background:var(--bad);color:#fff}
.cg-b-low{background:var(--low-bg);color:var(--low)}
.cg-b-ok{background:var(--ok-bg);color:var(--ok)}
.cg-prod{padding:8px 0;border-top:1px solid #FBE6F2}
.cg-prod:first-of-type{border-top:0}
.cg-row{display:flex;justify-content:space-between;align-items:baseline;font-size:13px;color:var(--muted)}
.cg-row strong{font-size:20px;color:#2D1B3D}
.cg-l-empty strong,.cg-l-urgent strong{color:var(--bad)}.cg-l-low strong{color:var(--low)}
.cg-bar{height:6px;margin:5px 0 4px;border-radius:99px;background:#F4EEF3;overflow:hidden}
.cg-bar i{display:block;height:100%;border-radius:99px;background:var(--ok)}
.cg-l-low .cg-bar i{background:var(--low)}.cg-l-empty .cg-bar i,.cg-l-urgent .cg-bar i{background:var(--bad)}
.cg-meta{font-size:12px;color:var(--muted)}
.cg-msg{margin-top:16px}
.cg-msg textarea{width:100%;min-height:110px;border:1px solid var(--line);border-radius:10px;padding:10px;font-size:13px;color:#2D1B3D;background:#FFF0F7;resize:vertical}
.cg-empty-note{padding:22px;border:1px dashed var(--line);border-radius:14px;background:#fff;color:var(--muted);text-align:center}
</style>
  @if ($cgvSites === [])
    <div class="cg-empty-note">Belum ada kode CGV (pesanan dengan nomor <code>site-…</code>).</div>
  @else
    <div class="cg-sum">
      @if (($cgvCount['empty'] ?? 0) + ($cgvCount['urgent'] ?? 0) > 0)
        <span class="cg-pill bad"><b>{{ ($cgvCount['empty'] ?? 0) + ($cgvCount['urgent'] ?? 0) }}</b>site urgent / habis</span>
      @endif
      @if (($cgvCount['low'] ?? 0) > 0)
        <span class="cg-pill low"><b>{{ $cgvCount['low'] }}</b>site perlu kirim</span>
      @endif
      <span class="cg-pill"><b>{{ $cgvCount['ok'] ?? 0 }}</b>site aman</span>
      <span class="cg-pill"><b>{{ number_format(array_sum(array_column($cgvSites, 'left'))) }}</b>kode tersisa</span>
    </div>
    <div class="cg-grid">
      @foreach ($cgvSites as $s)
        <div class="cg-card cg-{{ $s['level'] }}">
          <div class="cg-top">
            <span class="cg-name" title="{{ $s['site'] }}">{{ $s['site'] }}</span>
            <span class="cg-badge cg-b-{{ $s['level'] }}">{{ $cgvLabel[$s['level']] }}</span>
          </div>
          @foreach ($s['products'] as $p)
            <div class="cg-prod cg-l-{{ $p['level'] }}">
              <div class="cg-row">
                <span>{{ $p['product'] }}</span>
                <span><strong>{{ number_format($p['left']) }}</strong> / {{ number_format($p['total']) }}</span>
              </div>
              <div class="cg-bar"><i style="width: {{ $p['total'] ? (int) round($p['left'] * 100 / $p['total']) : 0 }}%"></i></div>
              <div class="cg-meta">
                7 hari: {{ $p['used_7d'] }} dipakai
                @if ($p['days_left'] === 0) · habis hari ini
                @elseif ($p['days_left'] !== null) · habis ±{{ $p['days_left'] }} hari lagi @endif
                · terakhir {{ $p['last_used'] ?? '–' }}
              </div>
            </div>
          @endforeach
        </div>
      @endforeach
    </div>
    @if ($cgvMessage !== '')
      <div class="cg-msg" wire:ignore>
        <div class="d-flex align-items-center gap-2 mb-2">
          <strong class="small">Teks untuk dikirim</strong>
          <button type="button" class="btn btn-sm btn-primary"
                  onclick="(function (b) {
                      var t = document.getElementById('cgv-message');
                      t.select();
                      (navigator.clipboard ? navigator.clipboard.writeText(t.value) : Promise.reject())
                          .catch(function () { document.execCommand('copy'); })
                          .then(function () { b.textContent = 'Tersalin'; setTimeout(function () { b.textContent = 'Salin'; }, 1500); });
                  })(this)">Salin</button>
        </div>
        <textarea id="cgv-message" readonly>{{ $cgvMessage }}</textarea>
      </div>
    @endif
  @endif
</div>
            </div>
        </div>
    </div>
</div>
