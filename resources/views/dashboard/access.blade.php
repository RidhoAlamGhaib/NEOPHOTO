@extends('layouts.dashboard')

@section('title', 'Hak Akses Dashboard – Neophoto')

@php
    $badge = ['admin' => 'primary', 'marketing' => 'info', 'hrd' => 'success', 'key-generator' => 'warning'];
    $groups = collect($sections)->groupBy(fn (array $s) => $s[0], preserveKeys: true);
@endphp

@section('content')
<div class="main-panel">
  <div class="content-wrapper">
    <div class="page-header">
      <h3 class="page-title">
        <span class="page-title-icon bg-gradient-primary text-white me-2"><i class="mdi mdi-shield-key"></i></span>
        Hak Akses Dashboard
      </h3>
      <nav aria-label="breadcrumb">
        <ul class="breadcrumb">
          <li class="breadcrumb-item">Pengaturan</li>
          <li class="breadcrumb-item active" aria-current="page">Hak Akses</li>
        </ul>
      </nav>
    </div>

    @include('dashboard.partials.page-status')

    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <form method="POST" action="{{ route('dashboard-access.update') }}">
              @csrf
              @method('PUT')
              <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h4 class="card-title mb-0">Siapa lihat apa: per peran</h4>
                <button type="submit" class="btn btn-gradient-primary btn-sm">Simpan perubahan</button>
              </div>
              <p class="card-description mt-2">
                Centang bagian dashboard yang boleh dilihat tiap peran. Bagian yang tidak dicentang hilang dari
                dashboard dan sidebar, dan link-nya ditolak.
              </p>
              <div class="table-responsive">
                <table class="table table-bordered align-middle">
                  <thead>
                    <tr>
                      <th>Bagian dashboard</th>
                      <th class="text-center">
                        <label class="badge badge-gradient-danger">Superadmin</label>
                        <div class="small text-muted mt-1"><i class="mdi mdi-lock"></i> semua</div>
                      </th>
                      @foreach ($roles as $role => $label)
                        <th class="text-center"><label class="badge badge-gradient-{{ $badge[$role] ?? 'secondary' }}">{{ $label }}</label></th>
                      @endforeach
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($groups as $group => $items)
                      <tr class="table-light"><td colspan="{{ count($roles) + 2 }}" class="fw-bold small text-uppercase text-muted py-2">{{ $group }}</td></tr>
                      @foreach ($items as $key => [$g, $label])
                        <tr>
                          <td>{{ $label }}</td>
                          <td class="text-center"><i class="mdi mdi-check-bold text-primary" aria-label="selalu"></i></td>
                          @foreach ($roles as $role => $roleLabel)
                            <td class="text-center">
                              <div class="form-check form-check-primary d-inline-block m-0">
                                <label class="form-check-label">
                                  <input type="checkbox" class="form-check-input" name="sections[{{ $role }}][]" value="{{ $key }}"
                                         aria-label="{{ $roleLabel }}: {{ $label }}" @checked(in_array($key, $matrix[$role] ?? [], true))>
                                </label>
                              </div>
                            </td>
                          @endforeach
                        </tr>
                      @endforeach
                    @endforeach
                    <tr class="table-light"><td colspan="{{ count($roles) + 2 }}" class="fw-bold small text-uppercase text-muted py-2">Pengaturan</td></tr>
                    @foreach ($superadminOnly as $label)
                      <tr>
                        <td>{{ $label }} <i class="mdi mdi-lock text-muted" title="Khusus superadmin"></i></td>
                        <td class="text-center"><i class="mdi mdi-check-bold text-primary" aria-label="selalu"></i></td>
                        @foreach ($roles as $role => $roleLabel)
                          <td class="text-center"><span class="text-muted">–</span></td>
                        @endforeach
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            </form>
          </div>
        </div>
      </div>

      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title">Pengecualian per orang</h4>
            <p class="card-description">Buat satu orang yang beda dari perannya (menang atas centang di atas).</p>
            <div class="row">
              <div class="col-md-6">
                <ul class="list-unstyled mb-3">
                  @forelse ($exceptions as $ex)
                    <li class="d-flex align-items-start justify-content-between py-2 border-bottom">
                      <div>
                        <div class="fw-bold">{{ $ex->name }}
                          <label class="badge badge-gradient-{{ $badge[$ex->outlet] ?? 'secondary' }} ms-1" style="font-size:10px">{{ $roles[$ex->outlet] ?? $ex->outlet }}</label>
                        </div>
                        <div class="small">
                          @if ($ex->allowed)
                            <span class="text-success fw-bold">+ boleh</span>
                          @else
                            <span class="text-danger fw-bold">− tidak boleh</span>
                          @endif
                          {{ $sections[$ex->section][1] ?? $ex->section }}
                        </div>
                      </div>
                      <form method="POST" action="{{ route('dashboard-access.exceptions.destroy', $ex->id) }}">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger py-1 px-2" title="Hapus pengecualian"><i class="mdi mdi-close"></i></button>
                      </form>
                    </li>
                  @empty
                    <li class="text-muted small py-2">Belum ada pengecualian.</li>
                  @endforelse
                </ul>
              </div>
              <div class="col-md-6">
                <form method="POST" action="{{ route('dashboard-access.exceptions.store') }}">
                  @csrf
                  <div class="row">
                    <div class="col-sm-6 form-group mb-2">
                      <label class="small" for="ex-user">Orang</label>
                      <select id="ex-user" name="user_id" class="form-select form-select-sm" required>
                        @foreach ($people as $p)
                          <option value="{{ $p->id }}">{{ $p->name }} ({{ $roles[$p->outlet] ?? $p->outlet }})</option>
                        @endforeach
                      </select>
                    </div>
                    <div class="col-sm-6 form-group mb-2">
                      <label class="small" for="ex-section">Bagian</label>
                      <select id="ex-section" name="section" class="form-select form-select-sm" required>
                        @foreach ($groups as $group => $items)
                          <optgroup label="{{ $group }}">
                            @foreach ($items as $key => [$g, $label])
                              <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                          </optgroup>
                        @endforeach
                      </select>
                    </div>
                  </div>
                  <div class="d-flex gap-2">
                    <button name="allowed" value="1" class="btn btn-sm btn-gradient-success">+ Boleh lihat</button>
                    <button name="allowed" value="0" class="btn btn-sm btn-gradient-danger">− Sembunyikan</button>
                  </div>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection
