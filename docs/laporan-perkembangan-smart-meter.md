# Laporan Perkembangan Smart Meter Aula

**Tanggal pembaruan:** 14 Desember 2026  
**Status:** Prototipe/MVP untuk demonstrasi dan integrasi perangkat lunak  
**Kesimpulan:** Sistem sudah memiliki alur aplikasi, telemetri simulasi, kendali, ACK, dan pengujian software. Sistem belum siap digunakan untuk proteksi pada instalasi listrik nyata.

## Ringkasan

Smart Meter Aula telah dapat mengelola data meter, menampilkan dashboard berbasis peran, mengatur ambang proteksi, mengirim perintah perangkat, serta mencatat hasil proteksi dan mitigasi. Sistem juga membedakan kesehatan aplikasi, kesegaran data telemetri, dan status fisik perangkat.

Telemetri riil dan relay fisik belum terhubung dan belum diuji pada instalasi. Karena itu, seluruh hasil saat ini membuktikan kesiapan perangkat lunak, bukan keselamatan atau kelayakan operasional perangkat keras.

## Capaian Saat Ini

### Aplikasi dan akses

- Tersedia halaman untuk operator, supervisor, dan teknisi.
- Login dan akses berbasis peran telah dibatasi.
- Dashboard memperbarui status perangkat dan telemetri setiap dua detik.
- Data yang belum tersedia atau kedaluwarsa ditampilkan sebagai tidak diketahui, bukan sebagai kondisi normal atau nol.
- Kendali menampilkan status menunggu, berhasil, gagal, atau timeout.
- Pembatasan percobaan login, otorisasi, validasi server, dan penyimpanan pengaturan transaksional telah diterapkan.

### Telemetri dan kendali

- Struktur data mencakup pembacaan energi, perangkat, pengaturan, perintah, peringatan, kejadian proteksi, dan pembacaan per menit.
- Simulator dapat menerbitkan telemetri MQTT untuk pengujian.
- Subscriber memvalidasi telemetri, menyimpan pembacaan, dan memeriksa ambang tegangan.
- Worker memvalidasi konfigurasi dan payload, mengirim perintah, memproses timeout, dan mencocokkan ACK.
- Status fisik hanya berubah setelah ACK `applied` yang valid.
- Reset proteksi oleh teknisi memerlukan konfirmasi pemeriksaan fisik sebelum diproses.

### Interface

- Tampilan operator responsif dan mendukung aksesibilitas dasar.
- Supervisor dapat mengatur ambang daya, tegangan, dan prioritas perangkat.
- Teknisi memiliki panel diagnosis yang menampilkan koneksi, proteksi, telemetri, tegangan, dan riwayat kejadian.
- Hasil validasi, status penyimpanan, dan alasan kendali dinonaktifkan ditampilkan di antarmuka.

## Hasil Pengujian

| Pemeriksaan | Hasil |
|---|---|
| Migrasi Laravel | Lulus |
| Test Laravel | Lulus: 32 test dan 150 assertion |
| Test Python | Lulus: 25 test |
| Pemeriksaan sintaks JavaScript dan Python | Lulus |
| Build frontend (`npm run build`) | Lulus |
| Dashboard | Terhubung ke API, tetapi telemetri riil belum tersedia |
| Pengujian supervisor dan teknisi melalui browser | Belum dilakukan dengan akun role masing-masing |

## Risiko Utama

- Telemetri riil dan relay fisik belum terhubung.
- Pemetaan meter `meter01` ke beban atau relay belum ditetapkan.
- Kontrak firmware untuk topik, perintah, dan ACK belum disahkan melalui pengujian end-to-end.
- Belum ada bukti bahwa relay benar-benar berubah pada kondisi fisik.
- Prosedur gagal-aman, pemutusan manual, monitoring, dan pemulihan belum divalidasi pada perangkat nyata.
- Pemetaan kolom waktu konfirmasi fisik untuk data lama tidak diisi tanpa bukti ACK.

## Langkah Berikutnya

1. Tetapkan pemetaan meter, beban, dan relay yang akan dikendalikan.
2. Sepakati format MQTT untuk telemetri, perintah, dan ACK serta jadikan ACK bukti aksi relay yang benar-benar diterapkan.
3. Uji broker, worker, database, dan perangkat tiruan untuk kasus sukses, ditolak, duplikat, salah perangkat, timeout, dan ACK terlambat.
4. Tinjau tampilan supervisor dan teknisi secara visual pada desktop dan mobile.
5. Uji telemetri, kegagalan jaringan, mode gagal-aman, dan prosedur manual bersama personel kelistrikan yang kompeten.
6. Siapkan monitoring, backup, deployment, dan kriteria penerimaan sebelum uji lapangan.
