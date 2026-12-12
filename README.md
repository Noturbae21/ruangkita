# RuangKita — Sistem Booking Ruang Meeting

**RuangKita** adalah layanan pemesanan ruang meeting untuk *coworking space* yang berfokus pada penegakan aturan bisnis di sisi server (anti bentrok jadwal, validasi kapasitas, durasi, jam operasional, dan perhitungan denda pembatalan) serta otomatisasi pengiriman aplikasi menggunakan pipeline CI/CD Jenkins.

> **Kelompok 6 — Studi Kasus K10 (Komputasi Awan)**

## Daftar Isi

* [Fitur Utama](#fitur-utama)
* [Aturan Bisnis](#aturan-bisnis)
* [Arsitektur & Teknologi](#arsitektur--teknologi)
* [Struktur Repositori](#struktur-repositori)
* [Cara Menjalankan Proyek](#cara-menjalankan-proyek)
* [Pengujian Otomatis](#pengujian-otomatis)
* [Daftar Endpoint API](#daftar-endpoint-api)
* [Pipeline CI/CD & Rollback Otomatis](#pipeline-cicd--rollback-otomatis)
* [Pembagian Peran Tim](#pembagian-peran-tim)

## Fitur Utama

* **Manajemen Ruang (`CRUD`):** Admin dapat menambahkan, melihat, mengubah, dan menonaktifkan ruang meeting (ruang yang masih memiliki booking mendatang tidak dapat dihapus permanen).
* **Cek Ketersediaan:** Pengguna dapat mengecek slot kosong dan terisi pada tanggal tertentu serta mencari ruang yang tersedia berdasarkan rentang waktu dan kapasitas minimum.
* **Booking & Pembatalan:** Pemesanan ruang dengan perhitungan total harga di sisi server (`durasi × harga per jam`) serta pembatalan dengan kalkulasi denda otomatis.
* **Kalender Pemakaian:** Tampilan kalender pemakaian ruang per hari atau per minggu beserta halaman antarmuka sederhana untuk form booking dan daftar pemesanan.
* **Health Check & Seeder:** Endpoint `GET /health` untuk memantau status aplikasi dan koneksi database (`200` / `503`), dilengkapi migrasi dan data awal (*seeder*).

## Aturan Bisnis

Seluruh aturan divalidasi di sisi server menggunakan zona waktu operasional **Asia/Jakarta (WIB)** dan disimpan dalam **UTC**:

| Kode | Aturan | Ketentuan |
| :--- | :--- | :--- |
| **BR-01** | Anti Tumpang Tindih | Booking `CONFIRMED` pada ruang yang sama bentrok jika `mulai_baru < selesai_lama` dan `selesai_baru > mulai_lama`. Jadwal menempel (misal selesai `10.00`, mulai `10.00`) diperbolehkan. Transaksi dikunci pada baris ruang (`lockForUpdate`) untuk mencegah *race condition*. |
| **BR-02** | Kapasitas Ruang | Jumlah peserta harus `> 0` dan `<=` kapasitas maksimal ruang. |
| **BR-03** | Durasi Booking | Minimal **1 jam** dan maksimal **8 jam**. |
| **BR-04** | Jam Operasional | Jam mulai paling awal **08.00 WIB** dan jam selesai paling lambat **21.00 WIB** (tidak melintasi tengah malam). |
| **BR-05** | Denda Pembatalan | Pembatalan **< 2 jam** sebelum jam mulai dikenai denda **50%** dari total harga. Pembatalan **≥ 2 jam** (termasuk tepat 2 jam) bebas denda (`0`). |
| **BR-06** | Validasi Waktu & Status | Jam selesai harus setelah jam mulai; booking masa lalu ditolak; booking yang sudah dimulai, selesai, atau berstatus `CANCELLED` tidak dapat dibatalkan ulang. |
| **BR-07** | Status Ruang Aktif | Ruang nonaktif tidak dapat dibooking. |

## Arsitektur & Teknologi

* **Backend:** PHP 8.4 / Laravel
* **Database:** MySQL 8.4 (dengan *named volume* `db_data` dan *healthcheck*)
* **Testing:** PHPUnit / Pest (menggunakan `Carbon::setTestNow()` untuk *clock injection*)
* **Containerization:** Docker multi-stage (`deps`, `test`, `runtime` non-root) & Docker Compose
* **CI/CD:** Jenkins Pipeline (6 stage), GitHub Webhook via Ngrok, Docker Hub

### Alur Pipeline CI/CD

```mermaid
flowchart LR
    Dev["Developer<br/>(Push / Merge PR)"] -->|push / merge| GH["GitHub Repository"]
    GH -->|webhook| Ngrok["Webhook<br/>(Ngrok)"]
    Ngrok --> Jenkins

    subgraph Jenkins["Jenkins CI/CD Pipeline"]
        direction LR
        S1["1. Checkout"] --> S2["2. Test<br/>(Quality Gate)"]
        S2 --> S3["3. Build Image"]
        S3 --> S4["4. Push Image<br/>(Docker Hub)"]
        S4 --> S5["5. Deploy<br/>(Docker Compose)"]
        S5 --> S6["6. Smoke Test<br/>(/health)"]
    end

    S6 -->|Success| Live["App Live"]
    S6 -.->|"If Failed:<br/>Auto Rollback (PREVIOUS_TAG)"| S5
```

### Arsitektur Container

```mermaid
flowchart LR
    User["User / Browser"] -->|Port 8000:8000| App
    Smoke["Jenkins Smoke Test"] -->|Port 8000:8000| App

    subgraph Host["Docker Compose Host"]
        direction LR
        subgraph FrontendNet["frontend network"]
            App["Service: app<br/>image: ruangkita:${IMAGE_TAG}<br/>restart: unless-stopped"]
        end

        subgraph BackendNet["backend network (internal: true)"]
            DB["Service: database<br/>image: mysql:8.4<br/>healthcheck: healthy"]
        end

        App -->|"Port 3306<br/>(Internal Only)"| DB
        DB --> Vol[("Named Volume:<br/>db_data")]
    end
```

## Struktur Repositori

```text
ruangkita/
├── app/                    # Controller, Service aturan bisnis, dan Model Eloquent
├── database/
│   ├── migrations/         # Skema tabel rooms dan bookings
│   └── seeders/            # Seeder minimal 3 ruang dan data booking awal
├── routes/                 # Definisi endpoint web & API (/health, /api/rooms, /api/bookings)
├── tests/                  # Suite pengujian otomatis (T-01 s.d. T-14)
├── Dockerfile              # Multi-stage build (deps, test, runtime)
├── compose.yaml            # Orkestrasi service app dan database
├── Jenkinsfile             # Definisi pipeline CI/CD 6 stage + rollback otomatis
├── .env.example            # Template variabel lingkungan (tanpa rahasia)
└── README.md               # Dokumentasi proyek
```

## Cara Menjalankan Proyek

### 1. Konfigurasi Environment

Salin file `.env.example` menjadi `.env` dan sesuaikan nilainya (jangan pernah melakukan *commit* file `.env` ke repositori):

```bash
cp .env.example .env
```

### 2. Menjalankan dengan Docker Compose (Disarankan)

```bash
# Jalankan aplikasi dan database di background
docker compose up -d

# Cek status health setiap container
docker compose ps

# Jalankan migrasi dan seeder di dalam container app
docker compose exec app php artisan migrate --seed

# Verifikasi endpoint health
curl -i http://localhost:8000/health
```

### 3. Menjalankan Secara Lokal (Tanpa Docker)

Pastikan MySQL lokal (misalnya Laragon) menyala dan `DB_HOST=127.0.0.1` pada `.env`:

```bash
# Install dependensi PHP
composer install

# Generate application key
php artisan key:generate

# Jalankan migrasi & seeder database
php artisan migrate --seed

# Jalankan server pengembangan
php artisan serve
```

## Pengujian Otomatis

Pengujian otomatis mencakup fungsionalitas dasar, seluruh aturan bisnis (`BR-01` s.d. `BR-07`), dan pengujian konkurensi (`T-01` s.d. `T-14`).

### Menjalankan Test di Dalam Container (Sesuai Stage Pipeline)

```bash
docker build --target test -t ruangkita:test .
```

### Menjalankan Test Secara Lokal

```bash
php artisan test
```

## Daftar Endpoint API

| Method | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/` | Halaman antarmuka sederhana (kalender, form booking, daftar booking) |
| `GET` | `/health` | Mengecek status aplikasi dan koneksi database (`200` / `503`) |
| `GET` | `/api/rooms` | Mengambil daftar ruang meeting |
| `POST` | `/api/rooms` | Menambahkan ruang baru (Admin) |
| `GET` | `/api/rooms/{id}` | Melihat detail ruang |
| `PUT` | `/api/rooms/{id}` | Memperbarui data ruang (Admin) |
| `DELETE` | `/api/rooms/{id}` | Menghapus atau menonaktifkan ruang (Admin) |
| `GET` | `/api/rooms/{id}/availability?date=YYYY-MM-DD` | Mengecek slot kosong & terisi pada tanggal tertentu |
| `POST` | `/api/bookings` | Membuat booking baru (`201` sukses, `409` bentrok, `422` melanggar aturan) |
| `GET` | `/api/bookings` | Melihat daftar booking |
| `GET` | `/api/bookings/{id}` | Melihat detail booking |
| `POST` | `/api/bookings/{id}/cancel` | Membatalkan booking dan menghitung denda otomatis |
| `GET` | `/api/calendar?date=...&room_id=...` | Mengambil data kalender pemakaian ruang |

## Pipeline CI/CD & Rollback Otomatis

Setiap *push* atau *merge pull request* ke branch `main` memicu Jenkins melalui GitHub webhook dengan tahapan berikut:

1. **Checkout:** Mengambil kode terbaru dari repositori GitHub.
2. **Test:** Menjalankan `docker build --target test`. Jika ada test yang gagal, pipeline berhenti (*quality gate*).
3. **Build Image:** Membangun image runtime dengan tag `${BUILD_NUMBER}` dan `latest`.
4. **Push Image:** Mengunggah image ke Docker Hub menggunakan kredensial yang tersimpan di Jenkins.
5. **Deploy:** Menyimpan tag image aktif saat ini ke `PREVIOUS_TAG`, lalu menarik dan menjalankan image baru menggunakan `docker compose`.
6. **Smoke Test:** Memanggil endpoint `GET /health` untuk memastikan layanan merespons `HTTP 200`.

### Mekanisme Rollback Otomatis

Apabila tahap **Smoke Test** gagal (misalnya disimulasikan dengan `FORCE_UNHEALTHY=true`), blok `post { failure { ... } }` pada `Jenkinsfile` otomatis melakukan *deploy* ulang menggunakan `PREVIOUS_TAG` dan memverifikasi kembali endpoint `/health` hingga layanan pulih.

## Pembagian Peran Tim

| Anggota | Peran (Tugas Besar 1) | Peran (Tugas Besar 2 — Azure) | Tanggung Jawab Utama TB2 |
| :--- | :--- | :--- | :--- |
| **Davis** | Tech Lead / Backend | *(Isi peran TB2)* | *(Cloud Lead / IaaS / PaaS / Challenge & Tech Writer)* |
| **Fauzi** | DevOps Engineer | *(Isi peran TB2)* | *(Cloud Lead / IaaS / PaaS / Challenge & Tech Writer)* |
| **Fakhri** | Container Engineer | *(Isi peran TB2)* | *(Cloud Lead / IaaS / PaaS / Challenge & Tech Writer)* |
| **Rusydan** | QA Engineer & Tech Writer | *(Isi peran TB2)* | *(Cloud Lead / IaaS / PaaS / Challenge & Tech Writer)* |

---

## Deployment Microsoft Azure (Tugas Besar 2 — Studi Kasus K10)

Aplikasi **RuangKita** dideploy ke Microsoft Azure melalui dua jalur sekaligus (**IaaS** dan **PaaS**) serta tantangan khusus **K10 (Dua Web App: Staging & Production)**. Panduan teknis lengkap tersedia di [docs/TUGAS_BESAR_2_AZURE_GUIDE.md](docs/TUGAS_BESAR_2_AZURE_GUIDE.md).

### Cek Kesiapan Azure for Students

> Lengkapi tabel berikut dengan hasil pengecekan akun Azure for Students kelompok sebelum mulai membuat resource:

| Item | Hasil Pengecekan |
| :--- | :--- |
| **Pemilik Langganan (Cloud Lead)** | *(Isi nama anggota & email kampus)* |
| **Sisa Kredit Azure for Students** | *(Misal: \$100.00 — cek di Subscriptions → Overview)* |
| **Daftar Region yang Diizinkan** | *(Salin dari Policy → Assignments → Allowed resource deployment regions)* |
| **Region Terpilih** | *(Misal: `southeastasia` / `australiaeast` — mendukung VM, App Service, dan Flexible Server)* |
| **Ukuran VM Terpilih** | *(Misal: `Standard_B2ats_v2` / `Standard_B1s` + swap 2 GB / `Standard_B2s`)* |
| **Resource Group & Tags** | `rg-k10-ruangkita` (`kelompok=K10`, `matakuliah=komputasi-awan`) |

### Ringkasan Alamat Akses Azure

| Jalur | Resource Azure | Branch / Image | URL Akses |
| :--- | :--- | :--- | :--- |
| **A — IaaS** | `vm-k10-ruangkita` (Ubuntu + Docker Compose) | `syaidan/ruangkita:latest` | `http://<IP_PUBLIK_VM>` |
| **B — PaaS (Production)** | `web-k10-ruangkita` + `db-k10-ruangkita` | Branch `main` | `https://web-k10-ruangkita.azurewebsites.net` |
| **C — Tantangan K10 (Staging)** | `web-k10-ruangkita-staging` (Plan `asp-k10-ruangkita`) | Branch `develop` | `https://web-k10-ruangkita-staging.azurewebsites.net` |

### File Konfigurasi Azure di Repositori

* `compose.azure.yml` & `.env.azure-vm.example` — Konfigurasi Docker Compose IaaS (port 80, image Docker Hub, database internal tanpa port publik, optimasi RAM 1 GB).
* `azure/vm-setup.sh` — Skrip otomatis pembuatan swap 2 GB dan instalasi Docker Engine + Compose di Ubuntu VM.
* `azure/nginx/default` & `azure/startup.sh` — Konfigurasi Nginx kustom (`root /home/site/wwwroot/public`) dan startup command untuk Laravel di Azure App Service Linux.
* `azure/workflows/` — Template referensi workflow GitHub Actions untuk `web-k10-ruangkita` (`main`) dan `web-k10-ruangkita-staging` (`develop`).
* `docs/TUGAS_BESAR_2_AZURE_GUIDE.md` — Runbook lengkap setup Portal/CLI, skenario uji persistensi & staging, tabel perbandingan IaaS vs PaaS, dan checklist laporan PDF.
