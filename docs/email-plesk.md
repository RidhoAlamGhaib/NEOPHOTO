# Setup Email di Plesk

Panduan menyalakan pengiriman email dari aplikasi ini di server Plesk
(Obsidian 18.0.82, PHP 8.4, MariaDB 10.11).

Email dipakai untuk satu hal: kode verifikasi pendaftaran member
(`App\Notifications\MembershipEmailVerificationCode`), dikirim dari
`CustomerMembershipController` saat orang daftar atau minta kirim ulang.

---

## Kondisi sekarang: email tidak terkirim sama sekali

Di `.env` produksi masih:

```dotenv
MAIL_MAILER=log
```

Dengan `log`, Laravel **tidak mengirim apa pun**. Isi emailnya ditulis ke
`storage/logs/laravel.log`, dan aplikasi tetap melapor "berhasil". Jadi
pendaftaran member kelihatan jalan tapi kodenya tidak pernah sampai ke orangnya.

Cek isi log kalau mau bukti:

```bash
grep -A20 "Kode verifikasi NEO PHOTO" storage/logs/laravel.log | tail -40
```

Ini bukan error yang muncul di layar. Harus diganti manual.

---

## Pilih dulu: mailbox Plesk atau layanan pengirim

| | Mailbox Plesk | Layanan pengirim (Brevo, Resend, Mailgun) |
|---|---|---|
| Biaya | Gratis, ikut hosting | Ada tier gratis (Brevo 300/hari, Resend 100/hari) |
| Setup | Sekitar 10 menit | Sekitar 20 menit, termasuk verifikasi domain |
| Masuk inbox | Tergantung reputasi IP server | Jauh lebih andal, IP-nya dirawat mereka |
| Lihat email gagal | Harus baca mail log server | Ada dashboard, bounce & spam report |

**Rekomendasi:** mulai dari mailbox Plesk karena volumenya kecil. Kalau nanti
banyak kode verifikasi nyangkut di spam Gmail, pindah ke layanan pengirim —
yang diganti cuma empat baris di `.env`, kodenya tidak usah disentuh.

Panduan di bawah pakai mailbox Plesk. Bagian DNS berlaku untuk dua-duanya.

---

## 1. Bikin mailbox di Plesk

1. Login Plesk, pilih **Mail** di menu kiri.
2. Tab **Mail Accounts** → **Create Email Address**.
3. Isi:
   - **Email address**: `noreply@neophotoindonesia.my.id`
   - **Password**: pakai tombol **Generate**, lalu simpan. Password ini masuk
     ke `.env`, jadi jangan yang dipakai di tempat lain.
   - **Mailbox**: biarkan aktif. Ukuran default sudah cukup; bounce dan balasan
     otomatis akan masuk ke sini.
4. **OK**.

Mailbox-nya dipakai sebagai alamat pengirim. Untuk cara mengirimnya, bagian
berikutnya memakai transport `sendmail` — aplikasi dan mail server ada di mesin
yang sama, jadi tidak perlu jaringan, TLS, maupun DNS.

---

## 2. Isi `.env`

Buka `.env` di docroot (`/var/www/vhosts/<domain>/httpdocs/.env`), ganti blok
`MAIL_` jadi:

```dotenv
MAIL_MAILER=sendmail
MAIL_FROM_ADDRESS="noreply@neophotoindonesia.my.id"
MAIL_FROM_NAME="NEO PHOTO"
```

Cuma tiga baris. Baris `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`,
`MAIL_PASSWORD` dan `MAIL_SCHEME` tidak dipakai transport ini, boleh dibiarkan
atau dihapus.

**Kenapa `sendmail` dan bukan `smtp`.** Laravel dan Postfix ada di mesin yang
sama, jadi tidak perlu lewat jaringan sama sekali: Laravel menyerahkan
suratnya langsung ke `/usr/sbin/sendmail` lewat pipe. Tidak ada koneksi TCP,
tidak ada TLS, tidak ada login, tidak ada DNS — jadi tidak ada satu pun dari
hal-hal itu yang bisa gagal. DKIM tetap ditandatangani Plesk saat email
keluar, jadi deliverability-nya sama saja.

Path-nya diambil dari `config/mail.php` (`/usr/sbin/sendmail -bs -i`), dan di
Plesk binary itu sudah ada sebagai bagian dari Postfix. Kalau perlu diubah,
lewat `MAIL_SENDMAIL_PATH`.

### Dua error yang muncul kalau memaksa pakai `smtp`

Keduanya sudah ditemui di produksi, dan keduanya hilang dengan `sendmail`.

**`MAIL_HOST=mail.<domain>` tanpa A record `mail`:**

```
php_network_getaddresses: getaddrinfo for mail.<domain> failed:
Name or service not known
```

Namanya tidak ada di DNS, jadi gagal sebelum SMTP-nya dimulai. Lihat bagian 5.

**`MAIL_HOST=127.0.0.1` dengan STARTTLS:**

```
Unable to connect with STARTTLS: stream_socket_enable_crypto():
SSL operation failed ... certificate verify failed
```

Koneksinya berhasil, tapi Postfix menawarkan STARTTLS dan Symfony Mailer
langsung memverifikasi sertifikatnya. Sertifikat itu diterbitkan untuk nama
host server, bukan untuk "127.0.0.1", jadi namanya tidak cocok dan
verifikasinya gagal.

Dan ini **tidak bisa dimatikan lewat config**: `MailManager` di Laravel 12
hanya meneruskan `source_ip` dan `timeout` ke stream SMTP-nya, tidak ada
`verify_peer`. Jadi satu-satunya jalan dengan `smtp` adalah memakai nama host
yang cocok dengan sertifikatnya — yang berarti balik lagi ke urusan DNS.
Karena itu `sendmail` lebih sederhana untuk pengiriman dari mesin yang sama.

### Yang gampang bikin salah di sini

**`MAIL_ENCRYPTION` sudah tidak ada.** Sejak Laravel 11 (proyek ini Laravel
12.53), `config/mail.php` membaca `MAIL_SCHEME`, bukan `MAIL_ENCRYPTION`.
Kalau lu nulis `MAIL_ENCRYPTION=tls`, baris itu **diabaikan total** — dan
banyak tutorial di internet masih nyuruh begitu.

Isi `MAIL_SCHEME` yang benar:

| Port | `MAIL_SCHEME` | Keterangan |
|---|---|---|
| 587 | `smtp` | STARTTLS. Ini yang dipakai di atas. |
| 465 | `smtps` | TLS langsung dari awal. |
| 25 | `smtp` | Diblokir kalau keluar internet, tapi aman ke `127.0.0.1`. |

Kalau `MAIL_SCHEME` dikosongkan, Laravel menebak dari port: 465 jadi `smtps`,
sisanya `smtp`. Jadi kombinasi port 25 atau 587 tanpa `MAIL_SCHEME` tetap jalan — tapi
lebih baik ditulis biar jelas.

**`MAIL_PASSWORD` wajib dalam kutip** kalau password-nya ada karakter seperti
`#`, `$`, atau spasi. Tanpa kutip, `#` dianggap awal komentar dan password
kepotong.

---

## 3. Bersihkan cache config

Ini wajib. Laravel di produksi menyimpan config dalam bentuk ter-cache, jadi
`.env` yang baru tidak dibaca sampai cache-nya dibuang.

### Masuk terminal Plesk

Plesk punya dua jalan:

- **Tools & Settings → Services Management → SSH Terminal** (kalau ekstensi
  SSH Terminal terpasang), atau
- SSH biasa dari komputer lu: `ssh NeophotoRoot@<ip-server>`

### Jalankan artisan

PHP yang di `PATH` belum tentu PHP 8.4 yang dipakai situs. Sebut pathnya
langsung:

```bash
cd /var/www/vhosts/neophotoindonesia.my.id/httpdocs
/opt/plesk/php/8.4/bin/php artisan config:clear
/opt/plesk/php/8.4/bin/php artisan config:cache
```

Kalau pathnya beda, cari dulu:

```bash
ls /opt/plesk/php/
```

Biar tidak usah ngetik panjang terus:

```bash
alias art="/opt/plesk/php/8.4/bin/php artisan"
art config:clear
```

Alias ini hilang kalau terminalnya ditutup.

---

## 4. Tes kirim

Masih di docroot:

```bash
/opt/plesk/php/8.4/bin/php artisan tinker --execute 'Mail::raw("tes dari server", fn($m) => $m->to("emailpribadilu@gmail.com")->subject("Tes SMTP NEO PHOTO"));'
```

Tidak ada output berarti berhasil terkirim. Cek inbox (dan folder spam).

Kalau error, baca pesannya — biasanya langsung nunjuk penyebabnya:

| Pesan error | Artinya |
|---|---|
| `Connection could not be established` | Host atau port salah, atau firewall blokir |
| `535 Authentication failed` | Username/password salah. Username harus email penuh, bukan cuma `noreply` |
| `Expected response code 220 but got 503` | Salah scheme: port 465 butuh `smtps`, port 587 butuh `smtp` |
| Email terkirim tapi masuk spam | DNS-nya belum beres — lanjut ke langkah 5 |

Habis SMTP jalan, tes alur aslinya: daftar member baru di situs pakai email
lu sendiri, pastikan kode 6 digitnya sampai.

---

## 5. DNS: record yang harus ada

Domain ini pernah pakai Cloudflare, lalu pindah. Jadi **langkah pertama selalu
sama: pastikan dulu DNS-nya sekarang dipegang siapa.** Record yang benar tapi
ditaruh di panel yang sudah tidak dipakai sama saja dengan tidak ada — ini
sumber kebingungan paling sering.

```bash
dig +short NS neophotoindonesia.my.id @8.8.8.8
```

Hasilnya menentukan ke mana record di bawah ditambahkan:

| Jawaban `NS` | Record ditambahkan di |
| --- | --- |
| `ns1.<server-lu>` / nameserver Plesk | Plesk → domain → **DNS Settings** |
| nameserver registrar (Niagahoster, Rumahweb, dsb.) | panel registrar |
| `*.ns.cloudflare.com` | dashboard Cloudflare |

Kalau nameserver-nya sudah mengarah ke Plesk, zona DNS di Plesk jadi hidup dan
sebagian besar record di bawah **dibuat otomatis** oleh Plesk. Tinggal dicek,
tidak perlu diketik ulang.

### A record `mail` — ini yang bikin error "Name or service not known"

```
Type: A    Name: mail    Value: <ip publik server>
```

Tanpa ini, `MAIL_HOST=mail.neophotoindonesia.my.id` tidak bisa diterjemahkan
jadi IP dan koneksi gagal sebelum SMTP-nya dimulai. Plesk membuat record ini
otomatis di zonanya sendiri; di panel lain harus ditambah manual.

Kalau DNS-nya ada di layanan yang punya proxy (Cloudflare dengan awan oranye),
record ini **harus** DNS-only. Proxy hanya meneruskan HTTP, tidak SMTP.

Jalan pintas yang selalu bisa dipakai: `MAIL_HOST=127.0.0.1` dengan
`MAIL_PORT=25` dan tanpa username/password. Laravel dan mail server-nya ada di
mesin yang sama, jadi tidak lewat DNS sama sekali, dan DKIM tetap
ditandatangani Plesk saat email keluar. Pakai ini supaya email jalan dulu;
record `mail` tetap diurus untuk rapinya.

Jangan pakai `127.0.0.1` dengan port 587 dan password: sertifikat TLS-nya tidak
cocok dengan nama "127.0.0.1" dan verifikasinya gagal.

### Cek dulu yang sudah ada

```bash
dig +short MX neophotoindonesia.my.id @8.8.8.8
dig +short A mail.neophotoindonesia.my.id @8.8.8.8
dig +short TXT neophotoindonesia.my.id @8.8.8.8
dig +short TXT default._domainkey.neophotoindonesia.my.id @8.8.8.8
dig +short TXT _dmarc.neophotoindonesia.my.id @8.8.8.8
```

### SPF

Memberi tahu penerima bahwa server ini boleh mengirim email untuk domainmu.

```
Type: TXT    Name: @    Value: v=spf1 a mx ip4:<ip-server> ~all
```

Ganti `<ip-server>` dengan IP publik server (`hostname -I` di server, atau
lihat di Plesk).

Satu domain **hanya boleh punya satu record SPF**. Kalau sudah ada, jangan
bikin baru — gabungkan isinya ke yang lama.

### DKIM

Menandatangani email supaya penerima bisa memastikan isinya tidak diubah.

1. Di Plesk: domain lu → **Mail Settings** → centang
   **Use DKIM spam protection system to sign outgoing mail** → **OK**.
2. Kalau DNS-nya di Plesk, selesai — Plesk menulis record-nya sendiri.
   Kalau di panel lain, Plesk menampilkan public key-nya dalam pop-up; copy,
   lalu tambahkan manual:

```
Type: TXT    Name: default._domainkey    Value: v=DKIM1; k=rsa; p=...
```

Catatan:

- **Selector-nya selalu `default`** dan tidak bisa diganti di Plesk untuk
  Linux. Jadi nama record-nya pasti `default._domainkey`.
- Sejak Obsidian 18.0.55 key-nya 2048-bit, dan isinya lebih panjang dari batas
  255 karakter per string TXT. Panel DNS yang baik memecahnya otomatis — paste
  apa adanya lalu cek hasilnya dengan `dig`. Kalau yang keluar terpotong,
  key-nya harus dipecah manual jadi beberapa string berkutip dalam satu record.

### DMARC

Memberi tahu penerima harus diapakan email yang gagal SPF/DKIM.

```
Type: TXT    Name: _dmarc    Value: v=DMARC1; p=none; rua=mailto:admin@neophotoindonesia.my.id
```

Mulai dari `p=none` dulu: itu mode "pantau saja", tidak ada email yang ditolak.
Setelah beberapa minggu dan laporannya bersih, naikkan ke `p=quarantine`.

### Cek hasilnya

Propagasi biasanya beberapa menit, kadang sampai sejam.

```bash
dig +short TXT neophotoindonesia.my.id @8.8.8.8
dig +short TXT default._domainkey.neophotoindonesia.my.id @8.8.8.8
```

Tes menyeluruh: kirim email ke alamat yang dikasih
[mail-tester.com](https://www.mail-tester.com), lalu lihat skornya. Targetnya
8/10 ke atas.

---

## 6. Catatan tentang kecepatan

Notifikasi verifikasi dikirim **langsung dalam request**, bukan lewat queue
(`MembershipEmailVerificationCode` tidak pakai `ShouldQueue`). Jadi kalau SMTP
servernya lambat, pendaftaran member juga ikut lambat — orangnya lihat loading
sampai emailnya terkirim.

Dengan mailbox Plesk di mesin yang sama, ini biasanya di bawah satu detik, jadi
belum jadi masalah. Tapi kalau nanti pindah ke layanan pengirim lewat internet
dan pendaftaran terasa berat, pindahkan ke queue:

1. Tambahkan `implements ShouldQueue` di `MembershipEmailVerificationCode`.
2. `QUEUE_CONNECTION=database` sudah terpasang, tabel `jobs` sudah ada.
3. Jalankan worker lewat **Tools & Settings → Scheduled Tasks** di Plesk,
   tiap menit:

   ```
   /opt/plesk/php/8.4/bin/php /var/www/vhosts/neophotoindonesia.my.id/httpdocs/artisan queue:work --stop-when-empty --max-time=55
   ```

   `--stop-when-empty` bikin prosesnya berhenti sendiri kalau antriannya habis,
   jadi tidak ada proses nganggur yang makan RAM. Server ini RAM-nya 1,7 GB,
   jadi itu penting.

Jangan dipindah ke queue sebelum worker-nya benar-benar jalan. Tanpa worker,
email masuk tabel `jobs` dan diam di situ — gejalanya sama persis dengan
`MAIL_MAILER=log`: tidak ada error, tidak ada email.

---

## Ringkasan checklist

- [ ] Mailbox dibuat di Plesk, password disimpan
- [ ] `.env`: `MAIL_MAILER=sendmail` (tidak perlu host, port, maupun password)
- [ ] `artisan config:clear` lalu `config:cache`
- [ ] Tes `Mail::raw` sampai ada email masuk
- [ ] Daftar member percobaan, kode 6 digitnya sampai
- [ ] `dig NS` dicek dulu — tahu DNS-nya dipegang panel yang mana
- [ ] A record `mail` mengarah ke IP server (atau pakai `MAIL_HOST=127.0.0.1`)
- [ ] SPF terpasang
- [ ] DKIM nyala di Plesk, TXT `default._domainkey` terbaca lewat `dig`
- [ ] DMARC `p=none` terpasang
- [ ] Skor mail-tester.com 8/10 ke atas
