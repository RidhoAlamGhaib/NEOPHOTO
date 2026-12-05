{{-- Dashboard box "Kondisi Mesin": the machine cards, reloaded every 30 seconds. --}}
<div class="row">
    <div class="col-12 grid-margin">
        <div class="card">
            <div class="card-body">
                <h4 class="card-title d-flex flex-wrap align-items-center gap-2">
                    Kondisi Mesin
                    <a href="{{ route('machines') }}" class="btn btn-sm btn-outline-primary ms-2">Buka layar penuh</a>
                </h4>
                <p class="text-muted small mb-3">Status tiap booth, sisa kertas dan printer. Diperbarui otomatis tiap 30 detik.</p>
                <div id="machines-panel" wire:ignore data-url="{{ route('machines.panel') }}">
                    @include('dashboard.partials.machines-panel', [
                        'machines' => app(\App\Services\BoothStatus::class)->all(),
                        'lowPaper' => \App\Services\BoothStatus::LOW_PAPER,
                    ])
                </div>
                <script>
                    (function () {
                        if (window.__machinesPanelTimer) return;
                        window.__machinesPanelTimer = setInterval(function () {
                            var el = document.getElementById('machines-panel');
                            if (!el || document.hidden) return;
                            fetch(el.dataset.url, {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                                .then(function (r) { return r.ok ? r.text() : null; })
                                .then(function (html) { if (html) el.innerHTML = html; })
                                .catch(function () {});
                        }, 30000);
                    })();
                </script>
            </div>
        </div>
    </div>
</div>
