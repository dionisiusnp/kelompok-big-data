# Dashboard Pola Keluhan Ulasan Google Maps — Universitas Dinamika

Proyek UAS Big Data: topic modeling (LDA vs BERTopic) atas ulasan Google Maps Universitas Dinamika, disajikan lewat dashboard Laravel. Spesifikasi lengkap ada di `docs/overview.md` (tidak ikut git — lihat catatan di bawah), rencana eksekusi di `docs/plan.md`.

## Arsitektur singkat

```
JSON → Import (Laravel) → reviews_raw → Cleaning → reviews_clean
                                              │
                        ┌─────────────────────┴─────────────────────┐
                 Queue → ml/run_lda.py                  Queue → ml/run_bertopic.py
                        └─────────────────────┬─────────────────────┘
                                       topic_runs · topics · topic_documents
                                                      │
                                         Dashboard Laravel (/, ?view=lda|bertopic|compare)
```

## Setup dari nol

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite   # proyek ini pakai DB_CONNECTION=sqlite
php artisan migrate

# Python untuk LDA/BERTopic (opsional sampai siap jalankan pipeline nyata —
# lihat catatan di bawah, paket ini belum pernah di-pip-install di repo ini)
python3 -m venv ml/.venv
source ml/.venv/bin/activate
pip install -r ml/requirements.txt
```

Buat akun admin (tidak ada seeder data dummy — hanya akun login):

```bash
php artisan tinker
>>> \App\Models\User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => \Hash::make('ganti-password-ini')]);
```

## Menjalankan demo end-to-end

```bash
# 1. Import dataset asli (995 ulasan, dengan tanggal — lihat docs/feature-documentation.md §10)
php artisan reviews:import storage/app/sources/ulasan_fix.json

# 2. Cleaning (idempoten — aman dijalankan ulang)
php artisan reviews:clean

# 3. Bangun korpus LDA + BERTopic
php artisan tinker
>>> app(\App\Services\CorpusBuilderService::class)->build();

# 4. Jalankan queue worker (dibutuhkan untuk training LDA/BERTopic)
php artisan queue:work

# 5. Login sebagai admin di /login, lalu trigger training lewat POST /topic-runs
#    (algorithm=lda, k=..., seed=...) atau (algorithm=bertopic, min_topic_size=..., seed=...)

# 6. Buka dashboard
php artisan serve
# http://localhost:8000/?view=compare
```

Hasil setiap run tersimpan permanen di `topic_runs`/`topics`/`topic_documents` — demo berikutnya tidak perlu training ulang, dashboard langsung membaca run yang `is_active=true` per algoritma.

## Menjalankan test

```bash
php artisan test
```

93 test (import, cleaning, korpus, topic modeling via `Process::fake()`, evaluasi, dashboard, rename topik, auth) — semua harus hijau sebelum demo.

## Catatan status implementasi

- Pipeline **sudah dijalankan nyata** terhadap dataset asli (`ulasan_fix.json`, 995 ulasan) — `ml/run_lda.py` dan `ml/run_bertopic.py` jalan lewat `ml/.venv` (lihat `ml/requirements.txt`), hasil run aktif tersimpan di DB (LDA 6 topik, BERTopic 2 topik). Belum dijalankan: mode `--search` (K=3..10) dan ≥3 seed untuk melengkapi bagian "Titik K terpilih" di `docs/evaluation-notes.md`.
- `docs/evaluation-notes.md` sudah diisi dari hasil run nyata (§3-5), bukan lagi placeholder penuh — bagian interpretabilitas masih menunggu ≥2 penilai isi form rating di dashboard.
- `docs/` ada di `.gitignore` (keputusan sadar, bukan bug) — artinya `overview.md`, `plan.md`, `feature-documentation.md`, `evaluation-notes.md` **tidak ikut ter-commit**. Jika dosen butuh dokumen ini di repo yang dinilai, keluarkan baris `/docs/` dari `.gitignore` atau commit dokumen itu secara eksplisit.
- Penyamaran nama dosen/staf (`App\Support\NamesMasker::maskStaffMentions`) adalah heuristik berbasis kata sapaan (Dosen/Pak/Bu/Prof) karena tidak ada direktori staf terverifikasi — lihat `docs/overview.md` §14 Pertanyaan Terbuka.
- **Tanggal ulasan (`estimated_date`) adalah perkiraan**, bukan tanggal pasti — diparse dari waktu relatif Google Maps saat crawling, meleset beberapa hari s.d. minggu (lihat `docs/feature-documentation.md` §10). Filter periode di dashboard (`?period=30d|90d|180d|365d`) mewarisi ketidakpastian ini.
- BERTopic hanya menghasilkan 2 topik pada dataset `ulasan_fix.json` (dicoba 6 kombinasi parameter, hasil identik) — temuan data asli (korpus lebih homogen secara semantik), bukan bug. Lihat `docs/feature-documentation.md` §10 dan `docs/evaluation-notes.md` §4.

## Struktur kode penting

| Area | Lokasi |
|---|---|
| Import & cleaning | `app/Services/ReviewImportService.php`, `app/Services/ReviewCleaningService.php` |
| Korpus | `app/Services/CorpusBuilderService.php` |
| Skrip Python | `ml/run_lda.py`, `ml/run_bertopic.py`, `ml/common/` |
| Orkestrasi training | `app/Jobs/RunTopicModelingJob.php`, `app/Http/Controllers/TopicRunController.php` |
| Evaluasi | `app/Services/TopicEvaluationService.php` |
| Dashboard | `app/Http/Controllers/DashboardController.php`, `resources/views/dashboard/index.blade.php` |
| Auth minimal | `app/Http/Controllers/AuthController.php`, `resources/views/auth/login.blade.php` |
