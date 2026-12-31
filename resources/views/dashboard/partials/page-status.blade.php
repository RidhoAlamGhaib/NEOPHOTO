{{-- Message after saving on the office pages (Pengguna Kantor, Hak Akses). --}}
@if (session('status'))
    <div class="alert alert-success d-flex align-items-center gap-2" role="status"><i class="mdi mdi-check-circle"></i> {{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        @foreach ($errors->all() as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif
