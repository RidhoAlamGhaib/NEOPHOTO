# Verifikasi email member (OTP)

Glob: `app/Http/Controllers/CustomerMembershipController.php`, `app/Notifications/**`,
`resources/views/softfile/**`, `resources/views/index.blade.php`

## Ke mana kodenya dikirim

- Kode dikirim lewat email. Belum ada penyedia SMS/WhatsApp, jadi nomor HP tidak
  bisa menerima kode.
- Di halaman yang terikat satu sesi booth (`/s/{code}`), form daftar diisi awal
  dari kontak pesanan sesi itu: `softfile_sessions.session_name` sama dengan
  `orders.order-UC`, lalu ke `customers`. Lihat `SoftfileSession::orderContact()`.
- Isian itu tetap boleh diubah manual. Jangan dikunci, jangan disembunyikan.
- Pelanggan yang sudah masuk tidak boleh melihat kontak pesanan orang lain:
  isian awal hanya dikirim ke tamu.

## Form daftar harus lengkap

`passwordRules()` memakai `confirmed`, jadi setiap form daftar wajib punya
`password_confirmation`. Tanpa itu pendaftaran selalu gagal dengan pesan
password tidak cocok, dan tidak ada test yang menangkapnya kecuali ada yang
menjalankan daftar sampai verifikasi selesai. Lihat test "a guest can register
from the soft file page".

## Selalu sebut folder spam

Setiap pesan yang bilang kode sudah dikirim harus menyebut folder **Spam** dan
tab **Promosi** di Gmail. Email dari server sendiri sering mendarat di sana.
Berlaku untuk pesan kilat di controller dan tulisan kecil di form.

## Yang jangan diubah tanpa alasan

- Kode disimpan sebagai `hash_hmac('sha256', kode, APP_KEY)`, bukan kode mentah.
- Batas: berlaku 5 menit, salah ketik 5 kali, kirim ulang 3 kali, jeda 60 detik.
- Pesan kirim ulang sengaja kabur: jawabannya sama saja apakah email itu memang
  sedang mendaftar atau tidak.
