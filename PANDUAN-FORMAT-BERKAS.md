# Kisi-kisi & Naskah: Excel, Word, atau PDF

## [TERMINAL] (di folder proyek)
```
composer require smalot/pdfparser:^2.12
php artisan test
npm run build
```
`smalot/pdfparser` dipakai untuk membaca teks PDF. Antrian (`composer dev`) tetap harus jalan.

## [VS CODE]
Tidak ada yang perlu diedit.

## Format yang didukung
| Berkas | Format | Susunan |
|---|---|---|
| Kisi-kisi | .xlsx, .docx, .pdf | Tabel kolom: No, Capaian Pembelajaran, Materi, Indikator Soal, Level Kognitif, Bentuk Soal, Kunci, Bobot |
| Naskah | .docx, .pdf | Penanda `No. 1`, opsi `A. …`, `Kunci:`, `Pedoman:`, `Bentuk:`, `Bobot:` |

Template kisi-kisi (.xlsx) dan template naskah (.docx) tersedia di halaman Buat paket.
Unggah ulang seluruh naskah (untuk nomor "Perlu ganti") menerima .docx atau .pdf.

## Bacaan bersama (satu bacaan untuk beberapa soal)
Sebelum soal pertama yang memakai bacaan, tulis satu baris **`Bacaan untuk nomor 1–3`** (juga dikenali: `Bacaan nomor 4 dan 5`, `Bacaan soal no. 6 s.d. 8`). Teks di bawahnya (paragraf, gambar, rumus, tabel) sampai soal bernomor pertama adalah bacaannya; lalu tulis soal 1, 2, 3 seperti biasa. Aturan: nomor harus berurutan; jangan menyalin bacaan ke tiap soal; jangan memakai nomor otomatis Word di dalam bacaan. Rentang yang tidak sama dengan nomor soal sebenarnya memunculkan peringatan.
- Naskah final: bacaan dicetak sekali ("Bacaan untuk nomor 1–3") di awal kelompok.
- Naskah CBT: bacaan disalin ke tiap nomor (di atas "Pertanyaan:") untuk diunggah ke web ujian.
- Editor guru: bagian "Bacaan bersama" pada form soal (tambah bacaan, pakai bacaan soal sebelumnya, lepas). Mengubah bacaan berlaku untuk semua nomor dalam kelompok; hanya soal pertama/terakhir kelompok yang dapat dilepas.
- Unggah ulang seluruh naskah untuk nomor "Perlu ganti" tidak mengubah bacaan; ubah bacaan lewat editor.

## Batasan
- PDF harus berisi teks (bukan hasil pindai/foto). PDF pindaian tidak terbaca; gunakan Word/Excel atau isi manual.
- Hasil dari PDF dapat berbeda dari aslinya (urutan teks, tabel bergabung); hasil ekstraksi selalu bisa diperiksa dan diedit sebelum dikirim.
- Gambar dan rumus kompleks tidak diekstrak pada format apa pun (muncul peringatan).
