# Panduan WhatsApp (jalur gratis / uji coba)

Chat WhatsApp memakai **WhatsApp Business Platform (Cloud API) resmi dari Meta**. Panduan ini untuk mencoba tanpa biaya
dengan nomor uji dari Meta. Tampilan dashboard Meta dan aturan harga bisa berubah, jadi cek ulang di dokumentasi Meta
kalau ada langkah yang tidak cocok.

## 1. Siapkan di Meta
1. Buka https://developers.facebook.com, buat **App** bertipe *Business*, lalu tambahkan produk **WhatsApp**.
2. Menu **WhatsApp > API Setup**. Meta menyediakan **nomor uji**, **Phone number ID**, dan **token sementara** (berlaku sekitar 24 jam).
3. Di kolom *To*, tambahkan nomor WhatsApp pribadimu sebagai penerima uji (diverifikasi dengan kode). Nomor uji hanya bisa
   berkomunikasi dengan nomor penerima yang terdaftar (batasnya kecil, sekitar 5 nomor).
4. Catat juga **App Secret**: *App settings > Basic > App secret*.

## 2. Server harus bisa diakses publik lewat HTTPS
Meta memanggil `https://DOMAIN-MU/p/whatsapp/webhook`. Kalau CRM masih di komputer lokal (XAMPP), pakai tunnel:
Cloudflare Tunnel atau ngrok, lalu pakai alamat HTTPS-nya. Pastikan `APP_URL` di `.env` sama dengan alamat itu.

## 3. Pasang di CRM
```
php artisan vendor:publish --tag=migrations     # sama seperti cara kamu memasang migrasi package selama ini
php artisan migrate
php artisan optimize:clear

php artisan crm:whatsapp-setup \
  --phone-number-id=ISI_PHONE_NUMBER_ID \
  --token=ISI_TOKEN \
  --app-secret=ISI_APP_SECRET \
  --name="WhatsApp Toko"
```
Perintah itu menampilkan **Callback URL** dan **Verify token**. Tampilkan lagi kapan saja: `php artisan crm:whatsapp-setup --show`.
Kalau CRM multi-tenant tambahkan `--tenant=ID`.

## 4. Sambungkan webhook di Meta
*WhatsApp > Configuration > Webhook*: isi Callback URL dan Verify token dari langkah 3 > **Verify and save**,
lalu **Manage** > langganan (subscribe) field **messages**.

## 5. Coba
Dari nomor penerima uji, kirim pesan ke nomor uji. Percakapan muncul di menu **Chat** aplikasi mobile (dan push masuk).
Balas dari aplikasi: centang menunjukkan terkirim / sampai / dibaca. Kalau gagal, alasannya tampil di gelembung pesan.

## Aturan WhatsApp yang perlu diketahui
- **Jendela 24 jam:** teks bebas hanya boleh dibalas dalam 24 jam sejak pesan terakhir pelanggan. Lewat itu butuh *template*
  yang disetujui Meta. Versi ini belum mendukung template, jadi kolom balas dikunci sampai pelanggan chat lagi.
- **Biaya:** pesan yang kamu kirim bisa dikenai biaya per pesan sesuai kategori dan negara, di luar kuota gratis. Cek halaman harga Meta
  yang berlaku. Nomor uji dari Meta untuk percobaan.
- **Token sementara habis dalam ~24 jam.** Untuk pemakaian terus-menerus buat **System User token** di Meta Business Settings
  (izin `whatsapp_business_messaging`), lalu jalankan lagi `crm:whatsapp-setup --token=...`.
- **Menggunakan nomor sendiri:** tambahkan nomor di dashboard Meta, verifikasi bisnis, dan nama tampilan harus disetujui.
  Nomor yang dipakai di Cloud API tidak bisa sekaligus dipakai di aplikasi WhatsApp biasa.

## Kalau tidak jalan
| Gejala | Cek |
|---|---|
| "Verify and save" gagal | Verify token beda, atau URL tidak bisa dijangkau dari internet / bukan HTTPS |
| Pesan tidak masuk | Field `messages` belum di-subscribe; nomor pengirim belum jadi penerima uji; app Meta masih mode Development dan pengirim bukan tester |
| Di log: "signature tidak valid" | App Secret salah / kosong (`crm:whatsapp-setup --show`) |
| Balasan gagal terkirim | Token kedaluwarsa, Phone number ID salah, atau di luar jendela 24 jam |

## Batasan versi ini
Hanya teks. Pesan masuk non-teks (gambar, dokumen, suara, lokasi) disimpan sebagai penanda seperti "[Gambar]".
Pengiriman balasan berjalan langsung (belum lewat antrean). Belum ada template, media, dan beberapa nomor per tenant lewat UI.
