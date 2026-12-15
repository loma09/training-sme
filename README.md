

## Portal member lokal

Setelah database dan akun demo siap, jalankan:

- npm ci
- npm run build
- php artisan migrate
- php artisan db:seed --class=DemoTrainingSeeder

Buka /member/login dan masuk sebagai member@training-sme.test. Kata sandi demo diatur lewat TRAINING_DEMO_PASSWORD. Pilih batch Pengendalian dokumen kerja (Demo) untuk mencoba PDF, PowerPoint, dan post-test. Seeder demo hanya berjalan di lingkungan lokal atau pengujian.

Pada batch contoh, pratinjau PowerPoint sudah dikonversi menjadi PDF. File asli dan pratinjau tetap disimpan privat.


## Backlog

- **Draf soal otomatis dari materi.** Admin memilih jumlah soal dari PDF atau PowerPoint yang sudah diunggah. Sistem membuat draf soal pilihan ganda dengan empat opsi, kunci jawaban, dan rujukan halaman atau slide. Admin memeriksa dan dapat mengedit draf sebelum menerbitkannya. Evaluasi OCR untuk PDF hasil scan dan model AI lokal jika materi harus tetap di jaringan kantor.

## Menambahkan materi dan post-test

SME membuka **Batch training → Materi** pada batch yang ditugaskan untuk mengajukan PDF, PPT, atau PPTX hingga 10 MB. HR membuka **Materi** untuk melihat pratinjau dan menyetujui atau mengembalikan file dengan catatan revisi. Member hanya melihat materi yang disetujui. PowerPoint dikonversi menjadi PDF dengan LibreOffice, sementara file asli tetap disimpan privat.

HR mengatur soal lewat **Edit batch → Soal post-test**. Setiap soal punya minimal dua pilihan dan satu jawaban benar.

Image Docker sudah menyertakan LibreOffice. Jika menjalankan proyek langsung lewat Laragon, pasang LibreOffice untuk konversi PowerPoint. Setel `TRAINING_LIBREOFFICE_BINARY` di `.env` jika `soffice` tidak ada di PATH.

## Jalankan dengan Docker

Docker Compose menjalankan Laravel, Apache, dan MariaDB. Aset React dibangun di dalam image. Docker Desktop di Windows atau Docker Engine dengan Compose di Linux sudah cukup.

1. Salin `.env.docker.example` ke `.env.docker`.
2. Buat `DOCKER_APP_KEY` dengan perintah di bawah. Isi `DOCKER_DB_PASSWORD` dan `DOCKER_DB_ROOT_PASSWORD` dengan dua kata sandi kuat yang berbeda.
3. Jalankan Compose dan migrasi database dari folder proyek.

```sh
docker run --rm php:8.3-cli-bookworm php -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"
docker compose --env-file .env.docker up -d --build
docker compose --env-file .env.docker exec --user www-data app php artisan migrate --force
```

Buka `http://127.0.0.1:8018/member/login` untuk member atau `http://127.0.0.1:8018/admin/login` untuk admin. Kalau port 8018 sedang dipakai, ubah `DOCKER_APP_PORT` dan `DOCKER_APP_URL` di `.env.docker`.

Untuk akun dan materi demo, pakai `DOCKER_APP_ENV=local` dan isi `DOCKER_DEMO_PASSWORD` dengan minimal 12 karakter. Terapkan perubahan dengan `docker compose --env-file .env.docker up -d`, lalu jalankan seeder lokal.

```sh
docker compose --env-file .env.docker exec --user www-data app php artisan db:seed --class=DemoUserSeeder
docker compose --env-file .env.docker exec --user www-data app php artisan db:seed --class=DemoTrainingSeeder
docker compose --env-file .env.docker exec --user www-data app php artisan db:seed --class=DemoK3TrainingSeeder
```

Login demo memakai `member@training-sme.test` atau `hr@training-sme.test`.

Untuk build ulang setelah edit kode, jalankan `docker compose --env-file .env.docker up -d --build`. Untuk berhenti, pakai `docker compose --env-file .env.docker down`. Volume `database` dan `materials` menyimpan data di antara rebuild. Opsi `down -v` menghapus volume beserta isinya.

Database Laragon yang sudah ada perlu diekspor dan diimpor secara terpisah jika datanya ingin dibawa. Untuk VPS, pertahankan bind lokal dan pasang reverse proxy HTTPS. Atur `DOCKER_APP_URL` ke alamat HTTPS dan `DOCKER_SESSION_SECURE_COOKIE=true`.
