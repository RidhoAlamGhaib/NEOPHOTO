<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Katalog Frame – Neo Photo Indonesia</title>
  <meta name="description" content="Lihat frame yang bisa kamu pilih di photobooth Neo Photo sebelum datang ke outlet."/>
  {{-- Light on purpose (opened from a QR on mobile data): no CSS/JS framework, no icon font;
       the web fonts load without holding the page, the frame pictures come from Google. --}}
  <link rel="preconnect" href="https://lh3.googleusercontent.com"/>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito:wght@600;800;900&family=Fredoka+One&display=swap" media="print" onload="this.media='all'"/>
  <style>
    :root{--pink:#FF6BAE;--pink-dark:#E8458A;--pink-light:#FFD6EC;--pink-bg:#FFF0F7;--dark:#2D1B3D;--text:#4A3050;--muted:#8A6E9C;--border:#F5D0E8}
    *,*::before,*::after{box-sizing:border-box}
    body{margin:0;font-family:'Nunito',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:var(--text);background:#fff}
    a{color:inherit;text-decoration:none}
    .wrap{max-width:1200px;margin:0 auto;padding:0 16px}
    .nav{position:sticky;top:0;z-index:10;background:rgba(255,255,255,.96);box-shadow:0 2px 18px rgba(255,107,174,.1)}
    .nav .wrap{display:flex;align-items:center;gap:16px;min-height:64px}
    .nav img{width:160px;height:auto;display:block}
    .nav-links{display:flex;gap:18px;margin-left:auto;font-size:14px;font-weight:800}
    .nav-links a:hover,.nav-links .on{color:var(--pink-dark)}
    .btn-neo{display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:99px;background:linear-gradient(135deg,var(--pink),var(--pink-dark));color:#fff;font-size:14px;font-weight:900}
    .btn-neo svg{width:16px;height:16px}
    @media (max-width:640px){.nav-links .hide-sm{display:none}.nav .btn-neo{display:none}.nav img{width:140px}}
    .hero{padding:40px 0 22px;background:linear-gradient(140deg,#FFF0F7 0%,#fff 60%,#E9FBF8 100%)}
    .tag{display:inline-block;padding:6px 14px;border-radius:99px;background:var(--pink-light);color:var(--pink-dark);font-size:12px;font-weight:900;letter-spacing:.04em}
    .hero h1{margin:14px 0 8px;color:var(--dark);font-family:'Fredoka One','Nunito',system-ui,sans-serif;font-size:clamp(30px,5.5vw,56px);line-height:1.05}
    .hero h1 span{color:var(--pink)}
    .hero p{max-width:620px;margin:0;color:var(--muted);font-size:16px;line-height:1.65}
    .chips{position:sticky;top:64px;z-index:5;display:flex;gap:8px;overflow-x:auto;padding:12px 0;background:#fff}
    .chips a{flex:none;padding:7px 14px;border:1px solid var(--border);border-radius:99px;font-size:13px;font-weight:800;white-space:nowrap}
    .chips a:hover{border-color:var(--pink);color:var(--pink-dark)}
    .pack{padding-top:18px;scroll-margin-top:120px}
    .pack h2{margin:0;color:var(--dark);font-family:'Fredoka One','Nunito',system-ui,sans-serif;font-size:24px;line-height:1.2}
    .pack h2 small{margin-left:6px;color:var(--muted);font-family:'Nunito',system-ui,sans-serif;font-size:14px;font-weight:800}
    .grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;padding-top:12px}
    @media (min-width:768px){.grid{grid-template-columns:repeat(3,1fr);gap:16px}}
    @media (min-width:992px){.grid{grid-template-columns:repeat(4,1fr)}}
    .card{padding:10px;border:1px solid var(--border);border-radius:16px;background:#fff}
    .pic{aspect-ratio:2/3;border-radius:10px;background:var(--pink-bg);overflow:hidden}
    .pic img{display:block;width:100%;height:100%;object-fit:contain}
    .name{margin:8px 2px 0;color:var(--dark);font-size:14px;font-weight:800;line-height:1.3}
    .badge-new{display:inline-block;margin-left:6px;padding:2px 8px;border-radius:99px;background:var(--pink-dark);color:#fff;font-size:11px;font-weight:900;letter-spacing:.06em;vertical-align:1px}
    .empty{max-width:560px;margin:36px auto;padding:30px;border:1px dashed var(--border);border-radius:20px;text-align:center;color:var(--muted);font-weight:800}
    .note{display:flex;gap:10px;align-items:flex-start;margin:26px 0 48px;padding:18px 20px;border-radius:16px;background:var(--pink-bg);font-weight:700;line-height:1.5}
    .note svg{flex:none;width:20px;height:20px;margin-top:2px;color:var(--pink-dark)}
    .foot{padding:22px 0;background:var(--dark);color:rgba(255,255,255,.75);font-size:14px;text-align:center}
  </style>
</head>
<body>
<header class="nav">
  <div class="wrap">
    <a href="{{ route('index') }}" aria-label="Neo Photo Indonesia — Beranda">
      <img src="{{ asset('assets/img/logoNeo.png') }}" width="160" height="24" alt="Neo Photo Indonesia"/>
    </a>
    <nav class="nav-links" aria-label="Navigasi">
      <a class="hide-sm" href="{{ route('index') }}">Beranda</a>
      <a class="on" href="{{ route('frames') }}">Katalog Frame</a>
      <a class="hide-sm" href="{{ route('about') }}">Tentang Kami</a>
    </nav>
    <a class="btn-neo" href="{{ route('index') }}#outlet">
      <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.2 7 13 7 13s7-7.8 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
      Temukan Outlet
    </a>
  </div>
</header>

<main>
  <section class="hero">
    <div class="wrap">
      <span class="tag">KATALOG FRAME</span>
      <h1>Pilih frame favoritmu <span>sebelum datang</span></h1>
      @if ($count > 0)
        <p>{{ $count }} frame siap dipakai di booth, dikelompokkan per paket. Label <b>BARU</b> = frame yang masuk dalam {{ $newDays }} hari terakhir. Daftar ini ikut berubah sendiri setiap ada frame baru.</p>
      @else
        <p>Lihat frame yang bisa kamu pilih di photobooth Neo Photo.</p>
      @endif
    </div>
  </section>

  <div class="wrap">
    @if ($sections === [])
      <div class="empty">Katalog frame sedang diperbarui. Cek lagi sebentar ya, Kak!</div>
    @else
      @if (count($sections) > 1)
        <nav class="chips" aria-label="Paket">
          @foreach ($sections as $section)
            <a href="#{{ $section['slug'] }}">{{ $section['title'] }}</a>
          @endforeach
        </nav>
      @endif
      @php($shown = 0)
      @foreach ($sections as $section)
        <section class="pack" id="{{ $section['slug'] }}">
          <h2>{{ $section['title'] }} <small>{{ count($section['frames']) }} frame</small></h2>
          <div class="grid">
            @foreach ($section['frames'] as $frame)
              <div class="card">
                <div class="pic">
                  <img src="{{ $frame['image'] }}" srcset="{{ $frame['srcset'] }}"
                       sizes="(min-width: 992px) 280px, (min-width: 768px) 33vw, 50vw"
                       width="360" height="540" alt="Frame {{ $frame['name'] }}"
                       @if ($shown++ < 4) loading="eager" fetchpriority="high" @else loading="lazy" @endif
                       decoding="async" referrerpolicy="no-referrer"
                       onerror="this.onerror=null;this.removeAttribute('srcset');this.src='{{ $frame['fallback'] }}'"/>
                </div>
                <p class="name">{{ $frame['name'] }}@if ($frame['new'])<span class="badge-new">BARU</span>@endif</p>
              </div>
            @endforeach
          </div>
        </section>
      @endforeach
    @endif

    <div class="note">
      <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-6h2v6Zm0-8h-2V7h2v2Z"/></svg>
      <span>Frame dipilih langsung di layar booth setelah sesi foto. Area kosong di frame adalah tempat fotomu.</span>
    </div>
  </div>
</main>

<footer class="foot">© {{ date('Y') }} PT. Neo Photo Indonesia</footer>
</body>
</html>
