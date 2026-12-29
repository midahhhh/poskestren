# Product Requirements Document (PRD)
## Sistem Pendukung Keputusan (SPK) Kesehatan & Triase Santri — Poskestren Al-Bahjah Cabang Bogor

| Atribut | Detail |
|---|---|
| **Nama Produk** | SPK Health & Triase Poskestren Al-Bahjah Bogor |
| **Versi Dokumen** | 1.0 (Baseline Aktual & Kontrak Produk) |
| **Acuan Arsitektur** | `AGENTS.md` (Single Source of Truth) & Implementasi PHP Stack |
| **Stack Utama** | PHP 8.x, MySQL/MariaDB (`poskestren_albahjah`), Tailwind CSS, Lucide Icons |
| **Target Deployment** | Lokal (XAMPP/Apache) & Cloud Serverless (Vercel PHP Runtime + Cloud MySQL SSL) |

---

## 1. Ringkasan Eksekutif

**SPK Health & Triase Poskestren Al-Bahjah Bogor** adalah aplikasi web terintegrasi untuk mengelola layanan kesehatan santri di lingkungan Pondok Pesantren Al-Bahjah Cabang Bogor. Sistem ini menggabungkan **triase klinis berbasis metode Simple Additive Weighting (SAW)**, **mekanisme Emergency Override**, **Rekam Medis Elektronik (RME/SOAP)**, **pelayanan farmasi dengan pemotongan stok transaksional**, **portal pemantauan wali santri**, serta **pelaporan resmi Poskestren**.

Tujuan utamanya adalah memastikan santri dengan kondisi paling kritis ditangani lebih dahulu secara objektif dan transparan, sambil menjaga keterhubungan informasi antara tim medis, farmasi, pengurus asrama, dan orang tua/wali santri.

---

## 2. Latar Belakang, Masalah, & Tujuan

### 2.1 Masalah yang Diselesaikan
1. **Antrean berbasis urutan datang (FIFO) berisiko secara klinis**: Santri dengan demam tinggi, sesak napas, atau komorbid berat berisiko tertunda penanganannya jika datang setelah kasus ringan.
2. **Pencatatan terfragmentasi**: Data triase, pemeriksaan dokter, status rawat inap/rujukan RS, resep obat, dan mutasi stok farmasi sulit ditelusuri jika masih manual atau terpisah.
3. **Keterbatasan visibilitas wali santri**: Orang tua/wali membutuhkan informasi kondisi kesehatan anak, status penanganan, dan komunikasi cepat dengan poskestren tanpa mengganggu operasional ruang periksa.
4. **Kepatuhan administrasi & pelaporan**: Poskestren membutuhkan surat keterangan istirahat belajar, surat rujukan RS, surat pulih, serta laporan berkala harian/mingguan/bulanan yang siap cetak dan ekspor.

### 2.2 Tujuan Produk & Indikator Keberhasilan (KPI)
- **Prioritas Triase Akurat**: 100% kunjungan aktif memiliki skor SAW (`0.0000–1.0000`) dan klasifikasi prioritas (`P1`, `P2`, `P3`), dengan kemampuan *Emergency Override* instan tanpa terhalang perhitungan matematis.
- **Integritas Stok Obat**: 0 selisih stok akibat transaksi resep ganda/parsial berkat pemotongan stok berbasis transaksi database atomik (`FOR UPDATE`).
- **Transparansi Layanan Wali**: Wali santri dapat memantau status penanganan dan riwayat obat anak secara mandiri dengan bahasa non-teknis yang mudah dipahami.
- **Kesiapan Laporan Operasional**: Ekspor CSV dan cetak dokumen surat resmi dapat dihasilkan langsung dalam satu klik sesuai rentang tanggal.

### 2.3 Non-Goals (Di Luar Ruang Lingkup Saat Ini)
- Integrasi langsung dengan BPJS / SATUSEHAT Kemenkes / bridging SIMRS eksternal secara API real-time.
- Pembayaran kasir / penagihan tagihan medis komersial (layanan berfokus pada fasilitas kesehatan internal pesantren).
- Aplikasi native mobile (iOS/Android); akses mobile dilayani melalui antarmuka web responsif.

---

## 3. Pengguna Target & Matriks Hak Akses (RBAC)

| Role | Deskripsi Pengguna | Halaman Utama | Modul yang Dapat Diakses | Batasan Akses |
|---|---|---|---|---|
| **Guest (Publik)** | Pengunjung umum, musyrif, calon pengguna | `index.php` | Beranda publik, info alur 4 tahap, pratinjau antrean termasking, transparansi SAW, chat CS/AI (`api_chat.php`) | Tidak melihat identitas lengkap pasien maupun data rekam medis |
| **Wali / Santri (`santri_wali`)** | Orang tua/wali santri atau santri (via NIS) | `wali.php` (juga `portal.php`) | Pantau status aktif anak, terjemahan hasil skrining ramah wali, riwayat kunjungan & resep, notifikasi wali, tautan WhatsApp hotline, chat CS | Dilarang masuk ke dashboard internal staf/medis (`header.php` me-redirect ke `wali.php`) |
| **Petugas Kesehatan (`petugas_kesehatan`)** | Dokter pemeriksa & perawat/nakes | `dashboard_dokter.php` | Dashboard Dokter, Rekam Medis EMR/SOAP (`rekam_medis.php`), rujukan cepat, penetapan sembuh, cetak surat sakit/rujukan/pulih, lisensi perangkat (`lisensi.php`), serta akses operasional triase/master sesuai otorisasi modul | Diblokir dari modul farmasi (`dashboard_farmasi.php`, `farmasi.php`) dan arsip admin (`rekam_medis_admin.php`, `dokter.php`) |
| **Petugas Farmasi (`petugas_farmasi`)** | Apoteker / petugas obat | `dashboard_farmasi.php` | Dashboard Farmasi, antrean resep dokter, penyerahan resep atomik, manajemen master & restock obat, log mutasi, `lisensi.php` | Diblokir dari `triase.php`, `nakes.php`, `kriteria_saw.php`, `dokter.php`, `dashboard_dokter.php`, `farmasi.php` |
| **Administrator (`admin`)** | Koordinator Poskestren / Dokter Penanggung Jawab | `dashboard.php` | Akses penuh seluruh modul: `dashboard.php`, `dokter.php`, `triase.php`, `rekam_medis_admin.php`, `farmasi.php`, `santri.php`, `nakes.php`, `kriteria_saw.php`, `laporan.php`, `lisensi.php`, `wali.php` | — |

---

## 4. Arsitektur Sistem & Standar Antarmuka

### 4.1 Arsitektur Aplikasi
- **Entry & Routing**:
  - Mode lokal (XAMPP): Akses langsung ke file `.php` di root proyek.
  - Mode serverless (Vercel): `vercel.json` mengarahkan seluruh request non-aset ke `api/index.php` yang memblokir file sensitif (`koneksi.php`, `.env`, `.sql`, `.md`, installer/diagnostik) dan mencegah *directory traversal*.
- **Koneksi & Helper Terpusat (`koneksi.php`)**:
  - Memuat konfigurasi `.env` / environment variable server (`DB_HOST`, `DB_USER`, `DB_PASSWORD`, `DB_NAME`, `DB_PORT`, opsi SSL `DB_SSL`).
  - Menyediakan helper keamanan (CSRF, login throttling), format tanggal Indonesia, badge triase aksesibel, mesin SAW terpusat (`jalankan_kalkulasi_saw`), serta manajemen lisensi & sesi multi-device.
- **Layout Shell (`header.php`, `footer.php`, `motion_head.php`)**:
  - Sidebar responsif berbasis role (`#0B3D2E`), header halaman konsisten, flash message, dan dukungan mode cetak (`@media print` menyembunyikan sidebar/header navigasi).

### 4.2 Standar Palet Warna & Aksesibilitas UI
| Token | Hex | Peruntukan |
|---|---|---|
| Primary Green | `#16845B` | Tombol utama, navigasi aktif, aksen positif |
| Deep Green | `#0B3D2E` | Sidebar, teks heading utama berbobot |
| Warm Yellow | `#F4C542` | Indikator triase sedang (`P2_Mendesak`) |
| Emergency Red | `#D64545` | Indikator gawat darurat (`P1_Gawat_Darurat`), tombol *Emergency Override* |
| White | `#FFFFFF` | Kartu, kontainer tabel, modal |
| Background | `#F5F8F6` / `#f0f4f2` | Latar belakang aplikasi |
| Text Primary | `#182923` | Teks utama |
| Muted Text | `#64756D` | Teks sekunder, label tabel, timestamp |
| Border | `#DCE7E0` | Garis pembatas kartu, tabel, input |

> **Aturan Aksesibilitas Klinis**: Status prioritas tidak boleh hanya dibedakan oleh warna. Setiap badge triase wajib memuat **Warna + Label Teks Tegas + Indikator Visual/Ikon** (contoh: `P1 - Darurat`, `P2 - Mendesak`, `P3 - Biasa`).

---

## 5. Kebutuhan Fungsional (Functional Requirements)

### FR-01: Beranda Publik & Asisten Virtual (`index.php`, `api_chat.php`)
- Menampilkan profil Poskestren Al-Bahjah Bogor, jam siaga 24 jam, alur pelayanan 4 tahap, dan transparansi 5 kriteria SAW.
- Menampilkan **Live Preview Antrean** dengan *masking* nama/identitas santri demi menjaga privasi medis di ruang publik.
- Menyediakan widget **Chat CS / Asisten Virtual** (`api_chat.php`) yang menyimpan percakapan ke tabel `cs_messages`, mendukung integrasi opsional Google Gemini API (`GEMINI_API_KEY`) dengan fallback *knowledge engine* lokal (menjawab antrean real-time, jam operasional, hotline darurat `082125359515`, dan penjelasan SAW).

### FR-02: Autentikasi, Keamanan Akun, & Multi-Device Licensing
- **Login Wali & Registrasi Mandiri (`login.php`, `register_wali.php`)**:
  - Wali dapat login memakai No. HP/username + kata sandi, atau login cepat menggunakan NIS santri.
  - Tab registrasi wali melakukan verifikasi otomatis terhadap NIS santri di tabel `santri` dan menautkan `user_id_wali`.
- **Login Petugas (`login_petugas.php`)**:
  - Login dengan username/alias jabatan (seperti `admin`, `nakes1`/`dokter`, `nakes2`/`perawat`, `farmasi1`/`farmasi`) atau No. HP dan kata sandi ter-hash (`password_hash` BCRYPT).
- **Pemulihan Kata Sandi (`lupa_password.php`, `reset_password.php`)**:
  - Mendukung permintaan reset kata sandi melalui token unik berbatas waktu di tabel `password_resets` (termasuk pencarian via NIS untuk wali).
- **Lisensi & Sesi Multi-Perangkat (`lisensi.php`, `koneksi.php`)**:
  - Validasi status lisensi aplikasi pada tabel `app_licenses` (`license_key`, masa berlaku, `max_devices_per_user`, `max_total_devices`).
  - Pelacakan sesi perangkat aktif di `user_device_sessions` menggunakan cookie `poskestren_device_token`, rotasi otomatis perangkat terlama bila kuota penuh, serta fitur keluar/cabut sesi perangkat jarak jauh.

### FR-03: Dashboard Operasional Terpadu per Role
- **Dashboard Admin (`dashboard.php`)**: Ringkasan total kunjungan hari ini, jumlah antrean aktif P1/P2/P3, pasien rawat inap aktif, pasien rujukan RS, obat stok kritis, jumlah pasien sembuh, tabel antrean prioritas SAW, dan panel update status rujukan.
- **Dashboard Dokter (`dashboard_dokter.php`)**: Daftar antrean siap periksa terurut prioritas SAW, aksi cepat penetapan Rujuk RS (`simpan_rujukan_cepat`) dan penetapan sembuh (`tetapkan_sembuh`), serta daftar pasien pulih & rujukan.
- **Dashboard Farmasi (`dashboard_farmasi.php`)**: Antrean resep masuk dari dokter, aksi proses/serahkan resep, serta manajemen persediaan obat cepat.

### FR-04: Master Data Santri & Tenaga Jaga (`santri.php`, `nakes.php`)
- **Master Santri (`santri.php`)**: Tambah, edit, cari, dan filter santri berdasarkan NIS unik, nama lengkap, jenis kelamin (`L`/`P`), kompleks asrama (`Putra`/`Putri`), kamar asrama, tanggal lahir, nama wali, dan No. HP wali.
- **Papan Shift Jaga (`nakes.php`)**: Menampilkan dan memperbarui (khusus Admin) penanggung jawab shift untuk posisi `dokter`, `perawat`, dan `farmasi` pada tabel `shift_jaga`.

### FR-05: Konfigurasi Kriteria & Bobot SAW (`kriteria_saw.php`)
- Menampilkan 5 kriteria klinis (`C1`–`C5`) beserta bobot persentase dan daftar sub-kriteria nilai crisp (`1–5`).
- Validasi ketat saat pembaruan bobot: **total bobot wajib tepat `100.00%`** (toleransi `0.01`).
- Tambah dan hapus sub-kriteria pada masing-masing kriteria klinis.

### FR-06: Skrining Triase & Mesin Kalkulasi SAW (`triase.php`)
- Form skrining pasien memilih santri terdaftar, keluhan utama, serta pilihan sub-kriteria `C1` s.d. `C5`.
- Auto-generate nomor antrean unik berformat `ANT-XXX`.
- Menyediakan opsi **Emergency Override (Bypass SAW)** untuk kasus kritis agar pasien langsung berstatus `P1_Gawat_Darurat` dengan skor minimal `1.0000` di urutan teratas antrean.
- Menjalankan kalkulasi SAW terpusat (`jalankan_kalkulasi_saw`) dalam transaksi database yang menyimpan nilai raw, normalisasi, dan terbobot ke `saw_nilai_pemeriksaan` serta memperbarui `kunjungan_sakit`.

### FR-07: Rekam Medis Elektronik (SOAP), Rawat Inap, Rujukan, & Surat Medis
- **Pemeriksaan Klinis (`rekam_medis.php`, `rekam_medis_admin.php`)**:
  - Pencatatan TTV: tekanan darah, suhu tubuh (°C), nadi (x/mnt), laju respirasi (RR), saturasi oksigen (SpO2), dan tingkat kesadaran.
  - Penetapan diagnosis dokter, tindakan pertama, serta keputusan tindak lanjut:
    1. `Rawat Jalan`
    2. `Rawat Inap Poskestren` (mencatat `nomor_bed` pada tabel `rawat_inap`)
    3. `Rujuk RS` (mencatat `no_rujukan`, faskes tujuan, poli tujuan, alasan rujukan, dan pendamping pada `rujukan_faskes`)
    4. `Sembuh` (menutup kunjungan `selesai` dan menutup status rawat inap menjadi `Sembuh/KBM`)
  - Pembuatan atau pembaruan resep obat dokter (`resep_obat` & `resep_obat_detail`) sekaligus dalam satu transaksi penyimpanan.
- **Penerbitan & Cetak Surat Resmi (`rekam_medis.php`)**:
  - **Surat Keterangan Istirahat Belajar (Surat Izin Sakit)** beserta lama hari istirahat.
  - **Surat Rujukan Medis Santri** ke Faskes/RS lanjutan.
  - **Surat Keterangan Selesai Perawatan / Pulih**.
- **Supervisi Rawat Inap Admin (`dokter.php`)**: Memantau pasien `Dirawat`, memperbarui catatan perkembangan harian, dan menyelesaikan status rawat inap.

### FR-08: Pelayanan Farmasi & Mutasi Stok Transaksional (`farmasi.php`, `dashboard_farmasi.php`)
- **Alur Resep**: `menunggu_proses` -> `diproses` -> `selesai` (atau `dibatalkan`).
- **Pemotongan Stok Atomik**: Saat resep diserahkan (`selesai`), sistem mengunci baris obat (`SELECT ... FOR UPDATE`), memvalidasi kecukupan `stok_sekarang >= jumlah` (rollback jika kurang), mengurangi stok obat, dan mencatat log `keluar` ke `obat_mutasi_stok`.
- **Manajemen Obat & Peringatan**: Tambah obat baru, restock/penyesuaian stok, pencatatan mutasi (`masuk`, `keluar`, `penyesuaian`, `kadaluarsa`), serta indikator stok menipis (`stok_sekarang <= stok_minimal`) dan mendekati tanggal kedaluwarsa (`exp_date`).

### FR-09: Portal Wali Santri (`wali.php`, `portal.php`)
- Menampilkan profil santri asuhan (mendukung >1 santri per wali atau pencarian NIS) dan status penanganan aktif secara real-time.
- Menerjemahkan data medis & kriteria SAW menjadi bahasa awam ramah orang tua (`ramah_wali_teks`).
- Menampilkan rincian resep obat yang diterima, riwayat kunjungan sebelumnya, notifikasi (`notifikasi_wali`), dan tombol kontak WhatsApp terisi otomatis menuju hotline Poskestren (`6282125359515`).

### FR-10: Pelaporan Resmi & Ekspor Data (`laporan.php`)
- Filter laporan berdasarkan rentang tanggal (`tgl_mulai` s.d. `tgl_selesai`, default 30 hari terakhir) untuk 3 jenis laporan:
  1. `kunjungan`: Rekapitulasi pelayanan kesehatan santri & klasifikasi triase SAW.
  2. `rujukan`: Rekapitulasi pasien rujukan ke RS/Faskes lanjutan.
  3. `obat`: Rekapitulasi mutasi dan penggunaan perbekalan farmasi.
- Penomoran surat laporan resmi otomatis (`XXX/LP-MED|LP-RJK|LP-FAR/PKT-AB/BGR/ROMAWI/TAHUN`).
- Fitur **Cetak Dokumen Resmi** (`?print=1`) dan **Unduh CSV** (`?export=csv`, kompatibel dengan Microsoft Excel).

---

## 6. Spesifikasi Mesin Keputusan Klinis (SAW Engine)

### 6.1 Kriteria & Bobot Default
Seluruh kriteria bertipe `benefit` dengan skala nilai crisp `1` sampai `5`:

| Kode | Kriteria | Bobot Default | Keterangan Klinis |
|---|---|---|---|
| `C1` | Suhu Tubuh | `30.00%` | Pengukuran suhu aksila (°C), nilai crisp 2–5 |
| `C2` | Skala Nyeri / Keparahan | `25.00%` | Skala NRS 0–10 |
| `C3` | Riwayat Komorbid | `20.00%` | Asma, gastritis akut, alergi berat, riwayat penyakit menular |
| `C4` | Durasi Sakit | `15.00%` | Mendadak akut (< 3 jam) hingga kronis/kontrol rutin |
| `C5` | Tanda Vital & Kesadaran | `10.00%` | Status kesadaran AVPU/GCS, SpO2, sesak napas |
| **Total** | | **`100.00%`** | Wajib tepat 100% pada `kriteria_saw.php` |

### 6.2 Formula Matematis
1. **Normalisasi (Benefit)**:
   $$R_{ij} = \frac{X_{ij}}{\max(X_j)}$$
   *(Nilai $\max(X_j)$ diambil dari nilai crisp maksimum pada `saw_sub_kriteria` untuk kriteria terkait, default `5.0`).*
2. **Nilai Preferensi Akhir**:
   $$V_i = \sum_{j=1}^{5} \left( W_j \times R_{ij} \right)$$
   *(Dengan $W_j = \frac{\text{bobot\_persen}_j}{100}$).*
3. **Klasifikasi Prioritas**:
   - **P1 (Gawat Darurat)**: $V_i \ge 0.80$ **atau** `is_emergency_override = 1` (skor minimal disetel menjadi `1.0000`).
   - **P2 (Mendesak)**: $0.50 \le V_i < 0.80$.
   - **P3 (Biasa)**: $V_i < 0.50$.

---

## 7. Alur Pengguna Utama (End-to-End Flow)

```mermaid
flowchart LR
    A["Santri Datang / Lapor Sakit"] --> B["Skrining Triase & Input C1-C5 (triase.php)"]
    B --> C{"Kondisi Kritis?"}
    C -- "Ya (Emergency Override)" --> D["P1 Gawat Darurat (Bypass SAW)"]
    C -- "Tidak" --> E["Kalkulasi SAW -> P1 / P2 / P3"]
    D --> F["Antrean Terurut Prioritas"]
    E --> F
    F --> G["Pemeriksaan Dokter & SOAP (rekam_medis.php)"]
    G --> H{"Keputusan Klinis"}
    H -- "Rawat Jalan" --> I["Resep Obat + Surat Izin Istirahat"]
    H -- "Rawat Inap" --> J["Catat Bed Rawat Inap Poskestren"]
    H -- "Rujuk RS" --> K["Catat Faskes + Cetak Surat Rujukan"]
    H -- "Sembuh" --> L["Status Selesai + Surat Pulih"]
    I --> M["Farmasi Proses & Potong Stok Atomik"]
    J --> M
    M --> N["Wali Pantau Status & Riwayat (wali.php)"]
    L --> N
```

---

## 8. Model Data Utama (`poskestren_albahjah`)

| Kelompok | Tabel Database | Peran Utama |
|---|---|---|
| **Pengguna & Keamanan** | `users`, `password_resets`, `audit_logs`, `app_licenses`, `user_device_sessions` | Akun multi-role, reset sandi bertoken, log aktivitas, lisensi & manajemen perangkat |
| **Santri & Shift** | `santri`, `shift_jaga`, `notifikasi_wali`, `cs_messages` | Master santri & relasi wali, jadwal shift jaga, notifikasi & chat CS/AI |
| **Triase & SAW** | `kunjungan_sakit`, `saw_kriteria`, `saw_sub_kriteria`, `saw_nilai_pemeriksaan` | Antrean sakit, bobot & skala crisp SAW, matriks keputusan & skor akhir |
| **Klinis & Perawatan** | `pemeriksaan_klinis`, `rawat_inap`, `rujukan_faskes` | TTV, diagnosis, tindakan, catatan bed rawat inap, dan surat rujukan RS |
| **Farmasi & Logistik** | `obat_kategori`, `obat`, `resep_obat`, `resep_obat_detail`, `obat_mutasi_stok` | Master obat, stok minimal/expired, resep terhubung kunjungan, dan audit mutasi |

---

## 9. Kebutuhan Non-Fungsional (NFR)

1. **Keamanan Aplikasi**:
   - Proteksi CSRF pada form autentikasi dan aksi sensitif (`verify_csrf_token`).
   - Proteksi brute-force login (blokir sementara 5 menit setelah 5 kali gagal).
   - Cookie sesi dengan `HttpOnly`, `SameSite=Lax`, `Secure` (saat HTTPS), serta `session.use_strict_mode = 1`.
   - Prepared statements (`mysqli::prepare`) untuk mencegah SQL Injection dan sanitasi output (`htmlspecialchars`) untuk mencegah XSS.
   - Pemblokiran akses langsung ke file sensitif (`.env`, `.sql`, `.md`, `koneksi.php`, `setup_database.php`, `install.php`) pada router produksi `api/index.php` dan `.htaccess`.
2. **Privasi Medis**:
   - Antrean publik di `index.php` wajib menyamarkan (masking) identitas lengkap santri.
   - Penjelasan klinis di portal wali disederhanakan tanpa memaparkan istilah administratif internal yang membingungkan.
3. **Reliabilitas & Kompatibilitas**:
   - Mendukung environment lokal XAMPP maupun Vercel Serverless (`php` dengan `/tmp` session path dan SSL MySQL cloud).
   - Antarmuka responsif untuk desktop, tablet, dan mobile dengan mode cetak dokumen siap kertas (`@media print`).

---

## 10. Catatan Sinkronisasi & Rekomendasi Penyempurnaan

Berdasarkan penelusuran kode aktual terhadap acuan `AGENTS.md`:
1. **Konsolidasi Halaman & Duplikasi Stack**:
   - Terdapat halaman dengan peran tumpang-tindih (`wali.php` vs `portal.php` dan `portal_wali.php`/`portal_santri.php`; `dashboard.php` vs `dashboard_admin.php`/`dashboard_nakes.php`) serta direktori paralel Node.js/EJS (`server.js`, `routes/`, `views/`, `services/sawEngine.js`). Perlu diputuskan pengarsipan/penghapusan file non-aktif agar pemeliharaan fokus pada satu alur PHP.
2. **Verifikasi QR Code pada Surat Izin Istirahat**:
   - `AGENTS.md` menyebut generator Surat Izin Istirahat Belajar dengan QR/kode verifikasi. Saat ini `rekam_medis.php` sudah menghasilkan dokumen cetak surat sakit, surat rujukan, dan surat pulih; perlu konfirmasi apakah kode QR verifikasi digital perlu ditambahkan pada template cetaknya.
3. **Penyederhanaan Tampilan UI**:
   - Sesuai arahan desain operasional klinis yang bersih, perlu audit konsistensi visual antar halaman agar tampilan fungsional, ringkas, dan tidak berlebihan (*over-styled*).
