<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Katalog Frame – Neo Photo Indonesia</title>
  <meta name="description" content="Lihat frame yang bisa kamu pilih di photobooth Neo Photo sebelum datang ke outlet."/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css"/>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
  <link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&family=Fredoka+One&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"/>
  <style>
    :root{--pink:#FF6BAE;--pink-dark:#E8458A;--pink-light:#FFD6EC;--pink-bg:#FFF0F7;--mint:#5DD9C4;--dark:#2D1B3D;--text:#4A3050;--muted:#9B7FAD;--border:#F5D0E8}
    *,*::before,*::after{box-sizing:border-box}
    html{scroll-behavior:smooth}
    body{margin:0;font-family:'Nunito',sans-serif;color:var(--text);background:#fff}
    a{text-decoration:none}
    .frames-nav{background:rgba(255,255,255,.94);box-shadow:0 2px 18px rgba(255,107,174,.1)}
    .frames-nav .nav-link{color:var(--text);font-size:14px;font-weight:800}
    .frames-nav .nav-link:hover,.frames-nav .nav-link.active{color:var(--pink-dark)}
    .brand-logo{width:205px;height:auto}
    .section-tag{display:inline-block;padding:6px 15px;border-radius:99px;background:var(--pink-light);color:var(--pink-dark);font-size:12px;font-weight:900;letter-spacing:.04em}
    .btn-neo{display:inline-flex;align-items:center;gap:9px;padding:12px 23px;border:0;border-radius:99px;background:linear-gradient(135deg,var(--pink),var(--pink-dark));box-shadow:0 5px 16px rgba(232,69,138,.25);color:#fff;font-size:14px;font-weight:900}
    .btn-neo:hover{color:#fff}
    .frames-hero{padding:64px 0 28px;background:linear-gradient(140deg,#FFF0F7 0%,#fff 60%,#E9FBF8 100%)}
    .frames-hero h1{margin:16px 0 10px;color:var(--dark);font-family:'Fredoka One',cursive;font-size:clamp(34px,5.5vw,58px);line-height:1.05}
    .frames-hero h1 span{color:var(--pink)}
    .frames-hero p{max-width:620px;color:var(--muted);font-size:17px;line-height:1.7;margin:0}
    .theme-chips{position:sticky;top:76px;z-index:5;display:flex;gap:8px;overflow-x:auto;padding:14px 0;background:#fff}
    .theme-chips a{flex:none;padding:8px 16px;border:1px solid var(--border);border-radius:99px;color:var(--text);font-size:14px;font-weight:800;white-space:nowrap}
    .theme-chips a:hover{border-color:var(--pink);color:var(--pink-dark)}
    .theme{padding:26px 0 18px;scroll-margin-top:140px}
    .theme h2{margin:0 0 16px;color:var(--dark);font-family:'Fredoka One',cursive;font-size:28px}
    .theme h2 small{color:var(--muted);font-family:'Nunito',sans-serif;font-size:15px;font-weight:800;margin-left:8px}
    .frame-card{position:relative;height:100%;padding:12px;border:1px solid var(--border);border-radius:18px;background:#fff;box-shadow:0 8px 22px rgba(45,27,61,.05)}
    .frame-pic{display:flex;align-items:center;justify-content:center;aspect-ratio:2/3;border-radius:12px;background:var(--pink-bg);overflow:hidden}
    .frame-pic img{width:100%;height:100%;object-fit:contain}
    .frame-name{margin:10px 2px 0;color:var(--dark);font-size:15px;font-weight:800;line-height:1.3}
    .badge-new{display:inline-block;margin-left:6px;padding:3px 9px;border-radius:99px;background:var(--pink-dark);color:#fff;font-size:11px;font-weight:900;letter-spacing:.06em;vertical-align:2px}
    .frames-empty{max-width:560px;margin:40px auto;padding:34px;border:1px dashed var(--border);border-radius:20px;text-align:center;color:var(--muted);font-weight:700}
    .frames-note{margin:30px 0 60px;padding:22px 24px;border-radius:18px;background:var(--pink-bg);color:var(--text);font-weight:700}
    .frames-footer{padding:26px 0;background:var(--dark);color:rgba(255,255,255,.75);font-size:14px;text-align:center}
  </style>
</head>
<body>
<nav class="navbar navbar-expand-lg sticky-top frames-nav">
  <div class="container">
    <a class="navbar-brand" href="{{ route('index') }}" aria-label="Neo Photo Indonesia — Beranda">
      <img class="brand-logo" src="{{ asset('assets/img/logoNeo.png') }}" alt="Neo Photo Indonesia"/>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#framesNav" aria-controls="framesNav" aria-expanded="false" aria-label="Buka navigasi">
      <i class="fa-solid fa-bars" style="color:var(--pink-dark)"></i>
    </button>
    <div class="collapse navbar-collapse" id="framesNav">
      <ul class="navbar-nav mx-auto gap-lg-3">
        <li class="nav-item"><a class="nav-link" href="{{ route('index') }}">Beranda</a></li>
        <li class="nav-item"><a class="nav-link active" href="{{ route('frames') }}">Katalog Frame</a></li>
        <li class="nav-item"><a class="nav-link" href="{{ route('about') }}">Tentang Kami</a></li>
      </ul>
      <a class="btn-neo mt-3 mt-lg-0" href="{{ route('index') }}#outlet"><i class="fa-solid fa-location-dot"></i>Temukan Outlet</a>
    </div>
  </div>
</nav>

<main>
  <section class="frames-hero">
    <div class="container">
      <span class="section-tag">KATALOG FRAME</span>
      <h1>Pilih frame favoritmu <span>sebelum datang</span></h1>
      @if ($count > 0)
        <p>{{ $count }} frame siap dipakai di booth. Label <b>BARU</b> = frame yang masuk dalam {{ $newDays }} hari terakhir. Daftar ini ikut berubah sendiri setiap ada frame baru.</p>
      @else
        <p>Lihat frame yang bisa kamu pilih di photobooth Neo Photo.</p>
      @endif
    </div>
  </section>

  <div class="container">
    @if ($themes === [])
      <div class="frames-empty">
        <i class="fa-regular fa-images fa-2x mb-3" style="color:var(--pink)"></i>
        <div>Katalog frame sedang diperbarui. Cek lagi sebentar ya, Kak!</div>
      </div>
    @else
      @if (count($themes) > 1)
        <nav class="theme-chips" aria-label="Tema frame">
          @foreach ($themes as $theme)
            <a href="#{{ $theme['slug'] }}">{{ $theme['name'] }}</a>
          @endforeach
        </nav>
      @endif

      @foreach ($themes as $theme)
        <section class="theme" id="{{ $theme['slug'] }}">
          <h2>{{ $theme['name'] }}<small>{{ count($theme['frames']) }} frame</small></h2>
          <div class="row g-3">
            @foreach ($theme['frames'] as $frame)
              <div class="col-6 col-md-4 col-lg-3">
                <div class="frame-card">
                  <div class="frame-pic">
                    <img src="{{ $frame['image'] }}" alt="Frame {{ $frame['name'] }}" loading="lazy" referrerpolicy="no-referrer"/>
                  </div>
                  <p class="frame-name">{{ $frame['name'] }}@if ($frame['new'])<span class="badge-new">BARU</span>@endif</p>
                </div>
              </div>
            @endforeach
          </div>
        </section>
      @endforeach
    @endif

    <div class="frames-note">
      <i class="fa-solid fa-circle-info me-2" style="color:var(--pink-dark)"></i>
      Frame dipilih langsung di layar booth setelah sesi foto. Area kosong di frame adalah tempat fotomu.
    </div>
  </div>
</main>

<footer class="frames-footer">
  © {{ date('Y') }} PT. Neo Photo Indonesia
</footer>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/js/bootstrap.bundle.min.js"></script>
</body>
</html>
