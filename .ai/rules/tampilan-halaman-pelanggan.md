# Tampilan halaman pelanggan

Glob: `resources/views/**`

Halaman yang dilihat pelanggan harus kelihatan seperti produk yang dikerjakan
orang, bukan halaman contoh buatan AI. Sebelum menulis halaman baru, lihat dulu
template sejenis yang sudah jadi di luar sana (galeri klien fotografer, galeri
foto) dan ikuti caranya, bukan bikin gaya sendiri.

## Rasanya: ceria

Neo Photo itu photobox, orang datang buat senang-senang. Halamannya ikut ceria:
pastel yang terang, pink dan mint berani dipakai, label dan tombol berwarna.

Yang dilarang adalah "hangat dan menenangkan" bawaan AI: krem, beige, taupe,
sage, terakota, coklat susu, latar kertas, kalimat lembut dan adem. Itu gaya
spa dan kafe, bukan photobox, dan itu selalu jadi tebakan pertama kalau tidak
ditahan. Ceria bukan berarti ramai: warnanya yang cerah, bukan jumlah
hiasannya.

Tes cepat sebelum menyerahkan halaman: kalau logo Neo Photo dicopot dan
halaman itu masih enak dipasang di klinik atau toko lilin, berarti salah
rasa. Ulangi.

## Jangan

- Hero gradien, lingkaran blur sebagai hiasan, teks yang digradien.
- Hitung mundur dalam kotak besar, bar progres, spanduk ajakan di dalam spanduk.
- Font display dari Google Fonts hanya untuk judul.
- Kartu bergaris, bayangan, dan sudut membulat besar di setiap blok.
- Palet abu-abu atau hitam-putih. Halaman jadi polos dan lepas dari merek.
- Palet "hangat dan kalem": krem, beige, taupe, sage, terakota, coklat susu.
  Itu bukan merek ini.
- Sapaan basa-basi: "Fotomu udah siap, Kak!", "Sip!", "Yuk".

## Lakukan

- Pakai palet merek, token yang sama dengan `resources/views/index.blade.php`:
  `--pink #FF6BAE`, `--pink-dark #E8458A`, `--pink-light #FFD6EC`,
  `--pink-bg #FFF0F7`, `--mint #5DD9C4`, `--mint-light #C8F5EE`,
  `--mint-dark #38B2A0`, `--yellow #FFD166`, `--dark #2D1B3D`, `--text #4A3050`,
  `--muted #9B7FAD`, `--border #F5D0E8`. Pastel, bukan abu-abu.
- Warnanya ada di latar, label, dan tombol. Bukan di gradien dan hiasan.
- Status dan angka penting dikasih warna sendiri yang masih pastel: hijau
  untuk yang beres, kuning untuk yang perlu dilihat, merah muda tua untuk
  yang bermasalah, mint untuk yang sedang jalan. Jangan semuanya abu-abu.
- Isi halaman yang menonjol, kerangka halaman mundur ke belakang: untuk galeri,
  foto rapat tanpa bingkai dan tanpa keterangan per foto; judul bagian kecil,
  huruf besar, berjarak.
- Font bawaan sistem.
- Sudut membulat sedang (8–18px, ikut `--card-radius` beranda), garis tipis
  warna `--border`, tanpa bayangan.
- Di HP halaman tidak boleh penuh sesak. Isi utamanya harus sudah kelihatan di
  layar pertama, bukan setelah melewati blok-blok hiasan.

## Buktikan

Ambil tangkapan layar sungguhan di lebar 390px dan 1440px sebelum selesai. Test
tidak bisa melihat tata letak.
