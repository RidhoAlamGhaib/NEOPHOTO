{{-- Dashboard box "Kondisi Mesin": the machine cards, reloaded only when "Update" is pressed. --}}
<div class="row">
    <div class="col-12 grid-margin">
        <div class="card">
            <div class="card-body">
                <h4 class="card-title d-flex flex-wrap align-items-center gap-2">
                    Kondisi Mesin
                    <button type="button" class="btn btn-sm btn-primary ms-2" id="machines-update"
                            data-url="{{ route('machines.panel') }}"
                            onclick="(function (b) {
                                var el = document.getElementById('machines-panel');
                                b.disabled = true; b.textContent = 'Memuat…';
                                fetch(b.dataset.url + '?outlet=' + encodeURIComponent(window.__mpOutlet !== undefined ? window.__mpOutlet : ((document.querySelector('.mp') || {dataset: {}}).dataset.selected || '')), {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                                    .then(function (r) { return r.ok ? r.text() : null; })
                                    .then(function (html) { if (html) el.innerHTML = html; })
                                    .catch(function () {})
                                    .then(function () { b.disabled = false; b.textContent = 'Update'; });
                            })(this)">Update</button>
                    <a href="{{ route('machines') }}" class="btn btn-sm btn-outline-primary">Buka layar penuh</a>
                </h4>
                <p class="text-muted small mb-3">Status tiap booth, sisa kertas dan printer. Tekan Update untuk data terbaru.</p>
                <div id="machines-panel" wire:ignore>
                    @include('dashboard.partials.machines-panel', [
                        'machines' => app(\App\Services\BoothStatus::class)->all(),
                        'lowPaper' => \App\Services\BoothStatus::LOW_PAPER,
                    ])
                </div>
            </div>
        </div>
    </div>
</div>
