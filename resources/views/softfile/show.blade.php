@php
  /** @var \App\Models\SoftfileSession|null $row */
  $fmt = fn ($t) => $t->copy()->locale('id')->translatedFormat('l, j F Y · H.i').' WIB';
  $short = fn ($t) => $t->copy()->locale('id')->translatedFormat('j F Y');
  $months = max(1, (int) round($holdDays / 30));
  $holdLabel = $holdDays >= 60 ? $months.' bulan' : $holdDays.' hari';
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
  <meta name="theme-color" content="#FF6BAE"/>
  <title>Soft File Fotomu – Neo Photo</title>
  <meta name="description" content="Lihat dan download foto & video sesi photobooth Neo Photo kamu."/>
  <link rel="icon" href="{{ asset('favicon.ico') }}"/>
  <link rel="preconnect" href="https://lh3.googleusercontent.com"/>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Nunito:wght@600;700;800;900&family=Fredoka+One&display=swap" media="print" onload="this.media='all'"/>
  <style>
    :root{--pink:#FF6BAE;--pink-dark:#E8458A;--pink-light:#FFD6EC;--pink-bg:#FFF0F7;--mint:#5DD9C4;--mint-dark:#2FA593;--mint-light:#DDF8F3;--yellow:#FFD166;--purple:#C084FC;--dark:#2D1B3D;--text:#4A3050;--muted:#8A6E9C;--border:#F5D0E8;--radius:22px;--display:'Fredoka One','Nunito',system-ui,sans-serif}
    *,*::before,*::after{box-sizing:border-box}
    html{-webkit-text-size-adjust:100%}
    body{margin:0;font-family:'Nunito',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:var(--text);background:#FFF8FB;line-height:1.5}
    a{color:inherit;text-decoration:none}
    button{font:inherit;color:inherit;cursor:pointer}
    img{max-width:100%}
    .wrap{width:100%;max-width:1080px;margin:0 auto;padding:0 16px}
    .sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}

    /* Top bar */
    .top{position:relative;z-index:2;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 0}
    .top img{display:block;width:132px;height:auto}
    .pill{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:99px;background:#fff;border:1px solid var(--border);color:var(--pink-dark);font-size:12px;font-weight:900;letter-spacing:.06em;text-transform:uppercase}
    .pill i{width:7px;height:7px;border-radius:50%;background:var(--mint);box-shadow:0 0 0 3px var(--mint-light)}

    /* Hero */
    .hero{position:relative;overflow:hidden;padding-bottom:28px;background:linear-gradient(160deg,#FFE3F1 0%,#FFF4FA 45%,#E8FBF7 100%)}
    .hero::before,.hero::after{content:"";position:absolute;border-radius:50%;filter:blur(2px);opacity:.55;pointer-events:none}
    .hero::before{width:280px;height:280px;right:-90px;top:-70px;background:radial-gradient(circle at 30% 30%,#FFC7E2,transparent 70%)}
    .hero::after{width:220px;height:220px;left:-80px;bottom:-60px;background:radial-gradient(circle at 60% 40%,#C8F5EE,transparent 70%)}
    .hero .wrap{position:relative;z-index:1}
    .eyebrow{margin:6px 0 0;color:var(--muted);font-size:13px;font-weight:800;letter-spacing:.02em}
    .hero h1{margin:6px 0 8px;color:var(--dark);font-family:var(--display);font-weight:400;font-size:clamp(32px,8vw,54px);line-height:1.04;letter-spacing:.2px}
    .hero h1 span{background:linear-gradient(120deg,var(--pink),var(--pink-dark));-webkit-background-clip:text;background-clip:text;color:transparent}
    .lead{max-width:560px;margin:0;color:var(--text);font-size:16px;font-weight:700}

    .timer{max-width:640px;margin-top:20px;padding:18px;border-radius:var(--radius);background:rgba(255,255,255,.82);border:1px solid rgba(255,255,255,.9);box-shadow:0 18px 40px -22px rgba(232,69,138,.45);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px)}
    .timer-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px}
    .timer-head b{color:var(--dark);font-size:14px;font-weight:900}
    .chip{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:99px;font-size:12px;font-weight:900;white-space:nowrap}
    .chip-warn{background:#FFF1CC;color:#9A6A00}
    .chip-ok{background:var(--mint-light);color:var(--mint-dark)}
    .clock{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}
    .clock div{padding:10px 4px 8px;border-radius:16px;background:linear-gradient(180deg,#fff,#FFF3F9);border:1px solid var(--border);text-align:center}
    .clock strong{display:block;color:var(--dark);font-family:var(--display);font-weight:400;font-size:clamp(26px,8vw,38px);line-height:1;font-variant-numeric:tabular-nums}
    .clock span{display:block;margin-top:4px;color:var(--muted);font-size:11px;font-weight:900;letter-spacing:.08em;text-transform:uppercase}
    .bar{height:8px;margin-top:14px;border-radius:99px;background:var(--pink-bg);overflow:hidden}
    .bar i{display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,var(--yellow),var(--pink))}
    .until{margin:10px 0 0;color:var(--muted);font-size:13px;font-weight:700}
    .until b{color:var(--text)}
    .nudge{display:flex;align-items:center;gap:8px;margin-top:12px;padding:10px 12px;border-radius:14px;background:linear-gradient(135deg,#2D1B3D,#4B1F45);color:#fff;font-size:13px;font-weight:800}
    .nudge span{display:inline-grid;place-items:center;flex:none;width:22px;height:22px;border-radius:50%;background:var(--yellow);color:#4A3000;font-size:12px}
    .nudge b{margin-left:auto;color:var(--yellow)}
    .kept{display:flex;gap:14px;align-items:center}
    .kept svg{flex:none;width:46px;height:46px;padding:10px;border-radius:14px;background:var(--mint-light);color:var(--mint-dark)}
    .kept h2{margin:0;color:var(--dark);font-family:var(--display);font-weight:400;font-size:22px;line-height:1.15}
    .kept p{margin:2px 0 0;color:var(--muted);font-size:14px;font-weight:700}

    .actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:16px}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:12px 20px;border:0;border-radius:99px;font-size:15px;font-weight:900;line-height:1.1;text-align:center;transition:transform .15s ease,box-shadow .15s ease}
    .btn:active{transform:scale(.98)}
    .btn svg{flex:none;width:18px;height:18px}
    .btn-pink{background:linear-gradient(135deg,var(--pink),var(--pink-dark));color:#fff;box-shadow:0 10px 22px -10px rgba(232,69,138,.8)}
    .btn-white{background:#fff;color:var(--dark);border:1px solid var(--border)}
    .btn-mint{background:var(--mint);color:var(--dark)}
    .btn-ghost{background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.35)}
    .btn-block{width:100%}

    /* Member card */
    .member{position:relative;overflow:hidden;margin-top:30px;scroll-margin-top:16px;padding:24px 20px;border-radius:26px;background:linear-gradient(145deg,#3A1F4F 0%,#2D1B3D 55%,#4B1F45 100%);color:#F6E9FF;box-shadow:0 24px 50px -28px rgba(45,27,61,.9)}
    .member::before{content:"";position:absolute;right:-60px;top:-60px;width:220px;height:220px;border-radius:50%;background:radial-gradient(circle,rgba(255,107,174,.55),transparent 65%)}
    .member::after{content:"";position:absolute;left:-40px;bottom:-80px;width:200px;height:200px;border-radius:50%;background:radial-gradient(circle,rgba(93,217,196,.35),transparent 65%)}
    .member>*{position:relative;z-index:1}
    .member .badge{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:99px;background:linear-gradient(135deg,var(--yellow),#FFB347);color:#4A3000;font-size:11px;font-weight:900;letter-spacing:.1em}
    .member h2{margin:12px 0 6px;color:#fff;font-family:var(--display);font-weight:400;font-size:clamp(25px,6.5vw,34px);line-height:1.1}
    .member h2 em{font-style:normal;color:var(--yellow)}
    .member>p{margin:0;color:#E5D3F2;font-size:15px;font-weight:700}
    .perks{display:grid;gap:10px;margin:16px 0 18px;padding:0;list-style:none}
    .perks li{display:flex;gap:10px;align-items:flex-start;font-size:14px;font-weight:800;color:#fff}
    .perks svg{flex:none;width:22px;height:22px;padding:4px;border-radius:8px;background:rgba(93,217,196,.2);color:var(--mint)}
    .member .row{display:grid;gap:10px}
    .member small{display:block;margin-top:12px;color:#CDB6DD;font-size:12px;font-weight:700;text-align:center}

    /* Gallery */
    .section{margin-top:30px}
    .section-head{display:flex;align-items:baseline;justify-content:space-between;gap:10px;margin-bottom:12px}
    .section h3{margin:0;color:var(--dark);font-family:var(--display);font-weight:400;font-size:22px}
    .section-head span{color:var(--muted);font-size:13px;font-weight:800}
    .grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}
    .grid-main{grid-template-columns:1fr}
    @media (min-width:640px){.grid{grid-template-columns:repeat(3,1fr)}.grid-main{grid-template-columns:repeat(2,1fr)}}
    @media (min-width:960px){.grid{grid-template-columns:repeat(4,1fr)}.grid-main{grid-template-columns:repeat(3,1fr)}}
    .tile{position:relative;border-radius:18px;background:#fff;border:1px solid var(--border);overflow:hidden;box-shadow:0 10px 24px -20px rgba(45,27,61,.6)}
    .tile .open{display:block;width:100%;padding:0;border:0;background:var(--pink-bg)}
    .tile .pic{position:relative;aspect-ratio:3/4;overflow:hidden}
    .grid-main .tile .pic{aspect-ratio:4/5}
    .tile img{display:block;width:100%;height:100%;object-fit:cover;transition:transform .35s ease}
    .grid-main .tile img{object-fit:contain;padding:10px}
    .tile:hover img{transform:scale(1.03)}
    .tile .play{position:absolute;inset:0;display:grid;place-items:center;background:linear-gradient(180deg,transparent 40%,rgba(45,27,61,.35))}
    .tile .play svg{width:56px;height:56px;padding:16px;border-radius:50%;background:rgba(255,255,255,.92);color:var(--pink-dark);box-shadow:0 8px 20px rgba(0,0,0,.2)}
    .tile .tag{position:absolute;left:10px;top:10px;padding:3px 9px;border-radius:99px;background:var(--pink-dark);color:#fff;font-size:11px;font-weight:900;letter-spacing:.04em}
    .tile .meta{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 10px 10px 14px}
    .tile .meta b{overflow:hidden;color:var(--dark);font-size:14px;font-weight:900;white-space:nowrap;text-overflow:ellipsis}
    .dl{display:inline-grid;place-items:center;flex:none;width:38px;height:38px;border-radius:12px;background:var(--pink-bg);color:var(--pink-dark)}
    .dl svg{width:18px;height:18px}
    .dl:hover{background:var(--pink-light)}

    .notice{display:flex;gap:14px;align-items:center;margin-top:26px;padding:20px;border-radius:var(--radius);background:#fff;border:1px dashed var(--pink-light)}
    .notice h3{margin:0;color:var(--dark);font-size:16px;font-weight:900}
    .notice p{margin:2px 0 0;color:var(--muted);font-size:14px;font-weight:700}
    .spin{flex:none;width:34px;height:34px;border:4px solid var(--pink-light);border-top-color:var(--pink);border-radius:50%;animation:spin 1s linear infinite}
    @keyframes spin{to{transform:rotate(360deg)}}
    .tips{display:grid;gap:10px;margin-top:26px;padding:18px 20px;border-radius:var(--radius);background:var(--pink-bg);font-size:14px;font-weight:700}
    .tips b{color:var(--dark)}
    .foot{margin-top:34px;padding:26px 0 40px;border-top:1px solid var(--border);color:var(--muted);font-size:13px;font-weight:700;text-align:center}
    .foot a{color:var(--pink-dark);font-weight:900}
    .foot nav{display:flex;justify-content:center;gap:18px;margin-bottom:8px}

    .toast{position:fixed;left:50%;bottom:20px;z-index:30;display:flex;gap:10px;align-items:center;width:calc(100% - 32px);max-width:440px;padding:14px 16px;border-radius:18px;background:var(--dark);color:#fff;font-size:14px;font-weight:800;box-shadow:0 18px 40px rgba(0,0,0,.25);transform:translateX(-50%);animation:toast .4s ease}
    .toast svg{flex:none;width:22px;height:22px;color:var(--mint)}
    @keyframes toast{from{opacity:0;transform:translate(-50%,16px)}}

    /* Big state (pending / gone) */
    .state{margin-top:20px;padding:26px 20px;border-radius:var(--radius);background:rgba(255,255,255,.85);border:1px solid #fff;text-align:center;box-shadow:0 18px 40px -24px rgba(232,69,138,.45)}
    .state .icon{display:inline-grid;place-items:center;width:64px;height:64px;margin-bottom:10px;border-radius:20px;background:var(--pink-bg);color:var(--pink-dark)}
    .state .icon svg{width:30px;height:30px}
    .state p{margin:0 auto;max-width:440px;color:var(--text);font-weight:700}

    /* Lightbox */
    dialog{padding:0;border:0}
    dialog::backdrop{background:rgba(24,12,32,.88)}
    .lb{width:100vw;max-width:100vw;height:100%;max-height:100%;margin:0;background:transparent;color:#fff}
    .lb[open]{display:flex;flex-direction:column}
    .lb-top{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:14px 16px}
    .lb-top b{overflow:hidden;font-size:15px;font-weight:900;white-space:nowrap;text-overflow:ellipsis}
    .lb-x{display:grid;place-items:center;width:42px;height:42px;border:0;border-radius:50%;background:rgba(255,255,255,.14);color:#fff}
    .lb-x svg{width:20px;height:20px}
    .lb-stage{position:relative;flex:1;display:flex;align-items:center;justify-content:center;min-height:0;padding:0 12px}
    .lb-stage img{max-width:100%;max-height:100%;border-radius:10px;object-fit:contain}
    .lb-stage iframe{width:100%;max-width:820px;height:min(70vh,560px);border:0;border-radius:12px;background:#000}
    .lb-nav{position:absolute;top:50%;display:grid;place-items:center;width:44px;height:44px;border:0;border-radius:50%;background:rgba(255,255,255,.16);color:#fff;transform:translateY(-50%)}
    .lb-nav svg{width:22px;height:22px}
    .lb-prev{left:10px}.lb-next{right:10px}
    .lb-bottom{display:flex;justify-content:center;padding:16px 16px calc(16px + env(safe-area-inset-bottom))}

    /* Member sheet */
    .sheet{width:100%;max-width:460px;max-height:92vh;margin:auto auto 0;border-radius:26px 26px 0 0;background:#fff;color:var(--text);box-shadow:0 -10px 40px rgba(0,0,0,.2)}
    @media (min-width:640px){.sheet{margin:auto;border-radius:26px}}
    .sheet::backdrop{background:rgba(24,12,32,.55)}
    .sheet-in{padding:22px 20px calc(22px + env(safe-area-inset-bottom))}
    .sheet-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:6px}
    .sheet h2{margin:0;color:var(--dark);font-family:var(--display);font-weight:400;font-size:26px;line-height:1.1}
    .sheet .x{display:grid;place-items:center;flex:none;width:38px;height:38px;border:0;border-radius:50%;background:var(--pink-bg);color:var(--pink-dark)}
    .sheet .x svg{width:18px;height:18px}
    .sheet .sub{margin:0 0 16px;color:var(--muted);font-size:14px;font-weight:700}
    .tabs{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:16px;padding:5px;border-radius:99px;background:var(--pink-bg)}
    .tabs button{padding:10px;border:0;border-radius:99px;background:transparent;color:var(--muted);font-size:14px;font-weight:900}
    .tabs button[aria-selected="true"]{background:#fff;color:var(--pink-dark);box-shadow:0 4px 12px -6px rgba(232,69,138,.6)}
    .field{margin-bottom:12px}
    .field label{display:block;margin-bottom:5px;color:var(--dark);font-size:13px;font-weight:900}
    .field input{width:100%;min-height:48px;padding:12px 14px;border:1.5px solid var(--border);border-radius:14px;background:#fff;color:var(--dark);font:inherit;font-size:16px;font-weight:700;outline:none}
    .field input:focus{border-color:var(--pink);box-shadow:0 0 0 4px var(--pink-bg)}
    .field .err{margin-top:4px;color:#D2345F;font-size:12px;font-weight:800}
    .alert{margin-bottom:12px;padding:10px 12px;border-radius:12px;font-size:13px;font-weight:800}
    .alert-bad{background:#FFE7EE;color:#B0244F}
    .alert-info{background:var(--mint-light);color:#1E6F63}
    .linkish{border:0;background:none;color:var(--pink-dark);font-weight:900;text-decoration:underline;padding:0}
    .fine{margin:10px 0 0;color:var(--muted);font-size:12px;font-weight:700;text-align:center}
    @media (prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}
  </style>
</head>
<body>

<header class="hero">
  <div class="wrap">
    <div class="top">
      <a href="{{ route('index') }}" aria-label="Neo Photo"><img src="{{ asset('assets/img/logoNeo.png') }}" alt="Neo Photo Indonesia" width="132" height="20"/></a>
      <span class="pill"><i></i> Soft file</span>
    </div>

    @if ($state === 'pending')
      <h1>Fotomu lagi <span>disiapkan</span></h1>
      <p class="lead">Booth baru saja mengirim fotomu. Halaman ini terbuka sendiri begitu siap.</p>
      <div class="state">
        <div class="spin" style="margin:0 auto 12px"></div>
        <p>Biasanya cuma beberapa detik. Kalau lebih dari 10 menit belum muncul, tunjukkan kode <b>{{ $code }}</b> ke kru outlet ya.</p>
      </div>
    @elseif ($state === 'gone')
      <p class="eyebrow">Sesi {{ $short($sessionAt) }}@if ($row->outlet) · {{ $row->outlet }}@endif</p>
      <h1>Sesi ini <span>sudah dihapus</span></h1>
      <p class="lead">Soft file disimpan {{ $days }} hari setelah sesi foto, lalu dihapus otomatis.</p>
      <div class="state">
        <div class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/></svg></div>
        <p>Dihapus {{ $short($row->deleted_at ?? $row->keepUntil()) }}. Hasil cetakmu tetap aman di tangan. Next time, daftar member biar fotomu tersimpan sampai {{ $holdLabel }}.</p>
      </div>
    @else
      <p class="eyebrow">Sesi {{ $fmt($sessionAt) }}@if ($row->outlet) · {{ $row->outlet }}@endif</p>
      <h1>Fotomu udah <span>siap, Kak!</span></h1>
      <p class="lead">Lihat, putar, dan download semua foto &amp; video sesi kamu di sini.</p>

      <div class="timer" aria-live="polite">
        @if ($held)
          <div class="kept">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l7 4v6c0 5-3.5 8.5-7 10-3.5-1.5-7-5-7-10V6z"/><path d="M8.5 12l2.5 2.5 4.5-5"/></svg>
            <div>
              <h2>Tersimpan sampai {{ $short($end) }}</h2>
              <p>Disimpan lewat akun member{{ $row->member ? ' '.$row->member->name : '' }}. Kamu bisa buka link ini kapan aja.</p>
            </div>
          </div>
        @else
          @php($total = max(1, $days * 86400))
          @php($left = max(0, now()->diffInSeconds($end, false)))
          <div class="timer-head">
            <b>Dihapus otomatis dalam</b>
            <span class="chip chip-warn">Gratis {{ $days }} hari</span>
          </div>
          <div class="clock" data-end="{{ $end->toIso8601String() }}">
            <div><strong data-u="d">--</strong><span>Hari</span></div>
            <div><strong data-u="h">--</strong><span>Jam</span></div>
            <div><strong data-u="m">--</strong><span>Menit</span></div>
            <div><strong data-u="s">--</strong><span>Detik</span></div>
          </div>
          <div class="bar" role="progressbar" aria-label="Sisa waktu penyimpanan" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) round(100 * $left / $total) }}"><i data-total="{{ $total }}" style="width:{{ min(100, round(100 * $left / $total, 1)) }}%"></i></div>
          <p class="until">Tersimpan sampai <b>{{ $fmt($end) }}</b></p>
          <a class="nudge" href="#member"><span>★</span> Mau aman sampai {{ $holdLabel }}? Simpan pakai akun member <b>→</b></a>
        @endif
      </div>

      <div class="actions">
        @if ($hasFiles)
          <a class="btn btn-pink" href="#galeri"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="9" cy="9" r="2"/><path d="M21 15l-5-5L5 21"/></svg> Lihat {{ count($all) }} file</a>
        @endif
        <a class="btn btn-white" href="{{ $driveUrl }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg> Download semua</a>
      </div>
    @endif
  </div>
</header>

<main class="wrap">
  @if ($state === 'ready')
    <div id="galeri"></div>
    @if (! $hasFiles)
      <div class="notice" data-autoreload="20">
        @if (($files['ok'] ?? false) === true)
          <div class="spin"></div>
          <div>
            <h3>Foto &amp; video masih di-upload dari booth</h3>
            <p>Halaman ini refresh sendiri. Video biasanya muncul 1–3 menit setelah foto.</p>
          </div>
        @else
          <div class="spin"></div>
          <div>
            <h3>Pratinjau belum bisa dimuat</h3>
            <p>Coba lagi sebentar, atau buka langsung lewat tombol <b>Download semua</b>.</p>
          </div>
        @endif
      </div>
    @else
      @foreach ([['Foto cetak', $mainFiles, 'grid grid-main'], ['Video', $videos, 'grid'], ['Foto individu', $individual, 'grid']] as [$title, $list, $cls])
        @continue($list === [])
        <section class="section" aria-label="{{ $title }}">
          <div class="section-head"><h3>{{ $title }}</h3><span>{{ count($list) }} file</span></div>
          <div class="{{ $cls }}">
            @foreach ($list as $f)
              <figure class="tile" style="margin:0">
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
                <figcaption class="meta">
                  <b>{{ $f['label'] }}</b>
                  <a class="dl" href="{{ $f['download'] }}" target="_blank" rel="noopener" aria-label="Download {{ $f['label'] }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg></a>
                </figcaption>
              </figure>
            @endforeach
          </div>
        </section>
      @endforeach

      <div class="tips">
        <div><b>Download di HP:</b> buka foto, ketuk <b>Download</b>. Di iPhone, tekan lama fotonya lalu pilih <b>Simpan ke Foto</b>.</div>
        <div><b>Sekaligus semua:</b> tombol <b>Download semua</b> membuka folder Google Drive, lalu pilih <b>Download</b> untuk satu file ZIP.</div>
      </div>
    @endif
  @endif

  @if ($state === 'ready' && ! $held || $state === 'gone' && ! $member)
    <section class="member" id="member" aria-labelledby="member-title">
      <span class="badge">★ MEMBER NEO PHOTO</span>
      @if ($state === 'ready')
        <h2 id="member-title">Simpan sesi ini sampai <em>{{ $holdLabel }}</em></h2>
        <p>Cukup {{ $days }} hari buat non-member. Jadi member, fotomu aman lebih lama.</p>
      @else
        <h2 id="member-title">Biar sesi berikutnya aman <em>{{ $holdLabel }}</em></h2>
        <p>Member bisa simpan soft file jauh lebih lama dari {{ $days }} hari.</p>
      @endif
      <ul class="perks">
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg> Foto &amp; video tersimpan {{ $holdLabel }}, bukan cuma {{ $days }} hari</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg> Semua sesimu kumpul di satu akun</li>
        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg> Info promo &amp; benefit member lebih dulu</li>
      </ul>
      @if ($member && $state === 'ready')
        <form method="POST" action="{{ route('softfile.keep', $code) }}">
          @csrf
          <button class="btn btn-mint btn-block" type="submit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg> Simpan {{ $holdLabel }} ke akun {{ \Illuminate\Support\Str::of($member->name)->words(2, '') }}</button>
        </form>
      @elseif (! $member)
        <div class="row">
          <button class="btn btn-mint btn-block" type="button" data-sheet="register">Daftar member pakai email &amp; no. HP</button>
          <button class="btn btn-ghost btn-block" type="button" data-sheet="login">Sudah member? Masuk</button>
        </div>
        @if ($state === 'ready')
          <small>Setelah daftar atau masuk, sesi ini langsung tersimpan otomatis.</small>
        @endif
      @endif
    </section>
  @endif

  <footer class="foot">
    <nav><a href="{{ route('index') }}">Neo Photo</a><a href="{{ route('frames') }}">Katalog frame</a></nav>
    © {{ date('Y') }} Neo Photo Indonesia · Kode sesi {{ $code }}
  </footer>
</main>

@if (session('softfileStatus') === 'held' && $held)
  <div class="toast" role="status"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg> Sip! Sesi ini tersimpan sampai {{ $short($end) }}.</div>
@elseif (session('status'))
  <div class="toast" role="status"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg> {{ session('status') }}</div>
@endif

@if ($state === 'ready' && $hasFiles)
  <dialog class="lb" id="lb" aria-label="Pratinjau">
    <div class="lb-top">
      <b id="lb-title"></b>
      <button class="lb-x" type="button" data-close aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
    </div>
    <div class="lb-stage" id="lb-stage">
      <button class="lb-nav lb-prev" type="button" data-step="-1" aria-label="Sebelumnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
      <button class="lb-nav lb-next" type="button" data-step="1" aria-label="Berikutnya"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg></button>
    </div>
    <div class="lb-bottom"><a class="btn btn-pink" id="lb-dl" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg> Download</a></div>
  </dialog>
  <script type="application/json" id="lb-data">@json($lbData)</script>
@endif

@if (! $member && $state !== 'pending')
  <dialog class="sheet" id="sheet" aria-labelledby="sheet-title" data-mode="{{ $sheetMode }}">
    <div class="sheet-in">
      <div class="sheet-head">
        <h2 id="sheet-title">Member Neo Photo</h2>
        <button class="x" type="button" data-close aria-label="Tutup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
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
        <form method="POST" action="{{ route('membership.register') }}">
          @csrf
          <input type="hidden" name="return_to" value="{{ $returnTo }}">
          <div class="field">
            <label for="r-name">Nama</label>
            <input id="r-name" name="name" value="{{ old('name') }}" autocomplete="name" required>
            @error('name', 'membershipRegistration')<div class="err">{{ $message }}</div>@enderror
          </div>
          <div class="field">
            <label for="r-phone">No. HP / WhatsApp</label>
            <input id="r-phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" autocomplete="tel" placeholder="08xxxxxxxxxx" required>
            @error('phone', 'membershipRegistration')<div class="err">{{ $message }}</div>@enderror
          </div>
          <div class="field">
            <label for="r-email">Email</label>
            <input id="r-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" placeholder="nama@email.com" required>
            @error('email', 'membershipRegistration')<div class="err">{{ $message }}</div>@enderror
          </div>
          <div class="field">
            <label for="r-pass">Password</label>
            <input id="r-pass" name="password" type="password" minlength="8" autocomplete="new-password" required>
            @error('password', 'membershipRegistration')<div class="err">{{ $message }}</div>@enderror
          </div>
          <button class="btn btn-pink btn-block" type="submit">Daftar &amp; kirim kode ke email</button>
          <p class="fine">Kode 6 digit dikirim ke email untuk verifikasi.</p>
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
            <input id="l-id" name="email" value="{{ old('email') }}" autocomplete="username" required>
          </div>
          <div class="field">
            <label for="l-pass">Password</label>
            <input id="l-pass" name="password" type="password" autocomplete="current-password" required>
          </div>
          <button class="btn btn-pink btn-block" type="submit">Masuk @if ($state === 'ready')&amp; simpan sesi @endif</button>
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
            <input id="v-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required style="letter-spacing:.4em;text-align:center;font-size:22px">
            @error('code', 'membershipVerification')<div class="err">{{ $message }}</div>@enderror
          </div>
          <button class="btn btn-pink btn-block" type="submit">Verifikasi @if ($state === 'ready')&amp; simpan sesi @endif</button>
        </form>
        <form method="POST" action="{{ route('membership.resend-verification') }}" style="margin-top:10px;text-align:center">
          @csrf
          <input type="hidden" name="return_to" value="{{ $returnTo }}">
          <input type="hidden" name="email" value="{{ $pendingEmail }}">
          <button class="linkish" type="submit">Kirim ulang kode</button>
        </form>
      </section>
    </div>
  </dialog>
@endif

<script>
(function () {
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };

  // Countdown until the photos are removed.
  var clock = document.querySelector('.clock[data-end]');
  if (clock) {
    var end = Date.parse(clock.getAttribute('data-end'));
    var bar = document.querySelector('.bar i');
    var total = bar ? +bar.getAttribute('data-total') * 1000 : 0;
    var units = {};
    clock.querySelectorAll('[data-u]').forEach(function (el) { units[el.getAttribute('data-u')] = el; });
    var tick = function () {
      var left = Math.max(0, end - Date.now());
      var s = Math.floor(left / 1000);
      units.d.textContent = pad(Math.floor(s / 86400));
      units.h.textContent = pad(Math.floor(s % 86400 / 3600));
      units.m.textContent = pad(Math.floor(s % 3600 / 60));
      units.s.textContent = pad(s % 60);
      if (bar && total) bar.style.width = Math.min(100, 100 * left / total).toFixed(2) + '%';
      if (left <= 0) { clearInterval(timer); setTimeout(function () { location.reload(); }, 1500); }
    };
    var timer = setInterval(tick, 1000);
    tick();
  }

  // Still uploading / not registered yet: look again shortly.
  var wait = document.querySelector('[data-autoreload]');
  @if ($state === 'pending')
    setTimeout(function () { location.reload(); }, 12000);
  @endif
  if (wait) setTimeout(function () { location.reload(); }, (+wait.getAttribute('data-autoreload') || 20) * 1000);

  // Lightbox.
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

  // Member sheet: register / login / verify.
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
