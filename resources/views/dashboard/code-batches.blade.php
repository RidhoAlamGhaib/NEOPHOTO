@extends('layouts.dashboard')

@section('title', 'Bulk Kode – Neophoto')

@php
    $kindBadge = ['cgv' => 'danger', 'event' => 'info'];
    $freshBatch = $fresh ? $batches->firstWhere('id', $fresh) : null;
@endphp

@section('content')
<div class="main-panel">
  <div class="content-wrapper">
    <div class="page-header">
      <h3 class="page-title">
        <span class="page-title-icon bg-gradient-primary text-white me-2"><i class="mdi mdi-ticket-confirmation"></i></span>
        Bulk Kode
      </h3>
      <nav aria-label="breadcrumb">
        <ul class="breadcrumb">
          <li class="breadcrumb-item">Pengaturan</li>
          <li class="breadcrumb-item active" aria-current="page">Bulk Kode</li>
        </ul>
      </nav>
    </div>

    @include('dashboard.partials.page-status')

    @if ($freshBatch)
      <div class="card mb-4 border border-success">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3 py-4">
          <div>
            <h4 class="card-title mb-1">{{ number_format($freshBatch->quantity) }} kode {{ $freshBatch->name }} siap</h4>
            <p class="text-muted mb-0 small">File-nya otomatis ke-download. Kalau belum, pencet tombol di kanan.</p>
          </div>
          <a id="fresh-download" href="{{ route('code-batches.export', $freshBatch) }}" class="btn btn-gradient-success">
            <i class="mdi mdi-download me-1"></i> Download kode (Excel/CSV)
          </a>
        </div>
      </div>
      <script>document.addEventListener('DOMContentLoaded', function () { window.location.href = document.getElementById('fresh-download').href; });</script>
    @endif

    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title">Bikin kode massal</h4>
            <p class="card-description">
              Buat CGV atau event. Tiap kode bisa dipakai sekali di booth. Kode CGV langsung kehitung di kartu
              <span class="text-primary">Sisa Kode CGV</span> di dashboard.
            </p>
            <form method="POST" action="{{ route('code-batches.store') }}" class="forms-sample"
                  onsubmit="var b=this.querySelector('[type=submit]'); b.disabled=true; b.textContent='Lagi dibikin…';">
              @csrf
              <div class="row">
                <div class="col-md-3 form-group">
                  <label for="kind">Untuk</label>
                  <select id="kind" name="kind" class="form-select" required
                          onchange="document.getElementById('name').setAttribute('list', 'names-' + this.value); document.getElementById('name-label').textContent = this.value === 'cgv' ? 'Nama site CGV' : 'Nama event';">
                    @foreach ($kinds as $value => $label)
                      <option value="{{ $value }}" @selected(old('kind', 'cgv') === $value)>{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-md-5 form-group">
                  <label for="name" id="name-label">{{ old('kind', 'cgv') === 'cgv' ? 'Nama site CGV' : 'Nama event' }}</label>
                  <input id="name" name="name" class="form-control" required maxlength="60" list="names-{{ old('kind', 'cgv') }}"
                         value="{{ old('name') }}" placeholder="contoh: CGV Grand Indonesia" autocomplete="off">
                  @foreach ($knownNames as $kind => $names)
                    <datalist id="names-{{ $kind }}">
                      @foreach ($names as $n)<option value="{{ $n }}">@endforeach
                    </datalist>
                  @endforeach
                  <small class="text-muted">Pilih dari saran kalau sitenya sudah pernah dapat kode, biar terhitung jadi satu.</small>
                </div>
                <div class="col-md-4 form-group">
                  <label for="note">Catatan <small class="text-muted">(opsional)</small></label>
                  <input id="note" name="note" class="form-control" maxlength="120" value="{{ old('note') }}" placeholder="contoh: kiriman Januari 2027">
                </div>
                <div class="col-md-4 form-group">
                  <label for="product_id">Produk</label>
                  <select id="product_id" name="product_id" class="form-select" required>
                    @foreach ($products as $p)
                      <option value="{{ $p->id }}" @selected((int) old('product_id', 0) === $p->id)>{{ $p->name }} ({{ $p->type }})</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-md-4 form-group">
                  <label>Layout</label>
                  <div class="d-flex flex-column gap-1 mt-1">
                    <div class="form-check form-check-primary m-0">
                      <label class="form-check-label">
                        <input type="radio" class="form-check-input" name="own_layout" value="1" @checked(old('own_layout', '1') === '1')>
                        Customer pilih sendiri di booth
                      </label>
                    </div>
                    <div class="form-check form-check-primary m-0">
                      <label class="form-check-label">
                        <input type="radio" class="form-check-input" name="own_layout" value="0" @checked(old('own_layout') === '0')>
                        Sesuai produk
                      </label>
                    </div>
                  </div>
                </div>
                <div class="col-md-2 col-6 form-group">
                  <label for="print_count">Cetak per kode</label>
                  <input id="print_count" name="print_count" type="number" class="form-control" required min="1" max="20" value="{{ old('print_count', 1) }}">
                </div>
                <div class="col-md-2 col-6 form-group">
                  <label for="quantity">Jumlah kode</label>
                  <input id="quantity" name="quantity" type="number" class="form-control" required min="1" max="{{ $max }}" value="{{ old('quantity', 100) }}">
                  <small class="text-muted">Maks. {{ number_format($max) }}</small>
                </div>
              </div>
              <button type="submit" class="btn btn-gradient-primary"><i class="mdi mdi-ticket-confirmation me-1"></i> Bikin & download</button>
            </form>
          </div>
        </div>
      </div>

      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title">Batch yang sudah dibuat <span class="text-muted small fw-normal">({{ $batches->count() }})</span></h4>
            <p class="card-description">
              Hapus cuma membuang kode yang <b>belum dipakai</b>. Kode yang sudah dipakai tetap disimpan buat riwayat dan laporan.
            </p>
            <div class="table-responsive">
              <table class="table table-hover align-middle">
                <thead>
                  <tr><th>Batch</th><th>Produk / layout</th><th class="text-end">Kode</th><th class="text-end">Dipakai</th><th class="text-end">Sisa</th><th>Dibuat</th><th class="text-end">Aksi</th></tr>
                </thead>
                <tbody>
                  @forelse ($batches as $b)
                    <tr @class(['table-success' => $freshBatch && $b->id === $freshBatch->id])>
                      <td>
                        <div class="fw-bold">
                          <label class="badge badge-gradient-{{ $kindBadge[$b->kind] ?? 'secondary' }} me-1">{{ $kinds[$b->kind] ?? $b->kind }}</label>
                          {{ $b->name }}
                        </div>
                        <div class="small text-muted">#{{ $b->id }}{{ $b->note ? ' · '.$b->note : '' }}</div>
                      </td>
                      <td>
                        <div>{{ $b->product?->name ?? '–' }}</div>
                        <div class="small text-muted">{{ $b->print_type ? 'Layout '.$b->print_type : 'Pilih sendiri' }} · {{ $b->print_count }}× cetak</div>
                      </td>
                      <td class="text-end">{{ number_format($b->quantity - $b->deleted_count) }}
                        @if ($b->deleted_count)<div class="small text-muted">{{ number_format($b->deleted_count) }} dihapus</div>@endif
                      </td>
                      <td class="text-end">{{ number_format($b->used_count) }}</td>
                      <td class="text-end fw-bold">{{ number_format($b->left_count) }}</td>
                      <td class="small">{{ $b->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}<div class="text-muted">{{ $b->creator?->name ?? '–' }}</div></td>
                      <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary py-1 px-2" title="Download kode" href="{{ route('code-batches.export', $b) }}"><i class="mdi mdi-download"></i></a>
                        @if ($b->left_count > 0)
                          <form method="POST" action="{{ route('code-batches.destroy', $b) }}" class="d-inline"
                                onsubmit="return confirm(@js('Hapus '.number_format($b->left_count).' kode '.$b->name.' yang belum dipakai?'.($b->used_count ? ' '.number_format($b->used_count).' kode yang sudah dipakai tetap disimpan.' : '').' Kode yang sudah dikirim ke site/event jadi tidak bisa dipakai.'))">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-danger py-1 px-2" title="Hapus kode yang belum dipakai"><i class="mdi mdi-delete"></i></button>
                          </form>
                        @endif
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada batch.</td></tr>
                  @endforelse
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
