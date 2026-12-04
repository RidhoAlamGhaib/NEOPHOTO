<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <meta name="robots" content="noindex"/>
  <title>Cek Katalog Frame – Neo Photo</title>
  <style>
    body{margin:0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#2D1B3D;background:#FFF0F7}
    .box{max-width:760px;margin:32px auto;padding:28px;border-radius:20px;background:#fff;box-shadow:0 8px 26px rgba(45,27,61,.08)}
    h1{margin:0 0 6px;font-size:26px}
    .sub{margin:0 0 22px;color:#7A608C}
    .verdict{padding:16px 18px;border-radius:14px;font-weight:700;line-height:1.5}
    .ok{background:#E3F7EF;color:#1D5E45}
    .bad{background:#FDE7EC;color:#8E1F3C}
    table{width:100%;margin-top:22px;border-collapse:collapse;font-size:15px}
    td{padding:10px 8px;border-top:1px solid #F5D0E8;vertical-align:top}
    td:first-child{width:42%;color:#7A608C;font-weight:700}
    code{font-size:14px;word-break:break-all}
    .actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}
    .actions a{padding:10px 16px;border-radius:99px;background:#E8458A;color:#fff;font-weight:800;text-decoration:none}
    .actions a.alt{background:#fff;color:#2D1B3D;border:1px solid #F5D0E8}
  </style>
</head>
<body>
<div class="box">
  <h1>Cek Katalog Frame</h1>
  <p class="sub">Kenapa halaman <b>/frames</b> kosong, dan apa yang harus diubah.</p>

  <div class="verdict {{ $d['ok'] ? 'ok' : 'bad' }}">{{ $d['hint'] }}</div>

  <table>
    <tr><td>FRAMES_DRIVE_FOLDER_ID</td><td>{!! $d['folder_set'] ? '<code>'.e($d['folder']).'</code>' : 'belum diisi' !!}</td></tr>
    <tr><td>FRAMES_DRIVE_API_KEY</td><td>{!! $d['key_set'] ? '<code>'.e($d['key']).'</code>' : 'belum diisi' !!}</td></tr>
    <tr><td>Config website ter-cache</td><td>{{ $d['config_cached'] ? 'Ya (perubahan .env baru terbaca setelah bootstrap/cache/config.php dihapus)' : 'Tidak' }}</td></tr>
    @if ($d['live'])
      <tr><td>Jawaban Google Drive sekarang</td><td>
        @if ($d['live']['status'] === 0)
          Tidak tersambung ({{ $d['live']['ms'] }} ms)
        @else
          HTTP {{ $d['live']['status'] }} dalam {{ $d['live']['ms'] }} ms
        @endif
        @if ($d['live']['error'] !== '')<br><code>{{ $d['live']['error'] }}</code>@endif
      </td></tr>
      <tr><td>Isi folder utama</td><td>{{ $d['live']['items'] }} item ({{ $d['live']['folders'] }} subfolder)</td></tr>
    @endif
    <tr><td>Frame di halaman katalog</td><td>{{ $d['shown'] }}</td></tr>
    @if (is_array($d['last_error']))
      <tr><td>Gagal terakhir</td><td>{{ $d['last_error']['at'] ?? '' }}<br><code>{{ $d['last_error']['message'] ?? '' }}</code></td></tr>
    @endif
  </table>

  <div class="actions">
    <a href="{{ route('frames.check') }}">Cek lagi</a>
    <a class="alt" href="{{ route('frames') }}">Buka Katalog Frame</a>
  </div>
</div>
</body>
</html>
