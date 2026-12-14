

## Portal member lokal

Setelah database dan akun demo siap, jalankan:

- npm ci
- npm run build
- php artisan migrate
- php artisan db:seed --class=DemoTrainingSeeder

Buka /member/login dan masuk sebagai member@training-sme.test. Kata sandi demo diatur lewat TRAINING_DEMO_PASSWORD. Pilih batch Pengendalian dokumen kerja (Demo) untuk mencoba PDF, PowerPoint, dan post-test. Seeder demo hanya berjalan di lingkungan lokal atau pengujian.

Pada batch contoh, pratinjau PowerPoint sudah dikonversi menjadi PDF. File asli dan pratinjau tetap disimpan privat.
