# Aturan proyek

Peta glob ke berkas aturan. Sebelum membuat atau mengubah berkas, baca semua
aturan yang globnya menutupi berkas itu. Cari juga dengan
`grep -rin 'kata kunci' .ai/rules` supaya yang tidak ketangkap glob tetap terbaca.

| Glob | Berkas aturan |
|---|---|
| `resources/views/**` | [tampilan-halaman-pelanggan.md](tampilan-halaman-pelanggan.md) |
| `app/Http/Controllers/CustomerMembershipController.php`, `app/Notifications/**`, `resources/views/softfile/**`, `resources/views/index.blade.php` | [verifikasi-email-member.md](verifikasi-email-member.md) |
