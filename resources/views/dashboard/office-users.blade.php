@extends('layouts.dashboard')

@section('title', 'Pengguna Kantor – Neophoto')

@php
    $badge = ['superadmin' => 'danger', 'admin' => 'primary', 'marketing' => 'info', 'hrd' => 'success', 'key-generator' => 'warning'];
    $form = $editing;
@endphp

@section('content')
<div class="main-panel">
  <div class="content-wrapper">
    <div class="page-header">
      <h3 class="page-title">
        <span class="page-title-icon bg-gradient-primary text-white me-2"><i class="mdi mdi-account-multiple-plus"></i></span>
        Pengguna Kantor
      </h3>
      <nav aria-label="breadcrumb">
        <ul class="breadcrumb">
          <li class="breadcrumb-item">Pengaturan</li>
          <li class="breadcrumb-item active" aria-current="page">Pengguna Kantor</li>
        </ul>
      </nav>
    </div>

    @include('dashboard.partials.page-status')

    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body" id="form-pengguna">
            <h4 class="card-title">{{ $form ? 'Ubah pengguna: '.$form->name : 'Tambah pengguna' }}</h4>
            <p class="card-description">
              Cuma superadmin yang bisa bikin akun. Yang boleh dilihat tiap peran diatur di
              <a href="{{ route('dashboard-access.index') }}" class="text-primary">Hak Akses Dashboard</a>.
            </p>
            <form method="POST" action="{{ $form ? route('office-users.update', $form) : route('office-users.store') }}" class="forms-sample">
              @csrf
              @if ($form) @method('PUT') @endif
              <div class="row">
                <div class="col-md-4 form-group">
                  <label for="name">Nama <small class="text-muted">(bisa dipakai login)</small></label>
                  <input id="name" name="name" class="form-control" required maxlength="255" value="{{ old('name', $form?->name) }}">
                </div>
                <div class="col-md-4 form-group">
                  <label for="email">Email <small class="text-muted">(bisa dipakai login)</small></label>
                  <input id="email" name="email" type="email" class="form-control" required maxlength="255" value="{{ old('email', $form?->email) }}">
                </div>
                <div class="col-md-4 form-group">
                  <label for="phone">No HP</label>
                  <input id="phone" name="phone" class="form-control" maxlength="30" value="{{ old('phone', $form?->phone) }}">
                </div>
                <div class="col-md-4 form-group">
                  <label for="outlet">Peran</label>
                  <select id="outlet" name="outlet" class="form-select" required>
                    @foreach ($roles as $value => $label)
                      <option value="{{ $value }}" @selected(old('outlet', $form?->outlet ?? 'admin') === $value)>{{ $label }}</option>
                    @endforeach
                  </select>
                </div>
                <div class="col-md-4 form-group" id="password">
                  <label for="pw">{{ $form ? 'Password baru' : 'Password' }} <small class="text-muted">({{ $form ? 'kosongkan kalau tidak diganti' : 'min. 8 karakter' }})</small></label>
                  <input id="pw" name="password" type="password" class="form-control" autocomplete="new-password" @required(! $form) minlength="8">
                </div>
                <div class="col-md-4 form-group">
                  <label for="pw2">Ulangi password</label>
                  <input id="pw2" name="password_confirmation" type="password" class="form-control" autocomplete="new-password" @required(! $form) minlength="8">
                </div>
              </div>
              <div class="d-flex flex-wrap align-items-center gap-3">
                <button type="submit" class="btn btn-gradient-primary">Simpan</button>
                <a href="{{ route('office-users.index') }}" class="btn btn-light">Batal</a>
                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-check-primary m-0">
                  <label class="form-check-label">
                    <input type="checkbox" class="form-check-input" name="is_active" value="1" @checked(old('is_active', $form ? ($form->is_active !== false) : true))>
                    Akun aktif
                  </label>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
              <h4 class="card-title mb-0">Akun orang kantor <span class="text-muted small fw-normal">({{ $users->count() }})</span></h4>
              <form method="GET" action="{{ route('office-users.index') }}" class="d-flex gap-2">
                <select name="peran" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()" aria-label="Peran">
                  <option value="">Semua peran</option>
                  @foreach ($roles as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['peran'] ?? '') === $value)>{{ $label }}</option>
                  @endforeach
                </select>
                <input name="cari" class="form-control form-control-sm" style="width:200px" placeholder="Cari nama / email" value="{{ $filters['cari'] ?? '' }}" aria-label="Cari">
              </form>
            </div>
            <p class="card-description">Hanya akun kantor. Kasir outlet dan karyawan absen tidak muncul di sini.</p>
            <div class="table-responsive">
              <table class="table table-hover">
                <thead>
                  <tr><th>Nama</th><th>Peran</th><th>No HP</th><th>Status</th><th>Dibuat</th><th class="text-end">Aksi</th></tr>
                </thead>
                <tbody>
                  @forelse ($users as $u)
                    @php $active = $u->is_active !== false; @endphp
                    <tr @class(['text-muted' => ! $active])>
                      <td><div class="fw-bold">{{ $u->name }}</div><div class="small text-muted">{{ $u->email }}</div></td>
                      <td><label class="badge badge-gradient-{{ $badge[$u->outlet] ?? 'secondary' }}">{{ $roles[$u->outlet] ?? $u->outlet }}</label></td>
                      <td>{{ $u->phone ?: '–' }}</td>
                      <td>
                        @if ($active)
                          <span class="text-success fw-bold"><i class="mdi mdi-checkbox-blank-circle" style="font-size:9px"></i> Aktif</span>
                        @else
                          <span class="text-muted"><i class="mdi mdi-checkbox-blank-circle-outline" style="font-size:9px"></i> Nonaktif</span>
                        @endif
                      </td>
                      <td class="small">{{ $u->created_at?->timezone(config('app.timezone'))->format('d M Y') ?? '–' }}</td>
                      <td class="text-end text-nowrap">
                        <a class="btn btn-sm btn-outline-primary py-1 px-2" title="Ubah" href="{{ route('office-users.index', ['edit' => $u->id]) }}#form-pengguna"><i class="mdi mdi-pencil"></i></a>
                        <a class="btn btn-sm btn-outline-secondary py-1 px-2" title="Ganti password" href="{{ route('office-users.index', ['edit' => $u->id]) }}#password"><i class="mdi mdi-lock-reset"></i></a>
                        @unless ($u->is(auth()->user()))
                          <form method="POST" action="{{ route('office-users.toggle', $u) }}" class="d-inline"
                                onsubmit="return confirm(@js(($active ? 'Nonaktifkan ' : 'Aktifkan lagi ').$u->name.'?'))">
                            @csrf
                            @method('PATCH')
                            <button class="btn btn-sm btn-outline-danger py-1 px-2" title="{{ $active ? 'Nonaktifkan' : 'Aktifkan lagi' }}">
                              <i class="mdi {{ $active ? 'mdi-account-off' : 'mdi-account-check' }}"></i>
                            </button>
                          </form>
                        @endunless
                      </td>
                    </tr>
                  @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada akun yang cocok.</td></tr>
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
