@php
  /** @var \App\Models\SoftfileSession|null $row */
  /** @var array{name: ?string, email: ?string, phone: ?string}|null $contact */
  $tanggal = fn ($t) => $t->copy()->locale('id')->translatedFormat('j M Y');
  $tanggalJam = fn ($t) => $t->copy()->locale('id')->translatedFormat('j M Y, H.i');
  $bulan = max(1, (int) round($holdDays / 30));
  $holdLabel = $holdDays >= 60 ? $bulan.' bulan' : $holdDays.' hari';
  $held = $row && $row->isHeld();
  $end = $row ? $row->keepUntil() : null;
  $mainFiles = $files['main'] ?? [];
  $videos = $files['videos'] ?? [];
  $individual = $files['individual'] ?? [];
  $all = array_merge($mainFiles, $videos, $individual);
  $hasFiles = $all !== [];
  $driveUrl = $row ? 'https://drive.google.com/drive/folders/'.$row->folder_id : null;
  $pendingEmail = session('membershipPendingEmail') ?? ($errors->membershipVerification->any() ? old('email') : null);
  $sheetMode = $pendingEmail ? 'verify' : ($errors->membershipRegistration->any() ? 'register' : ($errors->membershipLogin->any() ? 'login' : ''));
  $returnTo = '/s/'.$code;
  $sessionAt = $row ? $row->expires_at->copy()->subDays($days) : null;
  $lbData = array_map(fn ($f) => ['kind' => $f['kind'], 'label' => $f['label'], 'large' => $f['large'], 'preview' => $f['preview'], 'download' => $f['download']], $all);
  $ix = 0;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover"/>
  <meta name="robots" content="noindex, nofollow"/>
  <meta name="theme-color" content="#FFFFFF"/>
  <title>Soft file sesi {{ $code }} – Neo Photo</title>
  <meta name="description" content="Foto dan video sesi photobooth Neo Photo kamu."/>
  <link rel="icon" href="{{ asset('favicon.ico') }}"/>
  <link rel="preconnect" href="https://lh3.googleusercontent.com"/>
  <style>
    /* Palet merek, sama dengan beranda. Jangan diganti jadi abu-abu. */
    :root{--pink:#FF6BAE;--pink-dark:#E8458A;--pink-light:#FFD6EC;--pink-bg:#FFF0F7;
      --mint:#5DD9C4;--mint-light:#C8F5EE;--mint-dark:#38B2A0;--yellow:#FFD166;--yellow-bg:#FFF2D4;
      --dark:#2D1B3D;--text:#4A3050;--muted:#9B7FAD;--border:#F5D0E8;--wash:#FFF8FB}
    *,*::before,*::after{box-sizing:border-box}
    html{-webkit-text-size-adjust:100%}
    body{margin:0;background:var(--wash);color:var(--text);line-height:1.5;
      font-family:system-ui,-apple-system,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;font-size:14px}
    a{color:inherit;text-decoration:none}
    button{font:inherit;color:inherit;cursor:pointer}
    img{max-width:100%}
    h1,h2{margin:0;color:var(--dark);font-weight:700;letter-spacing:-.01em}
    .wrap{width:100%;max-width:1280px;margin:0 auto;padding:0 12px}
    @media (min-width:720px){.wrap{padding:0 24px}}
    .kecil{font-size:11px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--muted)}

    /* Bar atas tipis, nempel di layar */
    .top{position:sticky;top:0;z-index:5;background:rgba(255,248,251,.92);
      backdrop-filter:saturate(180%) blur(8px);border-bottom:1px solid var(--border)}
    .top .wrap{display:flex;align-items:center;justify-content:space-between;gap:12px;height:52px}
    .top img{display:block;width:92px;height:auto}

    /* Judul sesi */
    .intro{padding:18px 0 14px}
    .intro h1{margin:5px 0 0;font-size:20px}
    .status{display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px;margin:9px 0 0;color:var(--muted);font-size:13px}
    .status b{color:var(--text);font-weight:700}
    .tagi{padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
    .tagi-sisa{background:var(--yellow-bg);color:#8A6512}
    .tagi-simpan{background:var(--mint-light);color:var(--mint-dark)}

    .actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:42px;
      padding:10px 18px;border:1px solid transparent;border-radius:10px;font-size:14px;font-weight:700}
    .btn svg{flex:none;width:16px;height:16px}
    .btn-plum{background:var(--dark);color:#fff}
    .btn-pink{background:var(--pink-dark);color:#fff}
    .btn-line{background:#fff;border-color:var(--border);color:var(--dark)}
    .btn-block{width:100%}

    /* Galeri: foto rapat, tanpa bingkai dan tanpa keterangan per foto */
    .section{margin-top:26px}
    .section-head{display:flex;align-items:center;gap:8px;margin-bottom:9px}
    .section-head span::before{content:"·";margin-right:8px}
    .grid{display:grid;gap:6px;grid-template-columns:repeat(auto-fill,minmax(104px,1fr))}
    .grid-main{grid-template-columns:repeat(auto-fill,minmax(230px,1fr))}
    .grid-video{grid-template-columns:repeat(auto-fill,minmax(160px,1fr))}
    .tile{position:relative;margin:0;background:var(--pink-bg);border-radius:8px;overflow:hidden}
    .tile .open{display:block;width:100%;padding:0;border:0;background:none}
    .tile .pic{position:relative;aspect-ratio:3/4}
    .grid-main .tile .pic{aspect-ratio:4/5}
    .tile img{display:block;width:100%;height:100%;object-fit:cover}
    .grid-main .tile img{object-fit:contain}
    .tile .play{position:absolute;inset:0;display:grid;place-items:center}
    .tile .play svg{width:40px;height:40px;padding:12px;border-radius:50%;background:rgba(45,27,61,.55);color:#fff}
    .tile .tag{position:absolute;left:7px;top:7px;padding:3px 8px;border-radius:999px;
      background:var(--pink-dark);color:#fff;font-size:10px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
    .dl{position:absolute;right:7px;bottom:7px;display:grid;place-items:center;width:28px;height:28px;
      border-radius:8px;background:rgba(45,27,61,.55);color:#fff}
    .dl svg{width:15px;height:15px}
    .dl:hover{background:var(--pink-dark)}

    /* Blok teks */
    .card{margin-top:30px;padding:20px;border:1px solid var(--pink-light);border-radius:14px;background:var(--pink-bg)}
    .card h2{font-size:16px}
    .card p{margin:6px 0 0;color:var(--muted);font-size:13px}
    .card ul{margin:12px 0 0;padding:0 0 0 18px;color:var(--text);font-size:13px}
    .card li{margin-top:5px}
    .card li::marker{color:var(--pink)}
    .card .actions{margin-top:16px}
    .card small{display:block;margin-top:10px;color:var(--muted);font-size:12px}
    .flash{display:flex;gap:8px;align-items:flex-start;margin-top:14px;padding:10px 13px;
      border-radius:10px;background:var(--mint-light);color:var(--mint-dark);font-size:13px;font-weight:600}
    .flash svg{flex:none;width:16px;height:16px;margin-top:2px}
    .hint{margin-top:20px;padding:13px 15px;border-radius:12px;background:#fff;
      border:1px solid var(--border);color:var(--muted);font-size:12px}
    .hint b{color:var(--dark);font-weight:700}
    .state{margin-top:14px;padding:20px;border:1px solid var(--border);border-radius:14px;background:#fff}
    .state p{margin:0;color:var(--muted);font-size:13px}
    .state p+p{margin-top:6px}
    .spin{width:20px;height:20px;margin-bottom:10px;border:2px solid var(--pink-light);
      border-top-color:var(--pink-dark);border-radius:50%;animation:spin 1s linear infinite}
    @keyframes spin{to{transform:rotate(360deg)}}
    .foot{margin-top:36px;padding:16px 0 28px;border-top:1px solid var(--border);color:var(--muted);font-size:12px}
    .foot nav{display:flex;gap:16px;margin-bottom:6px}
    .foot a{color:var(--pink-dark);font-weight:700}

    /* Pratinjau foto */
    dialog{padding:0;border:0}
    dialog::backdrop{background:rgba(26,14,34,.94)}
    .lb{width:100vw;max-width:100vw;height:100%;max-height:100%;margin:0;background:transparent;color:#fff}
    .lb[open]{display:flex;flex-direction:column}
    .lb-top{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;font-size:13px;font-weight:600}
    .lb-x{display:grid;place-items:center;width:36px;height:36px;border:0;border-radius:10px;background:rgba(255,255,255,.16);color:#fff}
    .lb-x svg{width:17px;height:17px}
    .lb-stage{position:relative;flex:1;display:flex;align-items:center;justify-content:center;min-height:0;padding:0 10px}
    .lb-stage img{max-width:100%;max-height:100%;border-radius:8px;object-fit:contain}
    .lb-stage iframe{width:100%;max-width:860px;height:min(72vh,580px);border:0;border-radius:8px;background:#000}
    .lb-nav{position:absolute;top:50%;display:grid;place-items:center;width:38px;height:38px;border:0;
      border-radius:10px;background:rgba(255,255,255,.16);color:#fff;transform:translateY(-50%)}
    .lb-nav svg{width:19px;height:19px}
    .lb-prev{left:8px}.lb-next{right:8px}
    .lb-bottom{display:flex;justify-content:center;padding:14px 14px calc(14px + env(safe-area-inset-bottom))}

    /* Form member */
    .sheet{width:100%;max-width:400px;max-height:92vh;margin:auto auto 0;border-radius:18px 18px 0 0;background:#fff;color:var(--text)}
    @media (min-width:600px){.sheet{margin:auto;border-radius:18px}}
    .sheet::backdrop{background:rgba(45,27,61,.55)}
    .sheet-in{padding:20px 18px calc(20px + env(safe-area-inset-bottom))}
    .sheet-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:4px}
    .sheet h2{font-size:17px}
    .sheet .x{display:grid;place-items:center;flex:none;width:32px;height:32px;border:0;border-radius:50%;background:var(--pink-bg);color:var(--pink-dark)}
    .sheet .x svg{width:15px;height:15px}
    .sheet .sub{margin:0 0 14px;color:var(--muted);font-size:13px}
    .tabs{display:grid;grid-template-columns:1fr 1fr;gap:4px;margin-bottom:14px;padding:4px;border-radius:999px;background:var(--pink-bg)}
    .tabs button{padding:9px;border:0;border-radius:999px;background:transparent;color:var(--muted);font-size:13px;font-weight:700}
    .tabs button[aria-selected="true"]{background:#fff;color:var(--pink-dark)}
    .field{margin-bottom:10px}
    .field label{display:block;margin-bottom:4px;font-size:12px;font-weight:700;color:var(--dark)}
    .field input{width:100%;min-height:44px;padding:11px 13px;border:1px solid var(--border);
      border-radius:12px;background:#fff;color:var(--dark);font:inherit;font-size:16px;outline:none}
    .field input:focus{border-color:var(--pink)}
    .field .err{margin-top:4px;color:#C32F5B;font-size:12px}
    .alert{margin-bottom:10px;padding:9px 12px;border-radius:10px;font-size:12px}
    .alert-bad{background:#FDECF1;color:#B0244F}
    .alert-info{background:var(--mint-light);color:var(--mint-dark)}
    .prefill{margin:0 0 12px;padding:10px 12px;border-radius:10px;background:var(--pink-bg);color:var(--muted);font-size:12px}
    .linkish{border:0;background:none;color:var(--pink-dark);font-weight:700;text-decoration:underline;padding:0}
    .fine{margin:10px 0 0;color:var(--muted);font-size:12px;text-align:center}
    @media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
  </style>
</head>
<body>

<header class="top">
  <div class="wrap">
    <a href="{{ route('index') }}" aria-label="Neo Photo"><img src="{{ asset('assets/img/logoNeo.png') }}" alt="Neo Photo Indonesia" width="92" height="14"/></a>
    <span class="kecil">{{ $code }}</span>
  </div>
</header>

<div class="wrap">
  <section class="intro">
    @if ($state === 'pending')
      <h1>Fotomu sedang disiapkan</h1>
      <div class="state">
        <div class="spin"></div>
        <p>Booth baru saja mengirim fotomu. Halaman ini terbuka sendiri begitu siap, biasanya beberapa detik.</p>
        <p>Lebih dari 10 menit belum muncul? Tunjukkan kode <b>{{ $code }}</b> ke kru outlet.</p>
      </div>
    @elseif ($state === 'gone')
      <p class="kecil">{{ $tanggal($sessionAt) }}@if ($row->outlet) · {{ $row->outlet }}@endif</p>
      <h1>Sesi ini sudah dihapus</h1>
      <div class="state">
        <p>Soft file disimpan {{ $days }} hari setelah sesi foto, lalu dihapus otomatis. Sesi ini dihapus {{ $tanggal($row->deleted_at ?? $row->keepUntil()) }}.</p>
        <p>Hasil cetakmu tetap aman. Lain kali, daftar member biar fotomu tersimpan sampai {{ $holdLabel }}.</p>
      </div>
    @else
      <p class="kecil">{{ $tanggalJam($sessionAt) }}@if ($row->outlet) · {{ $row->outlet }}@endif</p>
      <h1>Foto kamu</h1>
      <p class="status">
        @if ($held)
          <span class="tagi tagi-simpan">Member</span>
          <span>Tersimpan sampai <b>{{ $tanggal($end) }}</b></span>
          <span>lewat akun{{ $row->member ? ' '.$row->member->name : ' member' }}</span>
        @else
          <span class="tagi tagi-sisa">Gratis {{ $days }} hari</span>
          <span>Dihapus <b>{{ $tanggalJam($end) }}</b></span>
          <span data-end="{{ $end->toIso8601String() }}"></span>
        @endif
      </p>

      <div class="actions">
        <a class="btn btn-pink" href="{{ $driveUrl }}" target="_blank" rel="noopener">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
          Download semua{{ $hasFiles ? ' ('.count($all).' file)' : '' }}
        </a>
        @if (! $held)
          <a class="btn btn-line" href="#member">Simpan sampai {{ $holdLabel }}</a>
        @endif
      </div>
    @endif

    @if (session('softfileStatus') === 'held' && $held)
      <p class="flash" role="status">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>
        Sesi ini tersimpan sampai {{ $tanggal($end) }}.
      </p>
    @elseif (session('status'))
      <p class="flash" role="status">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>
        {{ session('status') }}
      </p>
    @endif
  </section>

  <main>
    @if ($state === 'ready')
      @if (! $hasFiles)
        <div class="state" data-autoreload="20">
          <div class="spin"></div>
          @if (($files['ok'] ?? false) === true)
            <p>Foto dan video masih diunggah dari booth. Halaman ini memuat ulang sendiri; video biasanya muncul 1–3 menit setelah foto.</p>
          @else
            <p>Pratinjau belum bisa dimuat. Coba sebentar lagi, atau buka lewat tombol <b>Download semua</b>.</p>
          @endif
        </div>
      @else
        @foreach ([['Foto cetak', $mainFiles, 'grid grid-main'], ['Video', $videos, 'grid grid-video'], ['Foto individu', $individual, 'grid']] as [$judul, $daftar, $kelas])
          @continue($daftar === [])
          <section class="section" aria-label="{{ $judul }}">
            <div class="section-head"><h2 class="kecil">{{ $judul }}</h2><span class="kecil">{{ count($daftar) }} file</span></div>
            <div class="{{ $kelas }}">
              @foreach ($daftar as $f)
                <figure class="tile">
                  <button class="open" type="button" data-ix="{{ $ix++ }}" aria-label="Buka {{ $f['label'] }}">
                    <div class="pic">
                      <img src="{{ $f['thumb'] }}" alt="{{ $f['label'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.onerror=null;this.src='https://drive.google.com/thumbnail?id={{ $f['id'] }}&sz=w640'"/>
                      @if ($f['kind'] === 'video')
                        <span class="play"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span>
                      @endif
                      @if ($f['picked'])
                        <span class="tag">Dipilih</span>
                      @endif
                    </div>
                  </button>
                  <a class="dl" href="{{ $f['download'] }}" target="_blank" rel="noopener" aria-label="Download {{ $f['label'] }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg></a>
                </figure>
              @endforeach
            </div>
          </section>
        @endforeach

        <p class="hint"><b>Download di HP:</b> buka fotonya, ketuk ikon unduh. Di iPhone, tekan lama lalu pilih Simpan ke Foto. Mau sekaligus satu ZIP? Pakai tombol <b>Download semua</b>.</p>
      @endif
    @endif

    @if (($state === 'ready' && ! $held) || ($state === 'gone' && ! $member))
      <section class="card" id="member" aria-labelledby="member-title">
        @if ($state === 'ready')
          <h2 id="member-title">Simpan sesi ini sampai {{ $holdLabel }}</h2>
          <p>Tanpa akun, foto hilang {{ $days }} hari setelah sesi. Member menyimpannya jauh lebih lama.</p>
        @else
          <h2 id="member-title">Biar sesi berikutnya aman {{ $holdLabel }}</h2>
          <p>Member menyimpan soft file jauh lebih lama dari {{ $days }} hari.</p>
        @endif
        <ul>
          <li>Foto dan video tersimpan {{ $holdLabel }}</li>
          <li>Semua sesimu kumpul di satu akun</li>
          <li>Promo dan benefit member lebih dulu</li>
        </ul>
        @if ($member && $state === 'ready')
          <form method="POST" action="{{ route('softfile.keep', $code) }}" class="actions">
            @csrf
            <button class="btn btn-pink btn-block" type="submit">Simpan {{ $holdLabel }} ke akun {{ \Illuminate\Support\Str::of($member->name)->words(2, '') }}</button>
          </form>
        @elseif (! $member)
          <div class="actions">
            <button class="btn btn-pink" type="button" data-sheet="register">Daftar member</button>
            <button class="btn btn-line" type="button" data-sheet="login">Sudah member? Masuk</button>
          </div>
          @if ($state === 'ready')
            <small>Setelah daftar atau masuk, sesi ini langsung tersimpan.</small>
          @endif
        @endif
      </section>
    @endif
  </main>

  <footer class="foot">
    <nav><a href="{{ route('index') }}">Neo Photo</a><a href="{{ route('frames') }}">Katalog frame</a></nav>
    © {{ date('Y') }} Neo Photo Indonesia · Kode sesi {{ $code }}
  </footer>
</div>

@if ($state === 'ready' && $hasFiles)
  <dialog class="lb" id="lb" aria-label="Pratinjau">
    <div class="lb-top">
      <b id="lb-title"></b>
      <button class="lb-x" type="button" data-close aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
    </div>
    <div class="lb-stage" id="lb-stage">
      <button class="lb-nav lb-prev" type="button" data-step="-1" aria-label="Sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
      <button class="lb-nav lb-next" type="button" data-step="1" aria-label="Berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>
    </div>
    <div class="lb-bottom"><a class="btn btn-pink" id="lb-dl" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg> Download</a></div>
  </dialog>
  <script type="application/json" id="lb-data">@json($lbData)</script>
@endif

@if (! $member && $state !== 'pending')
  <dialog class="sheet" id="sheet" aria-labelledby="sheet-title" data-mode="{{ $sheetMode }}">
    <div class="sheet-in">
      <div class="sheet-head">
        <h2 id="sheet-title">Member Neo Photo</h2>
        <button class="x" type="button" data-close aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
      </div>
      <p class="sub">@if ($state === 'ready')Daftar atau masuk, sesi ini langsung tersimpan {{ $holdLabel }}.@else Daftar sekali, sesi berikutnya tersimpan {{ $holdLabel }}.@endif</p>

      <div class="tabs" role="tablist" data-tabs>
        <button type="button" role="tab" data-tab="register" aria-selected="false">Daftar</button>
        <button type="button" role="tab" data-tab="login" aria-selected="false">Masuk</button>
      </div>

      <section data-panel="register" hidden>
        @if ($errors->membershipRegistration->any())
          <div class="alert alert-bad" role="alert">Periksa lagi data yang kamu isi.</div>
        @endif
        @if ($contact)
          <p class="prefill">Diisi dari data pesanan sesi ini. Kode verifikasi dikirim ke email di bawah — ganti dulu kalau mau pakai email lain.</p>
        @endif
        <form method="POST" action="{{ route('membership.register') }}">
          @csrf
          <input type="hidden" name="return_to" value="{{ $returnTo }}">
          <div class="field">
            <label for="r-name">Nama</label>
            <input id="r-name" name="name" value="{{ old('name', $contact['name'] ?? '') }}" autocomplete="name" required>
            @error('name', 'membershipRegistration')<div class="err">{{ $message }}</div>@enderror
          </div>
          <div class="field">
            <label for="r-phone">No. HP / WhatsApp</label>
            <input id="r-phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone', $contact['phone'] ?? '') }}" autocomplete="tel" placeholder="08xxxxxxxxxx" required>
            @error('phone', 'membershipRegistration')<div class="err">{{ $message }}</div>@enderror
          </div>
          <div class="field">
            <label for="r-email">Email</label>
            <input id="r-email" name="email" type="email" value="{{ old('email', $contact['email'] ?? '') }}" autocomplete="email" placeholder="nama@email.com" required>
            @error('email', 'membershipRegistration')<div class="err">{{ $message }}</div>@enderror
          </div>
          <div class="field">
            <label for="r-pass">Password</label>
            <input id="r-pass" name="password" type="password" minlength="8" autocomplete="new-password" required>
            @error('password', 'membershipRegistration')<div class="err">{{ $message }}</div>@enderror
          </div>
          <div class="field">
            <label for="r-pass2">Ulangi password</label>
            <input id="r-pass2" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
          </div>
          <button class="btn btn-pink btn-block" type="submit">Daftar &amp; kirim kode</button>
          <p class="fine">Kode 6 digit dikirim ke email. Kalau belum masuk, cek folder Spam dan tab Promosi di Gmail.</p>
        </form>
      </section>

      <section data-panel="login" hidden>
        @if ($errors->membershipLogin->any())
          <div class="alert alert-bad" role="alert">{{ $errors->membershipLogin->first() }}</div>
        @endif
        <form method="POST" action="{{ route('membership.login') }}">
          @csrf
          <input type="hidden" name="return_to" value="{{ $returnTo }}">
          <div class="field">
            <label for="l-id">Email atau No. HP</label>
            <input id="l-id" name="email" value="{{ old('email', $contact['email'] ?? $contact['phone'] ?? '') }}" autocomplete="username" required>
          </div>
          <div class="field">
            <label for="l-pass">Password</label>
            <input id="l-pass" name="password" type="password" autocomplete="current-password" required>
          </div>
          <button class="btn btn-plum btn-block" type="submit">Masuk @if ($state === 'ready')&amp; simpan sesi @endif</button>
        </form>
      </section>

      <section data-panel="verify" hidden>
        @if (session('membershipVerificationStatus'))
          <div class="alert alert-info" role="status">{{ session('membershipVerificationStatus') }}</div>
        @endif
        <p class="sub" style="margin-bottom:12px">Masukkan kode 6 digit yang dikirim ke <b>{{ $pendingEmail }}</b>.</p>
        <form method="POST" action="{{ route('membership.verify-email') }}">
          @csrf
          <input type="hidden" name="return_to" value="{{ $returnTo }}">
          <input type="hidden" name="email" value="{{ $pendingEmail }}">
          <div class="field">
            <label for="v-code">Kode verifikasi</label>
            <input id="v-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required style="letter-spacing:.35em;text-align:center;font-size:20px">
            @error('code', 'membershipVerification')<div class="err">{{ $message }}</div>@enderror
          </div>
          <button class="btn btn-plum btn-block" type="submit">Verifikasi @if ($state === 'ready')&amp; simpan sesi @endif</button>
        </form>
        <form method="POST" action="{{ route('membership.resend-verification') }}" style="margin-top:10px;text-align:center">
          @csrf
          <input type="hidden" name="return_to" value="{{ $returnTo }}">
          <input type="hidden" name="email" value="{{ $pendingEmail }}">
          <button class="linkish" type="submit">Kirim ulang kode</button>
        </form>
        <p class="fine">Belum masuk dalam 1 menit? Cek folder <b>Spam</b> dan tab <b>Promosi</b> di Gmail.</p>
      </section>
    </div>
  </dialog>
@endif

<script>
(function () {
  // Sisa waktu sebelum foto dihapus: satu baris teks, bukan jam besar.
  var sisa = document.querySelector('[data-end]');
  if (sisa) {
    var end = Date.parse(sisa.getAttribute('data-end'));
    var tick = function () {
      var s = Math.floor(Math.max(0, end - Date.now()) / 1000);
      var d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
      sisa.textContent = s <= 0 ? '(waktunya habis)'
        : '(sisa ' + (d ? d + ' hari ' + h + ' jam' : (h ? h + ' jam ' + m + ' menit' : m + ' menit')) + ')';
      if (s <= 0) { clearInterval(timer); setTimeout(function () { location.reload(); }, 1500); }
    };
    var timer = setInterval(tick, 30000);
    tick();
  }

  // Masih diunggah / belum terdaftar: lihat lagi sebentar lagi.
  var wait = document.querySelector('[data-autoreload]');
  @if ($state === 'pending')
    setTimeout(function () { location.reload(); }, 12000);
  @endif
  if (wait) setTimeout(function () { location.reload(); }, (+wait.getAttribute('data-autoreload') || 20) * 1000);

  // Pratinjau foto.
  var lb = document.getElementById('lb');
  if (lb && lb.showModal) {
    var items = JSON.parse(document.getElementById('lb-data').textContent);
    var stage = document.getElementById('lb-stage');
    var cur = 0;
    var show = function (i) {
      cur = (i + items.length) % items.length;
      var it = items[cur];
      var old = stage.querySelector('img,iframe');
      if (old) old.remove();
      var el;
      if (it.kind === 'video') {
        el = document.createElement('iframe');
        el.src = it.preview; el.allow = 'autoplay; fullscreen'; el.setAttribute('allowfullscreen', '');
      } else {
        el = document.createElement('img');
        el.src = it.large; el.alt = it.label; el.referrerPolicy = 'no-referrer';
      }
      stage.insertBefore(el, stage.firstChild);
      document.getElementById('lb-title').textContent = it.label + '  ·  ' + (cur + 1) + '/' + items.length;
      document.getElementById('lb-dl').href = it.download;
    };
    document.querySelectorAll('[data-ix]').forEach(function (b) {
      b.addEventListener('click', function () { show(+b.getAttribute('data-ix')); lb.showModal(); });
    });
    lb.querySelectorAll('[data-step]').forEach(function (b) {
      b.addEventListener('click', function () { show(cur + +b.getAttribute('data-step')); });
    });
    lb.querySelector('[data-close]').addEventListener('click', function () { lb.close(); });
    lb.addEventListener('close', function () { var f = stage.querySelector('iframe'); if (f) f.remove(); });
    lb.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') show(cur - 1);
      if (e.key === 'ArrowRight') show(cur + 1);
    });
    var x0 = null;
    stage.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    stage.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0; x0 = null;
      if (Math.abs(dx) > 50) show(cur + (dx < 0 ? 1 : -1));
    });
  }

  // Form member: daftar / masuk / verifikasi.
  var sheet = document.getElementById('sheet');
  if (sheet && sheet.showModal) {
    var setMode = function (mode) {
      sheet.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== mode; });
      sheet.querySelector('[data-tabs]').hidden = mode === 'verify';
      sheet.querySelectorAll('[data-tab]').forEach(function (t) { t.setAttribute('aria-selected', t.getAttribute('data-tab') === mode ? 'true' : 'false'); });
    };
    document.querySelectorAll('[data-sheet]').forEach(function (b) {
      b.addEventListener('click', function () { setMode(b.getAttribute('data-sheet')); sheet.showModal(); });
    });
    sheet.querySelectorAll('[data-tab]').forEach(function (t) {
      t.addEventListener('click', function () { setMode(t.getAttribute('data-tab')); });
    });
    sheet.querySelector('[data-close]').addEventListener('click', function () { sheet.close(); });
    sheet.addEventListener('click', function (e) { if (e.target === sheet) sheet.close(); });
    var start = sheet.getAttribute('data-mode');
    if (start) { setMode(start); sheet.showModal(); }
  }
})();
</script>
</body>
</html>
