---
trigger: always_on
---

# Deploy Workflow (Mandatory Order)

Sebelum mulai tugas baru (terutama setelah limit/restart sesi), baca `CHANGELOGS.md` di root proyek agar konteks perubahan terakhir dan status produksi tetap sinkron.

Untuk setiap perubahan kode/UI di repo ini, wajib ikuti urutan berikut tanpa melompati langkah:

1. **Edit lokal dulu**: kerjakan dan simpan semua perubahan hanya di workspace lokal (`C:\laravel10\ai-accountant`). Jangan edit file langsung di server produksi.
2. **Testing**: jalankan verifikasi lokal sesuai perubahan sebelum commit (`npx vitest run` dan `npm run build` untuk frontend/UI; `php artisan test` terkait untuk backend/DB).
3. **Update `CHANGELOGS.md`, git commit & push**: catat ringkasan perubahan (tanggal, file/fitur utama, hasil test, dan status deploy/pending) di `CHANGELOGS.md`, cek `git status`, pastikan tidak ada secret (`.env`, API key, statement PDF/CSV), lalu `git commit` dan `git push origin main`.
4. **Deploy**: setelah push berhasil, unggah aset/kode terbaru ke DomaiNesia (`/home/zeneriem/ai-accountant`, URL `https://ai-accountant.zenerie.my.id`), jalankan `php artisan migrate --force` jika ada migrasi baru, `php artisan optimize:clear`, dan verifikasi HTTP status URL target.

Jangan pernah deploy sebelum langkah 1–3 selesai.
