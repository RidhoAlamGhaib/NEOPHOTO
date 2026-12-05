@php
    $msMachines = app(\App\Services\BoothStatus::class)->all();
    $msLabel = ['idle' => 'Siap', 'session' => 'Ada customer', 'admin' => 'Menu admin', 'problem' => 'Perlu dicek', 'off' => 'Mati'];
    $msBadge = ['idle' => 'bg-success', 'session' => 'bg-primary', 'admin' => 'bg-warning', 'problem' => 'bg-danger', 'off' => 'bg-secondary'];
@endphp
<div class="row">
    <div class="col-12 grid-margin">
        <div class="card">
            <div class="card-body">
                <h4 class="card-title d-flex flex-wrap align-items-center gap-2">
                    Kondisi Mesin
                    <a href="{{ route('machines') }}" class="btn btn-sm btn-primary ms-2">Buka detail (auto refresh)</a>
                </h4>
                @if ($msMachines === [])
                    <p class="text-muted mb-0">Belum ada mesin yang mengirim status (aplikasi booth 2026.12.3 ke atas).</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Mesin</th>
                                    <th>Outlet</th>
                                    <th>Status</th>
                                    <th>Sisa kertas</th>
                                    <th>Printer</th>
                                    <th>Update terakhir</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($msMachines as $m)
                                    <tr>
                                        <td>{{ $m['machine'] }}</td>
                                        <td>{{ $m['outlet'] }}</td>
                                        <td><span class="badge {{ $msBadge[$m['status']] }}">{{ $msLabel[$m['status']] }}</span></td>
                                        <td>
                                            @if ($m['paper_left'] === null)
                                                –
                                            @elseif ($m['paper_left'] <= 0)
                                                <span class="badge bg-danger">Habis</span>
                                            @else
                                                <span class="{{ $m['paper_level'] === 'low' ? 'text-warning fw-bold' : '' }}">{{ number_format($m['paper_left']) }}</span>@if ($m['paper_total'])<span class="text-muted"> / {{ number_format($m['paper_total']) }}</span>@endif
                                            @endif
                                        </td>
                                        <td class="{{ $m['printer_ok'] === false ? 'text-danger fw-bold' : '' }}">{{ $m['printer'] !== '' ? $m['printer'] : '–' }}</td>
                                        <td class="text-muted">{{ $m['seen_ago'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
