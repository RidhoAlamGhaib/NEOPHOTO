<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>Masuk – Neo Photo</title>
    <link rel="icon" href="{{ asset('assets/dashboard/assets/images/favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Unbounded:wght@600;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *{box-sizing:border-box;margin:0}
        body{font-family:'Plus Jakarta Sans',system-ui,sans-serif;color:#2D1B3D;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:30px;
            background:repeating-conic-gradient(from 0deg at 50% 50%,#FFF0F7 0deg 8deg,#FFE1EF 8deg 16deg)}
        .print{display:flex;width:100%;max-width:820px;background:#fff;border-radius:22px;overflow:hidden;box-shadow:0 30px 80px rgba(150,20,80,.18)}
        .film{position:relative;flex:none;width:210px;padding:22px 18px;background:#2D1B3D;display:flex;flex-direction:column;gap:12px}
        .film:before,.film:after{content:"";position:absolute;top:0;bottom:0;width:8px;opacity:.25;background:repeating-linear-gradient(#2D1B3D 0 8px,#fff 8px 16px)}
        .film:before{left:4px}.film:after{right:4px}
        .film i{display:block;height:120px;border-radius:8px;background:linear-gradient(135deg,#FFD6EC,#FF9CCB)}
        .film i:nth-child(2){background:linear-gradient(135deg,#C9F2E7,#86D9C3)}
        .film i:nth-child(3){background:linear-gradient(135deg,#FFE7B8,#FFC56B)}
        .film b{color:#fff;font-family:Unbounded,sans-serif;font-weight:800;font-size:13px;letter-spacing:1px;text-align:center;opacity:.9}
        .body{flex:1;padding:44px 48px}
        .logo{width:200px;max-width:100%;height:auto}
        .hi{font-family:Unbounded,sans-serif;font-weight:800;letter-spacing:-.5px;font-size:25px;color:#E8458A;margin:22px 0 4px}
        .sub{color:#7A608C;margin-bottom:26px}
        .f-group{margin-bottom:16px}
        .f-group label{display:block;font-weight:800;font-size:13px;margin-bottom:6px;text-transform:uppercase;letter-spacing:.6px;color:#7A608C}
        .f-group input{width:100%;height:50px;border:0;border-bottom:2px solid #F2DCEB;border-radius:0;padding:0 4px;background:transparent;
            font:600 16px 'Plus Jakarta Sans',system-ui,sans-serif;color:#2D1B3D;outline:0}
        .f-group input:focus{border-color:#E8458A}
        .f-group input::placeholder{color:#B9A6C6;font-weight:500}
        .pw{position:relative}.pw input{padding-right:64px}
        .eye{position:absolute;right:0;top:9px;border:0;background:none;padding:6px 4px;font:800 13px 'Plus Jakarta Sans',sans-serif;color:#E8458A;cursor:pointer}
        .err{color:#B3203F;font-size:14px;font-weight:700;margin:4px 0 16px}
        .btn{margin-top:8px;width:100%;height:54px;border:0;border-radius:16px;background:#E8458A;color:#fff;cursor:pointer;
            font:800 15px 'Plus Jakarta Sans',sans-serif;letter-spacing:1px;box-shadow:0 8px 0 #B92E6A;transition:transform .08s,box-shadow .08s}
        .btn:active{transform:translateY(6px);box-shadow:0 2px 0 #B92E6A}
        .btn[disabled]{opacity:.7;cursor:wait}
        .help{color:#9B7FAD;font-size:13px;margin-top:22px;text-align:center}
        @media (max-width:700px){body{padding:16px}.film{display:none}.body{padding:32px 26px}}
    </style>
    @livewireStyles
    @livewireScripts
</head>
<body>
    @livewire('login.⚡index')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</body>
</html>
