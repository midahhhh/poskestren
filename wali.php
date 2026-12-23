<?php
// wali.php - Portal Informasi & Pemantauan Kesehatan Santri Khusus Wali Santri Poskestren Al-Bahjah Bogor
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'koneksi.php';
require_db();

// Proteksi akses: Wajib login
if (!isset($_SESSION['user_id'])) {
    set_flash('error', "Silakan masuk terlebih dahulu untuk mengakses Portal Wali Santri.");
    header("Location: login.php");
    exit();
}

// Jika login sebagai admin / petugas, arahkan ke dashboard internal
if (isset($_SESSION['role']) && $_SESSION['role'] !== 'santri_wali') {
    if ($_SESSION['role'] === 'petugas_kesehatan') {
        header("Location: dashboard_dokter.php");
    } elseif ($_SESSION['role'] === 'petugas_farmasi') {
        header("Location: dashboard_farmasi.php");
    } else {
        header("Location: dashboard.php");
    }
    exit();
}

$user_id   = (int)$_SESSION['user_id'];
$user_role = $_SESSION['role'] ?? 'santri_wali';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'Wali Santri');
$user_hp   = $_SESSION['no_hp'] ?? '';
$wali_auth_type = $_SESSION['auth_type'] ?? (!empty($_SESSION['santri_id']) ? 'santri' : 'user');
$wali_tok_hash  = $_SESSION['device_token_hash'] ?? '';
$wali_license   = get_active_license($conn);

// Handler kelola perangkat login wali santri (Multi-Device)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $w_act = $_POST['action'] ?? '';
    if ($w_act === 'revoke_wali_device') {
        $d_id = (int)($_POST['device_row_id'] ?? 0);
        if ($d_id > 0) {
            $st_wd = $conn->prepare("UPDATE user_device_sessions SET is_active = 0 WHERE id = ? AND auth_type = ? AND account_id = ?");
            if ($st_wd) {
                $st_wd->bind_param("isi", $d_id, $wali_auth_type, $user_id);
                $st_wd->execute();
                set_flash('success', "Perangkat tersebut telah dikeluarkan dari akun wali Anda.");
            }
        }
        header("Location: wali.php");
        exit();
    } elseif ($w_act === 'revoke_other_wali_devices') {
        if ($wali_tok_hash !== '') {
            $st_wo = $conn->prepare("UPDATE user_device_sessions SET is_active = 0 WHERE auth_type = ? AND account_id = ? AND token_hash <> ? AND is_active = 1");
            if ($st_wo) {
                $st_wo->bind_param("sis", $wali_auth_type, $user_id, $wali_tok_hash);
                $st_wo->execute();
                set_flash('success', "Semua perangkat lain berhasil dikeluarkan. Perangkat ini tetap aktif.");
            }
        }
        header("Location: wali.php");
        exit();
    }
}

$wali_devices = [];
$st_wdev = $conn->prepare("SELECT * FROM user_device_sessions WHERE auth_type = ? AND account_id = ? AND is_active = 1 AND expires_at > NOW() ORDER BY last_active DESC");
if ($st_wdev) {
    $st_wdev->bind_param("si", $wali_auth_type, $user_id);
    $st_wdev->execute();
    $res_wdev = $st_wdev->get_result();
    while ($wd_row = $res_wdev->fetch_assoc()) {
        $wali_devices[] = $wd_row;
    }
}

// 1. Ambil seluruh data santri yang diasuh oleh wali ini (atau milik santri itu sendiri bila login dengan NIS)
$daftar_anak_wali = [];
if (!empty($_SESSION['santri_id'])) {
    $sid_sess = (int)$_SESSION['santri_id'];
    $stmt_anak = $conn->prepare("SELECT * FROM santri WHERE id = ? OR nis = ? ORDER BY nama_lengkap ASC");
    $stmt_anak->bind_param("is", $sid_sess, $_SESSION['username']);
} elseif (!empty($user_hp)) {
    $stmt_anak = $conn->prepare("SELECT * FROM santri WHERE user_id_wali = ? OR no_hp_wali = ? OR nis = ? ORDER BY nama_lengkap ASC");
    $stmt_anak->bind_param("iss", $user_id, $user_hp, $_SESSION['username']);
} else {
    $stmt_anak = $conn->prepare("SELECT * FROM santri WHERE user_id_wali = ? OR nis = ? ORDER BY nama_lengkap ASC");
    $stmt_anak->bind_param("is", $user_id, $_SESSION['username']);
}
$stmt_anak->execute();
$res_anak = $stmt_anak->get_result();
while ($row_a = $res_anak->fetch_assoc()) {
    $daftar_anak_wali[$row_a['id']] = $row_a;
}

// 2. Identifikasi santri yang sedang aktif dipilih
$santri_data = null;
$nis_cari    = trim($_GET['nis'] ?? '');
$santri_id_pilih = isset($_GET['santri_id']) ? (int)$_GET['santri_id'] : 0;

if (!empty($nis_cari)) {
    // Pencarian manual via NIS
    $stmt_c = $conn->prepare("SELECT * FROM santri WHERE nis = ? LIMIT 1");
    $stmt_c->bind_param("s", $nis_cari);
    $stmt_c->execute();
    $res_c = $stmt_c->get_result();
    if ($res_c->num_rows > 0) {
        $santri_data = $res_c->fetch_assoc();
    }
} elseif ($santri_id_pilih > 0 && isset($daftar_anak_wali[$santri_id_pilih])) {
    $santri_data = $daftar_anak_wali[$santri_id_pilih];
} elseif (!empty($daftar_anak_wali)) {
    // Default ambil anak pertama dari wali
    $santri_data = reset($daftar_anak_wali);
}

// Jika santri ditemukan, kumpulkan ID anak untuk kueri status sakit
$wali_santri_ids = array_keys($daftar_anak_wali);
if ($santri_data && !in_array($santri_data['id'], $wali_santri_ids)) {
    $wali_santri_ids[] = $santri_data['id'];
}

$antrean_aktif       = null;
$klinis_aktif        = null;
$resep_detail_aktif  = [];
$rawat_aktif         = null;
$rujukan_aktif       = null;
$kunjungan_terakhir   = null;
$riwayat_kunjungan    = [];
$resep_per_kunjungan  = [];
$triase_per_kunjungan = [];
ensure_rujukan_table($conn);

if ($santri_data) {
    $sid = (int)$santri_data['id'];

    // Ambil antrean aktif terbaru (yang belum selesai / sedang dirawat / dirujuk / dalam antrean)
    $stmt_a = $conn->prepare("SELECT * FROM kunjungan_sakit 
                              WHERE santri_id = ? 
                              AND status_antrean IN ('menunggu_triase', 'pemeriksaan', 'observasi', 'rawat_inap', 'rawat_jalan', 'rujuk_faskes')
                              ORDER BY id DESC LIMIT 1");
    $stmt_a->bind_param("i", $sid);
    $stmt_a->execute();
    $res_aktif = $stmt_a->get_result();
    if ($res_aktif->num_rows > 0) {
        $antrean_aktif = $res_aktif->fetch_assoc();
        $kid = (int)$antrean_aktif['id'];

        // Detail klinis / TTV dokter
        $stmt_k = $conn->prepare("SELECT pk.*, u.nama_lengkap AS nama_nakes_pk
                                  FROM pemeriksaan_klinis pk
                                  LEFT JOIN users u ON pk.petugas_id = u.id
                                  WHERE pk.kunjungan_id = ? ORDER BY pk.id DESC LIMIT 1");
        $stmt_k->bind_param("i", $kid);
        $stmt_k->execute();
        $klinis_aktif = $stmt_k->get_result()->fetch_assoc();

        // Detail obat yang diresepkan
        $stmt_ob = $conn->prepare("SELECT rod.*, o.nama_obat, o.satuan, r.status_resep, r.catatan_resep 
                                   FROM resep_obat r 
                                   JOIN resep_obat_detail rod ON rod.resep_id = r.id 
                                   JOIN obat o ON o.id = rod.obat_id 
                                   WHERE r.kunjungan_id = ?");
        $stmt_ob->bind_param("i", $kid);
        $stmt_ob->execute();
        $res_ob = $stmt_ob->get_result();
        while ($ro = $res_ob->fetch_assoc()) {
            $resep_detail_aktif[] = $ro;
        }

        // Detail rawat inap jika ada
        $stmt_rw = $conn->prepare("SELECT * FROM rawat_inap WHERE kunjungan_id = ? ORDER BY id DESC LIMIT 1");
        $stmt_rw->bind_param("i", $kid);
        $stmt_rw->execute();
        $rawat_aktif = $stmt_rw->get_result()->fetch_assoc();

        // Detail rujukan RS jika ada
        $stmt_rj = $conn->prepare("SELECT * FROM rujukan_faskes WHERE kunjungan_id = ? ORDER BY id DESC LIMIT 1");
        if ($stmt_rj) {
            $stmt_rj->bind_param("i", $kid);
            $stmt_rj->execute();
            $rujukan_aktif = $stmt_rj->get_result()->fetch_assoc();
        }
    }

    // Riwayat kunjungan medis lengkap beserta diagnosis, tindakan, TTV, dan rujukan
    $stmt_r = $conn->prepare("SELECT k.*, pk.diagnosa_dokter, pk.tindakan_pertama, pk.rekomendasi_rawat,
                                     pk.suhu_tubuh, pk.tekanan_darah, pk.nadi, pk.laju_respirasi, pk.saturasi_oksigen, pk.tingkat_kesadaran,
                                     u.nama_lengkap AS nama_nakes_pk,
                                     r.status_resep,
                                     rf.no_rujukan, rf.faskes_tujuan, rf.poli_tujuan, rf.alasan_rujukan
                              FROM kunjungan_sakit k 
                              LEFT JOIN pemeriksaan_klinis pk ON pk.kunjungan_id = k.id 
                              LEFT JOIN users u ON pk.petugas_id = u.id
                              LEFT JOIN resep_obat r ON r.kunjungan_id = k.id 
                              LEFT JOIN rujukan_faskes rf ON rf.kunjungan_id = k.id
                              WHERE k.santri_id = ? 
                              ORDER BY k.id DESC LIMIT 12");
    $stmt_r->bind_param("i", $sid);
    $stmt_r->execute();
    $res_r = $stmt_r->get_result();
    $rk_ids = [];
    while ($row = $res_r->fetch_assoc()) {
        $riwayat_kunjungan[] = $row;
        $rk_ids[] = (int)$row['id'];
    }
    if (!empty($riwayat_kunjungan)) {
        $kunjungan_terakhir = $riwayat_kunjungan[0];
    }

    // Ambil rincian resep obat & hasil skrining triase (C1-C5) per kunjungan
    $all_kunjungan_ids = $rk_ids;
    if (!empty($antrean_aktif['id'])) {
        $all_kunjungan_ids[] = (int)$antrean_aktif['id'];
    }
    $all_kunjungan_ids = array_values(array_unique(array_filter($all_kunjungan_ids)));
    if (!empty($all_kunjungan_ids)) {
        $rk_id_str = implode(',', $all_kunjungan_ids);
        $res_rob = $conn->query("SELECT r.kunjungan_id, r.status_resep, r.catatan_resep, o.nama_obat, o.satuan, rod.jumlah, rod.dosis_instruksi
                                 FROM resep_obat r
                                 JOIN resep_obat_detail rod ON rod.resep_id = r.id
                                 JOIN obat o ON o.id = rod.obat_id
                                 WHERE r.kunjungan_id IN ($rk_id_str)");
        if ($res_rob) {
            while ($rob = $res_rob->fetch_assoc()) {
                $resep_per_kunjungan[(int)$rob['kunjungan_id']][] = $rob;
            }
        }

        $res_tri = $conn->query("SELECT sn.kunjungan_id, sk.kode_kriteria, sk.nama_kriteria, ssk.deskripsi AS sub_deskripsi, sn.nilai_raw
                                 FROM saw_nilai_pemeriksaan sn
                                 JOIN saw_kriteria sk ON sk.id = sn.kriteria_id
                                 LEFT JOIN saw_sub_kriteria ssk ON ssk.id = sn.sub_kriteria_id
                                 WHERE sn.kunjungan_id IN ($rk_id_str)
                                 ORDER BY sk.id ASC");
        if ($res_tri) {
            while ($tri = $res_tri->fetch_assoc()) {
                $tri['nama_kriteria_asli'] = $tri['nama_kriteria'];
                $tri['nama_kriteria'] = ramah_wali_kriteria($tri['kode_kriteria'] ?? '', $tri['nama_kriteria'] ?? '');
                $tri['sub_deskripsi'] = ramah_wali_teks($tri['sub_deskripsi'] ?? '');
                $triase_per_kunjungan[(int)$tri['kunjungan_id']][] = $tri;
            }
        }
    }
}

// Helper: Ubah istilah medis menjadi bahasa sederhana yang mudah dipahami orang tua
function ramah_wali_teks($teks) {
    $t = trim((string)$teks);
    if ($t === '' || $t === '-') return $t;

    $map = [
        'Normal Rendah (36.5 - 37.4 °C)'                    => 'Normal (36,5–37,4 °C)',
        'Subfebris (37.5 - 38.0 °C)'                        => 'Agak hangat / demam ringan (37,5–38,0 °C)',
        'Hipotermia (< 36.5 °C)'                            => 'Suhu tubuh terlalu rendah (< 36,5 °C)',
        'Demam Sedang (38.1 - 38.9 °C)'                     => 'Demam sedang (38,1–38,9 °C)',
        'Demam Tinggi (>= 39.0 °C)'                         => 'Demam tinggi (39,0 °C ke atas)',
        'Tidak Ada Nyeri (Skala 0)'                         => 'Tidak terasa nyeri',
        'Nyeri Ringan (Skala 1-3)'                          => 'Nyeri ringan',
        'Nyeri Sedang (Skala 4-6)'                          => 'Nyeri sedang',
        'Nyeri Berat (Skala 7-8)'                           => 'Nyeri cukup berat',
        'Nyeri Sangat Berat / Tak Tertahankan (Skala 9-10)' => 'Nyeri sangat berat',
        'Tidak Ada Riwayat Komorbid'                        => 'Tidak ada penyakit bawaan',
        'Ada Riwayat Penyakit Menular'                      => 'Ada riwayat penyakit menular',
        'Komorbid Ringan Terkontrol (Alergi Ringan)'        => 'Ada alergi ringan (terkontrol)',
        'Komorbid Sedang (Gastritis Akut / Alergi Berat)'   => 'Ada riwayat maag atau alergi berat',
        'Komorbid Berat Aktif (Asma Akut / Jantung / Kejang)' => 'Ada riwayat penyakit khusus (asma/jantung/kejang)',
        'Keluhan Berkala / Kontrol Rutin'                   => 'Kontrol rutin / keluhan ringan berulang',
        'Kronis (> 3 Hari tanpa perburukan)'                => 'Sudah lebih dari 3 hari',
        'Subakut (1 - 3 Hari)'                              => 'Sudah 1–3 hari',
        'Akut (3 - 12 Jam)'                                 => 'Baru terasa 3–12 jam',
        'Mendadak Akut (< 3 Jam dengan perburukan)'         => 'Baru muncul (< 3 jam) dan makin berat',
        'Kompos Mentis Penuh / TTV Normal'                  => 'Sadar penuh dan kondisi stabil',
        'Tanda Vital Sedikit Berubah (SpO2 93-95%)'         => 'Sadar, sedang dipantau lebih dekat',
        'Gelisah / Tampak Sangat Lemah (Verbal response)'   => 'Tampak lemas / gelisah (masih menyahut saat dipanggil)',
        'GCS < 13 / Penurunan Kesadaran (Unresponsive/Pain)' => 'Penurunan kesadaran (butuh penanganan segera)',
        'Sesak Napas Berat (RR > 30x/mnt / SpO2 < 92%)'     => 'Sesak napas berat (butuh penanganan segera)',
    ];
    if (isset($map[$t])) return $map[$t];

    // Terjemahan umum bila ada istilah medis Inggris/klinis baru dari input petugas
    $t = str_ireplace(
        ['(Verbal response)', '(Unresponsive/Pain)', '(Pain response)', 'Compos Mentis', 'Kompos Mentis', 'Subfebris', 'Hipotermia', 'Gastritis Akut', 'Komorbid', 'TTV Normal'],
        ['(masih menyahut saat dipanggil)', '(butuh penanganan segera)', '(hanya merespons rangsangan)', 'Sadar penuh', 'Sadar penuh', 'Demam ringan', 'Suhu tubuh rendah', 'Maag', 'penyakit bawaan', 'kondisi stabil'],
        $t
    );
    return trim(preg_replace('/\s+/', ' ', $t));
}

function ramah_wali_kriteria($kode, $default = '') {
    $map = [
        'C1' => 'Suhu Tubuh',
        'C2' => 'Rasa Nyeri',
        'C3' => 'Riwayat Penyakit / Alergi',
        'C4' => 'Lama Keluhan',
        'C5' => 'Kondisi Umum',
    ];
    return $map[$kode] ?? $default;
}

function ramah_wali_rawat($teks, $status = '') {
    $t = trim((string)$teks);
    if ($t === '' || $t === 'Menunggu Disposisi Dokter') {
        if ($status === 'rawat_inap') return 'Istirahat di ruang perawatan Poskestren';
        if ($status === 'rujuk_faskes') return 'Perlu dirujuk ke Rumah Sakit / Klinik';
        if ($status === 'rawat_jalan') return 'Boleh istirahat di asrama';
        return 'Belum diputuskan (masih antre periksa)';
    }
    $map = [
        'Rawat Jalan'            => 'Boleh istirahat di asrama (Rawat Jalan)',
        'Rawat Inap Poskestren'  => 'Istirahat di ruang perawatan Poskestren',
        'Rujuk RS'               => 'Perlu dirujuk ke Rumah Sakit / Klinik',
        'Rujuk RS / Faskes Lanjutan' => 'Perlu dirujuk ke Rumah Sakit / Klinik',
        'Rujuk Faskes Lanjutan'  => 'Perlu dirujuk ke Rumah Sakit / Klinik',
    ];
    return $map[$t] ?? $t;
}

// 3. Kueri ananda milik wali yang saat ini sedang dalam penanganan medis
$daftar_ananda_sakit = [];
if (!empty($wali_santri_ids)) {
    $ids_str = implode(',', array_map('intval', $wali_santri_ids));
    $sql_sakit = "SELECT k.*, s.nama_lengkap, s.nis, s.kamar_asrama, s.kompleks_asrama, s.nama_wali, s.no_hp_wali,
                         pk.diagnosa_dokter, pk.rekomendasi_rawat, pk.suhu_tubuh, pk.tekanan_darah, pk.tindakan_pertama,
                         r.status_resep
                  FROM kunjungan_sakit k
                  JOIN santri s ON s.id = k.santri_id
                  LEFT JOIN pemeriksaan_klinis pk ON pk.kunjungan_id = k.id
                  LEFT JOIN resep_obat r ON r.kunjungan_id = k.id
                  WHERE k.status_antrean IN ('menunggu_triase', 'pemeriksaan', 'observasi', 'rawat_inap', 'rawat_jalan', 'rujuk_faskes')
                  AND s.id IN ($ids_str)
                  ORDER BY k.id DESC";
    $res_sakit = $conn->query($sql_sakit);
    if ($res_sakit) {
        while ($row_sk = $res_sakit->fetch_assoc()) {
            $daftar_ananda_sakit[] = $row_sk;
        }
    }
}

// 4. Data Tim Nakes / Shift Jaga Hari Ini
$tim_jaga = [];
$res_jaga = $conn->query("SELECT * FROM shift_jaga ORDER BY id ASC");
if ($res_jaga) {
    while ($rj = $res_jaga->fetch_assoc()) {
        $tim_jaga[$rj['posisi']] = $rj;
    }
}

// Nama wali yang ditampilkan
$nama_wali_display = !empty($santri_data['nama_wali']) ? $santri_data['nama_wali'] : $user_name;

// Helper: Link WhatsApp Otomatis dengan template pesan santun & lengkap
function buat_url_wa_wali($nama, $nis, $kamar, $keluhan, $prioritas, $skor, $status) {
    $prioritas_txt = str_replace(['P1_Gawat_Darurat', 'P2_Mendesak', 'P3_Biasa'], ['P1 (Gawat Darurat)', 'P2 (Mendesak)', 'P3 (Biasa / Stabil)'], $prioritas);
    $status_txt    = ucwords(str_replace('_', ' ', $status));
    $skor_txt      = number_format((float)$skor, 3);

    $pesan = "Assalamu'alaikum Warahmatullahi Wabarakatuh,\n\n"
           . "Yth. Petugas Siaga Medis Poskestren Al-Bahjah Bogor,\n\n"
           . "Saya adalah orang tua / wali dari ananda santri:\n"
           . "• Nama Santri : " . $nama . "\n"
           . "• NIS : " . $nis . "\n"
           . "• Asrama : " . $kamar . "\n\n"
           . "Berdasarkan pantauan Portal Wali Santri, ananda tercatat sedang sakit dengan keterangan:\n"
           . "• Keluhan Utama : " . ($keluhan ?: 'Dalam pemantauan') . "\n"
           . "• Prioritas Triase : " . $prioritas_txt . " (Skor SAW: " . $skor_txt . ")\n"
           . "• Status Penanganan : " . $status_txt . "\n\n"
           . "Mohon izin bertanya mengenai perkembangan kondisi kesehatan ananda saat ini dan arahan lebih lanjut dari dokter / nakes jaga. Terima kasih atas dedikasi dan perawatannya kepada para santri.\n\n"
           . "Jazakumullahu Khairan Katsiran,\nWassalamu'alaikum Wr. Wb.";

    return "https://api.whatsapp.com/send?phone=6282125359515&text=" . rawurlencode($pesan);
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Wali Santri — Poskestren Al-Bahjah Bogor</title>
    <!-- Google Fonts: Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'deep-green': '#0B3D2E',
                        'primary-green': '#16845B',
                        'light-green': '#E8F5EE',
                        'warm-yellow': '#F4C542',
                        'emergency-red': '#D64545',
                        'app-bg': '#F5F8F6',
                        'card-bg': '#FFFFFF',
                        'border-color': '#DCE7E0',
                        'text-main': '#182923',
                        'text-muted': '#64756D',
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        mono: ['JetBrains Mono', 'monospace'],
                    }
                }
            }
        }
    </script>
    <style>
        body {
            background-color: #F5F8F6;
            color: #182923;
            font-family: 'Inter', sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: #F5F8F6;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #DCE7E0;
            border-radius: 9999px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #16845B;
        }
    </style>
<?php include_once __DIR__ . '/motion_head.php'; ?>
</head>
<body class="min-h-screen flex flex-col bg-app-bg text-text-main selection:bg-primary-green selection:text-white">

    <!-- HEADER PORTAL WALI -->
    <header class="bg-white border-b border-border-color sticky top-0 z-40">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-3">
            <a href="wali.php" class="flex items-center gap-2.5 min-w-0">
                <div class="w-9 h-9 rounded-lg pk-logo-badge p-0.5 flex items-center justify-center">
                    <img src="assets/img/logo-albahjah-bogor.png" alt="Logo Al-Bahjah Bogor">
                </div>
                <div class="min-w-0">
                    <div class="font-bold text-sm text-deep-green leading-tight truncate">Portal Wali Santri</div>
                    <div class="text-[11px] text-text-muted leading-tight truncate">Poskestren Al-Bahjah Bogor</div>
                </div>
            </a>

            <div class="flex items-center gap-2.5">
                <?php if (count($daftar_anak_wali) > 1): ?>
                <form method="GET" action="wali.php" class="hidden sm:block">
                    <select name="santri_id" onchange="this.form.submit()"
                            class="text-xs font-medium bg-app-bg border border-border-color rounded-lg px-2.5 py-1.5 text-deep-green focus:outline-none focus:border-primary-green cursor-pointer">
                        <?php foreach ($daftar_anak_wali as $ak_id => $ak_data): ?>
                        <option value="<?= $ak_id; ?>" <?= ($santri_data && $santri_data['id'] == $ak_id) ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($ak_data['nama_lengkap']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <?php endif; ?>

                <span class="hidden sm:inline text-xs font-semibold text-deep-green pl-2 border-l border-border-color">
                    <?= htmlspecialchars($nama_wali_display); ?>
                </span>

                <button type="button" data-pk-theme-toggle="1" onclick="window.pkToggleTheme()" class="hidden sm:inline-flex pk-theme-btn" title="Ganti Tema Terang/Gelap">
                    <span>Gelap</span>
                </button>

                <button type="button" onclick="document.getElementById('modal-perangkat-wali').classList.remove('hidden')"
                        class="hidden sm:inline-flex px-2.5 py-1.5 rounded-lg border border-border-color hover:bg-app-bg text-xs font-medium text-text-main transition">
                    Perangkat (<?= count($wali_devices); ?>)
                </button>

                <a href="logout.php"
                   onclick="return confirm('Keluar dari Portal Wali?')"
                   class="hidden sm:inline-flex px-3 py-1.5 rounded-lg border border-border-color hover:border-red-200 hover:bg-red-50 hover:text-emergency-red text-xs font-medium text-text-muted transition">
                    Keluar
                </a>

                <div class="sm:hidden flex items-center gap-1.5">
                    <button type="button" data-pk-theme-toggle="1" data-pk-theme-compact="1" onclick="window.pkToggleTheme()" class="pk-theme-btn" title="Ganti Tema Terang/Gelap"></button>
                    <button type="button" onclick="document.getElementById('mobile-nav-wali').classList.toggle('hidden')"
                            class="p-1.5 rounded-lg border border-border-color text-deep-green" aria-label="Menu">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                </div>
            </div>
        </div>

        <div id="mobile-nav-wali" class="hidden sm:hidden px-4 py-3 border-t border-border-color bg-white space-y-2 text-xs">
            <div class="font-semibold text-deep-green"><?= htmlspecialchars($nama_wali_display); ?></div>
            <?php if (count($daftar_anak_wali) > 1): ?>
            <form method="GET" action="wali.php">
                <select name="santri_id" onchange="this.form.submit()"
                        class="w-full text-xs bg-app-bg border border-border-color rounded-lg px-2.5 py-2 text-deep-green">
                    <?php foreach ($daftar_anak_wali as $ak_id => $ak_data): ?>
                    <option value="<?= $ak_id; ?>" <?= ($santri_data && $santri_data['id'] == $ak_id) ? 'selected' : ''; ?>>
                        <?= htmlspecialchars($ak_data['nama_lengkap']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php endif; ?>
            <div class="flex items-center gap-2 pt-1">
                <button type="button" onclick="document.getElementById('modal-perangkat-wali').classList.remove('hidden')"
                        class="flex-1 py-1.5 rounded-lg border border-border-color text-deep-green font-medium">
                    Perangkat (<?= count($wali_devices); ?>)
                </button>
                <a href="logout.php" onclick="return confirm('Keluar dari Portal Wali?')"
                   class="px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 text-emergency-red font-medium">
                    Keluar
                </a>
            </div>
        </div>
    </header>

    <main class="flex-1 w-full max-w-5xl mx-auto px-4 sm:px-6 py-6 space-y-5">

        <?php if ($flash_sukses = get_flash('success')): ?>
        <div class="px-4 py-3 rounded-lg border bg-emerald-50 border-emerald-200 text-primary-green text-xs font-medium flex items-center justify-between">
            <span><?= htmlspecialchars($flash_sukses); ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="text-base leading-none font-bold">&times;</button>
        </div>
        <?php elseif ($flash_gagal = get_flash('error')): ?>
        <div class="px-4 py-3 rounded-lg border bg-red-50 border-red-200 text-emergency-red text-xs font-medium flex items-center justify-between">
            <span><?= htmlspecialchars($flash_gagal); ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="text-base leading-none font-bold">&times;</button>
        </div>
        <?php endif; ?>

        <!-- PENCARIAN NIS & KONTAK POSKESTREN -->
        <div class="bg-white border border-border-color rounded-xl p-4 sm:p-5 space-y-3">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <form method="GET" action="wali.php" class="flex flex-1 gap-2">
                    <input type="text" name="nis" value="<?= htmlspecialchars($nis_cari); ?>"
                           placeholder="Cari santri dengan NIS (contoh: 2024-AB-0192)"
                           class="flex-1 px-3 py-2 rounded-lg bg-[#f8faf9] text-xs font-mono text-text-main placeholder-slate-400 border border-border-color focus:outline-none focus:border-primary-green focus:bg-white">
                    <button type="submit" class="px-4 py-2 rounded-lg bg-primary-green hover:bg-deep-green text-white font-semibold text-xs transition shrink-0">
                        Cari
                    </button>
                </form>

                <div class="flex items-center gap-2 text-xs shrink-0">
                    <a href="https://wa.me/6282125359515?text=Assalamu%27alaikum%20Poskestren%20Al-Bahjah,%20saya%20wali%20santri%20ingin%20berkonsultasi."
                       target="_blank"
                       class="px-3 py-2 rounded-lg border border-border-color hover:bg-app-bg text-deep-green font-semibold transition">
                        WhatsApp Poskestren
                    </a>
                    <a href="tel:082125359515" class="px-3 py-2 rounded-lg border border-border-color hover:bg-app-bg text-text-muted font-mono transition">
                        082125359515
                    </a>
                </div>
            </div>

            <?php if (!empty($daftar_anak_wali)): ?>
            <div class="flex flex-wrap items-center gap-2 text-xs pt-2 border-t border-border-color">
                <span class="text-text-muted">Santri terdaftar:</span>
                <?php foreach ($daftar_anak_wali as $child): ?>
                <a href="wali.php?santri_id=<?= $child['id']; ?>#ananda"
                   class="px-2.5 py-1 rounded-md border text-xs transition <?= ($santri_data && $santri_data['id'] == $child['id']) ? 'bg-primary-green text-white border-primary-green font-semibold' : 'bg-app-bg text-deep-green border-border-color hover:bg-emerald-50'; ?>">
                    <?= htmlspecialchars($child['nama_lengkap']); ?> <span class="font-mono opacity-80">(<?= htmlspecialchars($child['nis']); ?>)</span>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($santri_data): ?>
        <?php
            $is_sudah_sembuh = (!$antrean_aktif && $kunjungan_terakhir && $kunjungan_terakhir['status_antrean'] === 'selesai');
            $tahap_map = [
                'menunggu_triase' => 'Menunggu Pemeriksaan Dokter',
                'pemeriksaan'     => 'Sedang Diperiksa Dokter',
                'observasi'       => 'Dalam Observasi Poskestren',
                'rawat_inap'      => 'Rawat Inap Poskestren',
                'rawat_jalan'     => 'Rawat Jalan',
                'rujuk_faskes'    => 'Dirujuk ke RS / Faskes Lanjutan',
            ];
        ?>
        <!-- IDENTITAS SANTRI & KONDISI MEDIS -->
        <section id="ananda" class="bg-white border border-border-color rounded-xl overflow-hidden">
            <div class="px-5 py-4 border-b border-border-color flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-base sm:text-lg font-bold text-deep-green"><?= htmlspecialchars($santri_data['nama_lengkap']); ?></h1>
                        <span class="px-2 py-0.5 rounded text-[11px] font-mono font-semibold bg-app-bg text-primary-green border border-border-color">
                            <?= htmlspecialchars($santri_data['nis']); ?>
                        </span>
                    </div>
                    <p class="text-xs text-text-muted mt-1">
                        <?= $santri_data['jenis_kelamin'] === 'L' ? 'Putra' : 'Putri'; ?> &bull;
                        <?= htmlspecialchars($santri_data['kamar_asrama'] ?? '-'); ?> (<?= htmlspecialchars($santri_data['kompleks_asrama'] ?? '-'); ?>) &bull;
                        Wali: <?= htmlspecialchars($santri_data['nama_wali'] ?? '-'); ?>
                    </p>
                </div>

                <div class="text-left sm:text-right">
                    <?php if ($antrean_aktif): ?>
                        <div class="flex flex-wrap items-center sm:justify-end gap-1.5">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold bg-red-50 text-emergency-red border border-red-200">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                                <span><?= $antrean_aktif['status_antrean'] === 'rujuk_faskes' ? 'Sedang Sakit (Dirujuk RS)' : 'Sedang Sakit'; ?></span>
                            </span>
                            <?= badge_triase($antrean_aktif['tingkat_prioritas'], $antrean_aktif['skor_saw_akhir']); ?>
                        </div>
                        <div class="text-[11px] text-text-muted mt-1">
                            <?= htmlspecialchars($tahap_map[$antrean_aktif['status_antrean']] ?? 'Dalam penanganan'); ?>
                            <?php if (!empty($rujukan_aktif['faskes_tujuan'])): ?>
                                &mdash; <strong class="text-emergency-red"><?= htmlspecialchars($rujukan_aktif['faskes_tujuan']); ?></strong>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($is_sudah_sembuh): ?>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold bg-emerald-50 text-primary-green border border-emerald-200">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            <span>Sudah Sembuh (Sehat)</span>
                        </span>
                        <div class="text-[11px] text-text-muted mt-1">
                            Dinyatakan sembuh oleh <?= htmlspecialchars($kunjungan_terakhir['dokter_pemeriksa'] ?: 'Dokter Poskestren'); ?>
                            <?= !empty($kunjungan_terakhir['tanggal_selesai']) ? ' (' . tgl_indo($kunjungan_terakhir['tanggal_selesai'], false) . ')' : ''; ?>
                        </div>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold bg-emerald-50 text-primary-green border border-emerald-200">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            <span>Sehat</span>
                        </span>
                        <div class="text-[11px] text-text-muted mt-1">Tidak ada catatan sakit aktif</div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($antrean_aktif): ?>
            <?php
                $triase_aktif_map = [];
                foreach ($triase_per_kunjungan[(int)$antrean_aktif['id']] ?? [] as $tr_a) {
                    $triase_aktif_map[$tr_a['kode_kriteria']] = $tr_a['sub_deskripsi'] ?? '';
                }
                $suhu = (float)($klinis_aktif['suhu_tubuh'] ?? 0);
                $tensi_val = trim((string)($klinis_aktif['tekanan_darah'] ?? ''));
                $nadi_val  = (int)($klinis_aktif['nadi'] ?? 0);
                $spo2_val  = (int)($klinis_aktif['saturasi_oksigen'] ?? 0);
                $c1_txt = $triase_aktif_map['C1'] ?? '';
                $c2_txt = $triase_aktif_map['C2'] ?? '';
                $c4_txt = $triase_aktif_map['C4'] ?? '';
                $c5_txt = $triase_aktif_map['C5'] ?? '';

                $cell1_label = 'Suhu Tubuh';
                $cell1_val   = $suhu > 0 ? number_format($suhu, 1, ',', '.') . ' °C' : ($c1_txt !== '' ? $c1_txt : 'Belum dicek');

                if ($tensi_val !== '') {
                    $cell2_label = 'Tekanan Darah';
                    $cell2_val   = $tensi_val;
                } elseif ($c2_txt !== '') {
                    $cell2_label = 'Rasa Nyeri';
                    $cell2_val   = $c2_txt;
                } else {
                    $cell2_label = 'Tekanan Darah';
                    $cell2_val   = 'Belum dicek';
                }

                if ($nadi_val > 0) {
                    $cell3_label = 'Denyut Nadi';
                    $cell3_val   = $nadi_val . ' kali/menit';
                } elseif ($c4_txt !== '') {
                    $cell3_label = 'Lama Keluhan';
                    $cell3_val   = $c4_txt;
                } else {
                    $cell3_label = 'Denyut Nadi';
                    $cell3_val   = 'Belum dicek';
                }

                if ($spo2_val > 0) {
                    $cell4_label = 'Kadar Oksigen';
                    $cell4_val   = $spo2_val . '%';
                } else {
                    $cell4_label = 'Kondisi Umum';
                    $cell4_val   = $c5_txt !== '' ? $c5_txt : 'Sedang dipantau';
                }

                $diag_raw_aktif = trim((string)($klinis_aktif['diagnosa_dokter'] ?? ''));
                $diag_aktif_txt = ($diag_raw_aktif !== '' && $diag_raw_aktif !== '-')
                    ? $diag_raw_aktif
                    : (!empty($antrean_aktif['catatan_dokter']) ? $antrean_aktif['catatan_dokter'] : 'Belum diperiksa dokter');
                $dokter_aktif_txt = !empty($antrean_aktif['dokter_pemeriksa'])
                    ? $antrean_aktif['dokter_pemeriksa']
                    : (!empty($klinis_aktif['nama_nakes_pk']) ? $klinis_aktif['nama_nakes_pk'] : 'Tim Medis Poskestren');
                $tindakan_aktif_txt = trim((string)($klinis_aktif['tindakan_pertama'] ?? ''));
                $rekomendasi_aktif_txt = ramah_wali_rawat($klinis_aktif['rekomendasi_rawat'] ?? '', $antrean_aktif['status_antrean'] ?? '');
            ?>
            <div id="status-klinis" class="p-5 space-y-4 text-xs">
                <div class="border border-border-color rounded-lg divide-y divide-border-color">
                    <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-border-color">
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted">Nomor Antrean &amp; Waktu Datang</div>
                            <div class="font-semibold text-deep-green mt-0.5"><span class="font-mono"><?= htmlspecialchars($antrean_aktif['no_antrean'] ?? '-'); ?></span> &bull; <?= tgl_indo($antrean_aktif['tanggal_berobat']); ?></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted">Ditangani Oleh</div>
                            <div class="font-semibold text-deep-green mt-0.5"><?= htmlspecialchars($dokter_aktif_txt); ?></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted">Rencana Perawatan</div>
                            <div class="font-semibold text-primary-green mt-0.5"><?= htmlspecialchars($rekomendasi_aktif_txt); ?></div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 divide-y sm:divide-y-0 sm:divide-x divide-border-color">
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted">Keluhan Anak</div>
                            <div class="font-medium text-text-main mt-0.5"><?= htmlspecialchars($antrean_aktif['keluhan_utama'] ?: '-'); ?></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted">Hasil Pemeriksaan Dokter</div>
                            <div class="font-bold text-deep-green mt-0.5"><?= htmlspecialchars($diag_aktif_txt); ?></div>
                        </div>
                    </div>

                    <?php if (($tindakan_aktif_txt !== '' && $tindakan_aktif_txt !== '-') || $rujukan_aktif): ?>
                    <div class="p-3 space-y-1">
                        <?php if ($tindakan_aktif_txt !== '' && $tindakan_aktif_txt !== '-'): ?>
                        <div>
                            <span class="text-text-muted">Penanganan:</span>
                            <span class="font-medium text-text-main"><?= htmlspecialchars($tindakan_aktif_txt); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($rujukan_aktif): ?>
                        <div class="text-emergency-red font-medium">
                            Dirujuk ke: <?= htmlspecialchars($rujukan_aktif['faskes_tujuan']); ?> (<?= htmlspecialchars($rujukan_aktif['poli_tujuan']); ?>) &mdash; <?= htmlspecialchars($rujukan_aktif['alasan_rujukan']); ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-border-color bg-app-bg/50">
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted"><?= htmlspecialchars($cell1_label); ?></div>
                            <div class="font-semibold text-deep-green mt-0.5"><?= htmlspecialchars($cell1_val); ?></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted"><?= htmlspecialchars($cell2_label); ?></div>
                            <div class="font-semibold text-deep-green mt-0.5"><?= htmlspecialchars($cell2_val); ?></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted"><?= htmlspecialchars($cell3_label); ?></div>
                            <div class="font-semibold text-deep-green mt-0.5"><?= htmlspecialchars($cell3_val); ?></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted"><?= htmlspecialchars($cell4_label); ?></div>
                            <div class="font-semibold text-deep-green mt-0.5"><?= htmlspecialchars($cell4_val); ?></div>
                        </div>
                    </div>
                </div>

                <?php if (!empty($resep_detail_aktif)): ?>
                <div class="border border-border-color rounded-lg overflow-hidden">
                    <div class="px-3 py-2 bg-app-bg border-b border-border-color font-semibold text-deep-green">Resep Obat</div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="border-b border-border-color text-text-muted">
                                    <th class="py-2 px-3">Nama Obat</th>
                                    <th class="py-2 px-3 text-center">Jumlah</th>
                                    <th class="py-2 px-3">Aturan Pakai</th>
                                    <th class="py-2 px-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border-color">
                                <?php foreach ($resep_detail_aktif as $r_item): ?>
                                <tr>
                                    <td class="py-2 px-3 font-semibold text-deep-green"><?= htmlspecialchars($r_item['nama_obat']); ?></td>
                                    <td class="py-2 px-3 text-center font-mono"><?= (int)$r_item['jumlah']; ?> <?= htmlspecialchars($r_item['satuan'] ?? ''); ?></td>
                                    <td class="py-2 px-3"><?= htmlspecialchars($r_item['dosis_instruksi'] ?: 'Sesuai instruksi nakes'); ?></td>
                                    <td class="py-2 px-3 text-center"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $r_item['status_resep'] ?? 'Diberikan'))); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                    <button type="button" onclick="bukaModalDiagnosis(<?= (int)$antrean_aktif['id']; ?>)"
                            class="px-3.5 py-2 rounded-lg bg-deep-green hover:bg-primary-green text-white font-semibold transition">
                        Lihat Detail Lengkap
                    </button>
                    <a href="<?= buat_url_wa_wali($santri_data['nama_lengkap'], $santri_data['nis'], $santri_data['kamar_asrama'], $antrean_aktif['keluhan_utama'], $antrean_aktif['tingkat_prioritas'], $antrean_aktif['skor_saw_akhir'], $antrean_aktif['status_antrean']); ?>"
                       target="_blank"
                       class="px-3.5 py-2 rounded-lg border border-border-color hover:bg-app-bg text-primary-green font-semibold transition">
                        Tanya Petugas (WhatsApp)
                    </a>
                </div>
            </div>

            <?php elseif ($is_sudah_sembuh): ?>
            <?php
                $diag_last_raw = trim((string)($kunjungan_terakhir['diagnosa_dokter'] ?? ''));
                $diag_last_txt = ($diag_last_raw !== '' && $diag_last_raw !== '-')
                    ? $diag_last_raw
                    : (!empty($kunjungan_terakhir['catatan_dokter']) ? $kunjungan_terakhir['catatan_dokter'] : 'Pemulihan keluhan: ' . ($kunjungan_terakhir['keluhan_utama'] ?: '-'));
                $tind_last_raw = trim((string)($kunjungan_terakhir['tindakan_pertama'] ?? ''));
                $tind_last_txt = ($tind_last_raw !== '' && $tind_last_raw !== '-') ? $tind_last_raw : ($kunjungan_terakhir['rekomendasi_rawat'] ?: 'Rawat Jalan');
                $last_tri_c1 = '';
                foreach ($triase_per_kunjungan[(int)$kunjungan_terakhir['id']] ?? [] as $tr_l) {
                    if ($tr_l['kode_kriteria'] === 'C1') $last_tri_c1 = $tr_l['sub_deskripsi'] ?? '';
                }
                $ttv_last_txt = !empty($kunjungan_terakhir['suhu_tubuh'])
                    ? $kunjungan_terakhir['suhu_tubuh'] . '°C / ' . ($kunjungan_terakhir['tekanan_darah'] ?: 'TD Normal')
                    : ($last_tri_c1 !== '' ? $last_tri_c1 : 'Kondisi vital stabil');
            ?>
            <div class="p-5 space-y-3 text-xs">
                <div class="border border-border-color rounded-lg divide-y divide-border-color">
                    <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-border-color">
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted">Hasil Pemeriksaan Terakhir</div>
                            <div class="font-bold text-deep-green mt-0.5"><?= htmlspecialchars($diag_last_txt); ?></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] text-text-muted">Perawatan yang Diberikan</div>
                            <div class="font-medium text-text-main mt-0.5"><?= htmlspecialchars($tind_last_txt); ?></div>
                        </div>
                        <div class="p-3 flex items-center justify-between gap-2">
                            <div>
                                <div class="text-[11px] text-text-muted">Kondisi Fisik Terakhir</div>
                                <div class="font-semibold text-deep-green mt-0.5"><?= htmlspecialchars($ttv_last_txt); ?></div>
                            </div>
                            <button type="button" onclick="bukaModalDiagnosis(<?= (int)$kunjungan_terakhir['id']; ?>)"
                                    class="px-3 py-1.5 rounded-lg border border-border-color hover:bg-app-bg text-deep-green font-semibold shrink-0">
                                Detail
                            </button>
                        </div>
                    </div>
                    <?php if (!empty($kunjungan_terakhir['catatan_dokter'])): ?>
                    <div class="p-3 bg-app-bg/50 text-text-main">
                        <span class="font-semibold text-deep-green">Keterangan Dokter:</span> <?= htmlspecialchars($kunjungan_terakhir['catatan_dokter']); ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php else: ?>
            <div class="px-5 py-4 text-xs text-text-muted">
                Tidak ada kunjungan sakit aktif di Poskestren saat ini.
            </div>
            <?php endif; ?>
        </section>

        <!-- RIWAYAT KUNJUNGAN & DIAGNOSIS -->
        <section id="riwayat-medis" class="bg-white border border-border-color rounded-xl overflow-hidden">
            <div class="px-5 py-3.5 border-b border-border-color flex items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-deep-green">Riwayat Kunjungan &amp; Pemeriksaan</h2>
                <span class="text-xs text-text-muted"><?= count($riwayat_kunjungan); ?> catatan</span>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-app-bg text-deep-green font-semibold border-b border-border-color">
                            <th class="py-2.5 px-4">Tanggal</th>
                            <th class="py-2.5 px-4">Keluhan</th>
                            <th class="py-2.5 px-4">Diagnosis &amp; Tindakan Dokter</th>
                            <th class="py-2.5 px-4">TTV</th>
                            <th class="py-2.5 px-4">Status</th>
                            <th class="py-2.5 px-4 text-right">Rincian</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-color text-text-main">
                        <?php if (!empty($riwayat_kunjungan)): ?>
                            <?php foreach ($riwayat_kunjungan as $rk):
                                $diag_rk = trim((string)($rk['diagnosa_dokter'] ?? ''));
                                $tind_rk = trim((string)($rk['tindakan_pertama'] ?? ''));
                                if ($diag_rk !== '' && $diag_rk !== '-') {
                                    $diag_rk_show = $diag_rk;
                                } elseif (!empty($rk['catatan_dokter'])) {
                                    $diag_rk_show = $rk['catatan_dokter'];
                                } elseif ($rk['status_antrean'] === 'menunggu_triase') {
                                    $diag_rk_show = 'Menunggu Pemeriksaan Dokter';
                                } elseif ($rk['status_antrean'] === 'selesai') {
                                    $diag_rk_show = 'Pemulihan Keluhan: ' . $rk['keluhan_utama'];
                                } else {
                                    $diag_rk_show = 'Dalam evaluasi dokter';
                                }
                                $rk_tri_c1 = '';
                                foreach ($triase_per_kunjungan[(int)$rk['id']] ?? [] as $tr_rk) {
                                    if ($tr_rk['kode_kriteria'] === 'C1') $rk_tri_c1 = $tr_rk['sub_deskripsi'] ?? '';
                                }
                                $ttv_rk_show = !empty($rk['suhu_tubuh'])
                                    ? $rk['suhu_tubuh'] . '°C / ' . ($rk['tekanan_darah'] ?: 'TD Normal')
                                    : ($rk_tri_c1 !== '' ? $rk_tri_c1 : '-');
                            ?>
                            <tr class="hover:bg-app-bg/50">
                                <td class="py-3 px-4 font-mono text-text-muted whitespace-nowrap">
                                    <?= tgl_indo($rk['tanggal_berobat'], true); ?>
                                </td>
                                <td class="py-3 px-4 max-w-[180px] font-medium">
                                    <?= htmlspecialchars($rk['keluhan_utama']); ?>
                                </td>
                                <td class="py-3 px-4 max-w-[260px]">
                                    <div class="font-semibold text-deep-green line-clamp-2"><?= htmlspecialchars($diag_rk_show); ?></div>
                                    <?php if ($tind_rk !== '' && $tind_rk !== '-'): ?>
                                        <div class="text-[11px] text-text-muted mt-0.5 line-clamp-2"><?= htmlspecialchars($tind_rk); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4 text-[11px] text-text-muted">
                                    <?= htmlspecialchars($ttv_rk_show); ?>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <?php if ($rk['status_antrean'] === 'selesai'): ?>
                                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-50 text-primary-green border border-emerald-200">
                                            Sudah Sembuh
                                        </span>
                                    <?php elseif ($rk['status_antrean'] === 'rujuk_faskes'): ?>
                                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-red-50 text-emergency-red border border-red-200">
                                            Dirujuk RS
                                        </span>
                                    <?php else: ?>
                                        <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $rk['status_antrean']))); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <button type="button" onclick="bukaModalDiagnosis(<?= (int)$rk['id']; ?>)"
                                            class="px-2.5 py-1 rounded-md border border-border-color hover:border-primary-green hover:text-primary-green font-semibold text-[11px] transition">
                                        Lihat Detail
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="py-6 text-center text-text-muted">
                                    Belum ada riwayat kunjungan medis untuk santri ini.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php else: ?>
        <div class="bg-white border border-border-color rounded-xl p-6 text-center text-xs text-text-muted">
            <?php if ($nis_cari !== ''): ?>
                Data santri dengan NIS <strong class="font-mono text-deep-green"><?= htmlspecialchars($nis_cari); ?></strong> tidak ditemukan.
            <?php else: ?>
                Belum ada santri yang ditautkan ke akun ini. Masukkan NIS santri pada kolom pencarian di atas.
            <?php endif; ?>
        </div>
        <?php endif; ?>

    </main>

    <!-- FOOTER -->
    <footer class="mt-auto bg-white border-t border-border-color py-3.5 text-xs text-text-muted">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left">
            <span>Poskestren Al-Bahjah Bogor &bull; Hotline: <strong class="text-deep-green">082125359515</strong></span>
            <span>&copy; <?= date('Y'); ?> Al-Bahjah Health System</span>
        </div>
    </footer>

    <!-- ============================================================== -->
    <!-- MODAL DETAIL DIAGNOSIS & RESEP MEDIS WALI SANTRI               -->
    <!-- ============================================================== -->
    <?php
        $diagnosis_modal_map = [];
        $sanitize_diag_val = function($v) {
            $t = trim((string)($v ?? ''));
            return ($t === '' || $t === '-') ? '' : $t;
        };
        if (!empty($antrean_aktif) && !empty($antrean_aktif['id'])) {
            $kid_a = (int)$antrean_aktif['id'];
            $st_a = $antrean_aktif['status_antrean'] ?? 'menunggu_triase';
            $kel_a = $antrean_aktif['keluhan_utama'] ?? '-';
            $diag_a = $sanitize_diag_val($klinis_aktif['diagnosa_dokter'] ?? '') ?: $sanitize_diag_val($antrean_aktif['catatan_dokter'] ?? '');
            $tind_a = $sanitize_diag_val($klinis_aktif['tindakan_pertama'] ?? '');
            $default_diag_a = ($st_a === 'menunggu_triase')
                ? "Menunggu Pemeriksaan Dokter (Keluhan: $kel_a)"
                : "Dalam evaluasi klinis keluhan: $kel_a";
            $default_tind_a = ($st_a === 'menunggu_triase')
                ? 'Skrining triase awal telah dilakukan; pasien sedang dalam antrean pemeriksaan dokter.'
                : 'Observasi dan pemantauan kondisi di Poskestren';
            $resep_a = $resep_per_kunjungan[$kid_a] ?? [];
            $diagnosis_modal_map[$kid_a] = [
                'id'              => $kid_a,
                'no_antrean'      => $antrean_aktif['no_antrean'] ?? '-',
                'tanggal'         => !empty($antrean_aktif['tanggal_berobat']) ? tgl_indo($antrean_aktif['tanggal_berobat']) : '-',
                'status'          => $st_a,
                'prioritas'       => $antrean_aktif['tingkat_prioritas'] ?? '',
                'keluhan'         => $kel_a,
                'diagnosa'        => $diag_a !== '' ? $diag_a : $default_diag_a,
                'tindakan'        => $tind_a !== '' ? $tind_a : $default_tind_a,
                'catatan_dokter'  => $sanitize_diag_val($antrean_aktif['catatan_dokter'] ?? ''),
                'rekomendasi'     => ramah_wali_rawat($klinis_aktif['rekomendasi_rawat'] ?? ($antrean_aktif['rekomendasi_rawat'] ?? ''), $st_a),
                'dokter'          => !empty($antrean_aktif['dokter_pemeriksa']) ? $antrean_aktif['dokter_pemeriksa'] : (!empty($klinis_aktif['nama_nakes_pk']) ? $klinis_aktif['nama_nakes_pk'] : (!empty($klinis_aktif['nama_nakes']) ? $klinis_aktif['nama_nakes'] : 'Tim Medis Poskestren')),
                'suhu'            => $klinis_aktif['suhu_tubuh'] ?? null,
                'tekanan_darah'   => $klinis_aktif['tekanan_darah'] ?? null,
                'nadi'            => $klinis_aktif['nadi'] ?? null,
                'laju_respirasi'  => $klinis_aktif['laju_respirasi'] ?? null,
                'saturasi'        => $klinis_aktif['saturasi_oksigen'] ?? null,
                'kesadaran'       => $klinis_aktif['tingkat_kesadaran'] ?? null,
                'no_rujukan'      => $antrean_aktif['no_rujukan'] ?? '',
                'faskes_tujuan'   => $antrean_aktif['faskes_tujuan'] ?? '',
                'poli_tujuan'     => $antrean_aktif['poli_tujuan'] ?? '',
                'alasan_rujukan'  => $antrean_aktif['alasan_rujukan'] ?? '',
                'status_resep'    => $resep_a[0]['status_resep'] ?? ($antrean_aktif['status_resep'] ?? ''),
                'catatan_resep'   => $resep_a[0]['catatan_resep'] ?? '',
                'resep'           => $resep_a,
                'triase'          => $triase_per_kunjungan[$kid_a] ?? [],
            ];
        }
        if (!empty($riwayat_kunjungan)) {
            foreach ($riwayat_kunjungan as $rk) {
                $kid_r = (int)($rk['id'] ?? 0);
                if ($kid_r <= 0) continue;
                $st_r = $rk['status_antrean'] ?? 'selesai';
                $kel_r = $rk['keluhan_utama'] ?? '-';
                $diag_r = $sanitize_diag_val($rk['diagnosa_dokter'] ?? '') ?: $sanitize_diag_val($rk['catatan_dokter'] ?? '');
                $tind_r = $sanitize_diag_val($rk['tindakan_pertama'] ?? '');
                if ($st_r === 'menunggu_triase') {
                    $default_diag_r = "Menunggu Pemeriksaan Dokter (Keluhan: $kel_r)";
                    $default_tind_r = 'Skrining triase awal telah dicatat; pasien dalam antrean pemeriksaan dokter Poskestren.';
                } elseif ($st_r === 'selesai') {
                    $default_diag_r = "Pemulihan Keluhan: $kel_r";
                    $default_tind_r = 'Observasi medis, istirahat asrama, dan pemantauan kondisi hingga dinyatakan sembuh.';
                } else {
                    $default_diag_r = "Evaluasi Keluhan: $kel_r";
                    $default_tind_r = 'Penanganan sesuai protokol Poskestren';
                }
                $resep_r = $resep_per_kunjungan[$kid_r] ?? [];
                $diagnosis_modal_map[$kid_r] = [
                    'id'              => $kid_r,
                    'no_antrean'      => $rk['no_antrean'] ?? '-',
                    'tanggal'         => !empty($rk['tanggal_berobat']) ? tgl_indo($rk['tanggal_berobat']) : '-',
                    'status'          => $st_r,
                    'prioritas'       => $rk['tingkat_prioritas'] ?? '',
                    'keluhan'         => $kel_r,
                    'diagnosa'        => $diag_r !== '' ? $diag_r : $default_diag_r,
                    'tindakan'        => $tind_r !== '' ? $tind_r : $default_tind_r,
                    'catatan_dokter'  => $sanitize_diag_val($rk['catatan_dokter'] ?? ''),
                    'rekomendasi'     => ramah_wali_rawat($rk['rekomendasi_rawat'] ?? '', $st_r),
                    'dokter'          => ($rk['dokter_pemeriksa'] ?? '') ?: (($rk['nama_nakes_pk'] ?? '') ?: 'Tim Medis Poskestren'),
                    'suhu'            => $rk['suhu_tubuh'] ?? null,
                    'tekanan_darah'   => $rk['tekanan_darah'] ?? null,
                    'nadi'            => $rk['nadi'] ?? null,
                    'laju_respirasi'  => $rk['laju_respirasi'] ?? null,
                    'saturasi'        => $rk['saturasi_oksigen'] ?? null,
                    'kesadaran'       => $rk['tingkat_kesadaran'] ?? null,
                    'no_rujukan'      => $rk['no_rujukan'] ?? '',
                    'faskes_tujuan'   => $rk['faskes_tujuan'] ?? '',
                    'poli_tujuan'     => $rk['poli_tujuan'] ?? '',
                    'alasan_rujukan'  => $rk['alasan_rujukan'] ?? '',
                    'status_resep'    => $resep_r[0]['status_resep'] ?? ($rk['status_resep'] ?? ''),
                    'catatan_resep'   => $resep_r[0]['catatan_resep'] ?? '',
                    'resep'           => $resep_r,
                    'triase'          => $triase_per_kunjungan[$kid_r] ?? [],
                ];
            }
        }
    ?>
    <div id="modal-diagnosis-wali" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/45" role="dialog" aria-modal="true" aria-labelledby="modal-diag-title" onclick="if (event.target === this) tutupModalDiagnosis()">
        <div class="bg-white rounded-xl shadow-lg border border-border-color w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="bg-white border-b border-border-color px-5 py-3.5 flex items-center justify-between gap-4 flex-shrink-0">
                <h3 id="modal-diag-title" class="text-sm sm:text-base font-bold text-deep-green truncate">Rincian Pemeriksaan Anak</h3>
                <button type="button" onclick="tutupModalDiagnosis()" class="w-8 h-8 rounded-lg hover:bg-app-bg text-text-muted hover:text-deep-green flex items-center justify-center transition flex-shrink-0" aria-label="Tutup">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div id="modal-diag-body" class="px-5 py-4 overflow-y-auto divide-y divide-border-color text-xs text-text-main bg-white"></div>
            <div class="px-5 py-3 bg-app-bg border-t border-border-color flex items-center justify-between gap-3 flex-shrink-0">
                <span class="text-[11px] text-text-muted">Sumber: Rekam medis Poskestren Al-Bahjah Bogor</span>
                <button type="button" onclick="tutupModalDiagnosis()" class="px-4 py-1.5 rounded-lg bg-primary-green hover:bg-deep-green text-white text-xs font-semibold transition">Tutup</button>
            </div>
        </div>
    </div>

    <script>
        const DIAGNOSIS_DATA = <?= json_encode($diagnosis_modal_map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

        function bukaModalDiagnosis(kunjunganId) {
            const modal = document.getElementById('modal-diagnosis-wali');
            const body  = document.getElementById('modal-diag-body');
            if (!modal || !body) return;

            const d = DIAGNOSIS_DATA[String(kunjunganId)] || DIAGNOSIS_DATA[kunjunganId];
            if (!d) {
                body.innerHTML = '<div class="py-6 text-center text-text-muted">Data diagnosis untuk kunjungan ini belum tersedia.</div>';
                modal.classList.remove('hidden');
                return;
            }

            const statusLabels = {
                selesai:         { text: 'Sudah Sembuh', cls: 'bg-emerald-50 text-emerald-800 border-emerald-200' },
                rujuk_faskes:    { text: 'Dirujuk ke Faskes', cls: 'bg-red-50 text-red-800 border-red-200' },
                rawat_inap:      { text: 'Rawat Inap Poskestren', cls: 'bg-amber-50 text-amber-800 border-amber-200' },
                rawat_jalan:     { text: 'Rawat Jalan', cls: 'bg-emerald-50 text-primary-green border-emerald-200' },
                pemeriksaan:     { text: 'Sedang Diperiksa', cls: 'bg-amber-50 text-amber-800 border-amber-200' },
                observasi:       { text: 'Dalam Observasi', cls: 'bg-amber-50 text-amber-800 border-amber-200' },
                menunggu_triase: { text: 'Menunggu Pemeriksaan Dokter', cls: 'bg-amber-50 text-amber-800 border-amber-200' },
                menunggu:        { text: 'Menunggu Pemeriksaan', cls: 'bg-slate-50 text-slate-700 border-slate-200' }
            };
            const stInfo = statusLabels[d.status] || { text: d.status || 'Dalam Pantauan', cls: 'bg-slate-50 text-slate-700 border-slate-200' };

            const esc = (v) => waliEsc(String(v ?? ''));
            const triaseList = Array.isArray(d.triase) ? d.triase : [];
            const triaseByKode = {};
            triaseList.forEach(t => { triaseByKode[t.kode_kriteria] = t.sub_deskripsi || ''; });

            const ttvPlaceholder = (d.status === 'menunggu_triase' || d.status === 'pemeriksaan')
                ? 'Belum dicek'
                : (d.status === 'rujuk_faskes' ? 'Dipantau di RS / Klinik' : 'Tidak dicatat');

            const c1Desc = triaseByKode['C1'] || '';
            const c2Desc = triaseByKode['C2'] || '';
            const c4Desc = triaseByKode['C4'] || '';
            const c5Desc = triaseByKode['C5'] || '';
            const hasMeasuredTtv = Boolean(d.suhu || d.tekanan_darah || d.nadi || d.laju_respirasi || d.saturasi || d.kesadaran);
            const ttvItems = hasMeasuredTtv
                ? [
                    { label: 'Suhu Tubuh', val: d.suhu ? `${d.suhu} °C` : (c1Desc || ttvPlaceholder) },
                    { label: 'Tekanan Darah', val: d.tekanan_darah || (c2Desc || ttvPlaceholder) },
                    { label: 'Denyut Nadi', val: d.nadi ? `${d.nadi} kali/menit` : (c4Desc || ttvPlaceholder) },
                    { label: 'Pernapasan', val: d.laju_respirasi ? `${d.laju_respirasi} kali/menit` : null },
                    { label: 'Kadar Oksigen', val: d.saturasi ? `${d.saturasi}%` : null },
                    { label: 'Kondisi Umum', val: d.kesadaran || (c5Desc || ttvPlaceholder) }
                  ].filter(item => item.val !== null)
                : [
                    { label: 'Suhu Tubuh', val: c1Desc || ttvPlaceholder },
                    { label: 'Rasa Nyeri', val: c2Desc || ttvPlaceholder },
                    { label: 'Lama Keluhan', val: c4Desc || ttvPlaceholder },
                    { label: 'Kondisi Umum', val: c5Desc || ttvPlaceholder }
                  ];
            const ttvGridCols = ttvItems.length === 4 ? 'grid-cols-2' : 'grid-cols-2 sm:grid-cols-3';
            const ttvHtml = ttvItems.map(item => `
                <div class="p-2.5 bg-app-bg/60 border border-border-color rounded-lg">
                    <div class="text-[11px] text-text-muted">${esc(item.label)}</div>
                    <div class="text-xs font-semibold text-deep-green mt-0.5 leading-snug">${esc(item.val)}</div>
                </div>`).join('');

            let triaseHtml = '';
            if (triaseList.length > 0) {
                const triRows = triaseList.map(t => `
                    <tr class="border-b border-border-color last:border-b-0">
                        <td class="py-1.5 pr-3 text-text-muted whitespace-nowrap">${esc(t.nama_kriteria)}</td>
                        <td class="py-1.5 font-medium text-deep-green text-right">${esc(t.sub_deskripsi || '-')}</td>
                    </tr>`).join('');
                triaseHtml = `
                <div class="py-3.5">
                    <h4 class="font-bold text-deep-green mb-2">Kondisi Awal Saat Datang</h4>
                    <table class="w-full text-xs border-collapse">
                        <tbody>${triRows}</tbody>
                    </table>
                </div>`;
            }

            let rujukanHtml = '';
            if (d.faskes_tujuan || d.no_rujukan) {
                rujukanHtml = `
                <div class="py-3.5">
                    <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-900 space-y-1">
                        <div class="font-bold text-emergency-red">Rujukan ke Rumah Sakit / Klinik</div>
                        <div>Tujuan: <strong>${esc(d.faskes_tujuan || '-')}</strong> ${d.poli_tujuan ? `(${esc(d.poli_tujuan)})` : ''}</div>
                        ${d.no_rujukan ? `<div>Nomor Rujukan: <span class="font-mono font-semibold">${esc(d.no_rujukan)}</span></div>` : ''}
                        ${d.alasan_rujukan ? `<div>Alasan: ${esc(d.alasan_rujukan)}</div>` : ''}
                    </div>
                </div>`;
            }

            let resepHtml = '';
            const resepList = Array.isArray(d.resep) ? d.resep : [];
            if (resepList.length > 0) {
                const resepRows = resepList.map(r => `
                    <tr class="border-b border-border-color last:border-b-0">
                        <td class="py-2 px-3 font-semibold text-deep-green">${esc(r.nama_obat || 'Obat')}</td>
                        <td class="py-2 px-3 text-center font-mono whitespace-nowrap">${esc(r.jumlah || '')} ${esc(r.satuan || '')}</td>
                        <td class="py-2 px-3 text-text-muted">${esc(r.dosis_instruksi || r.aturan_pakai || 'Sesuai anjuran dokter')}</td>
                    </tr>`).join('');
                resepHtml = `
                    <div class="overflow-x-auto border border-border-color rounded-lg">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="bg-app-bg text-deep-green font-semibold border-b border-border-color">
                                    <th class="py-2 px-3">Nama Obat</th>
                                    <th class="py-2 px-3 text-center">Jumlah</th>
                                    <th class="py-2 px-3">Aturan Pakai</th>
                                </tr>
                            </thead>
                            <tbody>${resepRows}</tbody>
                        </table>
                    </div>`;
            } else {
                const emptyResepMsg = (d.status === 'menunggu_triase' || d.status === 'pemeriksaan')
                    ? 'Belum ada resep obat karena masih menunggu hasil pemeriksaan dokter.'
                    : (d.status === 'rujuk_faskes'
                        ? 'Peresepan obat ditangani oleh faskes tujuan rujukan.'
                        : 'Tidak ada resep obat tambahan pada kunjungan ini.');
                resepHtml = `<p class="text-text-muted">${esc(emptyResepMsg)}</p>`;
            }

            body.innerHTML = `
                <div class="pb-3.5 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <div class="font-semibold text-deep-green"><span class="font-mono">${esc(d.no_antrean)}</span> &bull; ${esc(d.tanggal)}</div>
                        <div class="text-text-muted mt-0.5">Ditangani oleh: <strong class="text-text-main">${esc(d.dokter)}</strong></div>
                    </div>
                    <span class="px-2.5 py-1 rounded-md text-[11px] font-semibold border ${stInfo.cls}">
                        ${esc(stInfo.text)}
                    </span>
                </div>

                <div class="py-3.5 space-y-2.5">
                    <div>
                        <div class="text-[11px] text-text-muted">Hasil Pemeriksaan Dokter</div>
                        <div class="text-sm font-bold text-deep-green mt-0.5">${esc(d.diagnosa)}</div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <div class="text-[11px] text-text-muted">Keluhan Anak</div>
                            <div class="font-medium text-text-main mt-0.5">${esc(d.keluhan)}</div>
                        </div>
                        <div>
                            <div class="text-[11px] text-text-muted">Rencana Perawatan</div>
                            <div class="font-semibold text-primary-green mt-0.5">${esc(d.rekomendasi)}</div>
                        </div>
                    </div>
                    <div>
                        <div class="text-[11px] text-text-muted">Penanganan &amp; Perawatan</div>
                        <div class="text-text-main mt-0.5 leading-relaxed">${esc(d.tindakan)}</div>
                        ${d.catatan_dokter ? `<div class="text-text-muted mt-1.5">Catatan dokter: ${esc(d.catatan_dokter)}</div>` : ''}
                    </div>
                </div>

                ${rujukanHtml}

                <div class="py-3.5">
                    <h4 class="font-bold text-deep-green mb-2">${hasMeasuredTtv ? 'Hasil Cek Kondisi Fisik' : 'Ringkasan Kondisi Awal (Dari Triase)'}</h4>
                    <div class="grid ${ttvGridCols} gap-2">${ttvHtml}</div>
                </div>

                ${triaseHtml}

                <div class="pt-3.5">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <h4 class="font-bold text-deep-green">Resep &amp; Obat</h4>
                        ${d.status_resep ? `<span class="text-[11px] font-semibold text-primary-green">${esc(d.status_resep.replace(/_/g, ' '))}</span>` : ''}
                    </div>
                    ${resepHtml}
                    ${d.catatan_resep ? `<p class="text-[11px] text-text-muted mt-2">Catatan farmasi: ${esc(d.catatan_resep)}</p>` : ''}
                </div>
            `;

            modal.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }

        function tutupModalDiagnosis() {
            const modal = document.getElementById('modal-diagnosis-wali');
            if (!modal) return;
            modal.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                tutupModalDiagnosis();
                const mpw = document.getElementById('modal-perangkat-wali');
                if (mpw) mpw.classList.add('hidden');
            }
        });
    </script>

    <!-- ============================================================== -->
    <!-- MODAL PERANGKAT TERHUBUNG & LISENSI WALI SANTRI                -->
    <!-- ============================================================== -->
    <div id="modal-perangkat-wali" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/45" role="dialog" aria-modal="true" onclick="if (event.target === this) this.classList.add('hidden')">
        <div class="bg-white rounded-xl shadow-lg border border-border-color w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="bg-white border-b border-border-color px-5 py-3.5 flex items-center justify-between gap-4 flex-shrink-0">
                <h3 class="text-sm sm:text-base font-bold text-deep-green">Perangkat Terhubung &amp; Lisensi</h3>
                <button type="button" onclick="document.getElementById('modal-perangkat-wali').classList.add('hidden')" class="w-8 h-8 rounded-lg hover:bg-app-bg text-text-muted hover:text-deep-green flex items-center justify-center transition" aria-label="Tutup">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="px-5 py-4 overflow-y-auto divide-y divide-border-color bg-white text-xs text-text-main">
                <div class="pb-3.5 space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-deep-green text-sm"><?= htmlspecialchars($wali_license['nama_instansi']); ?></span>
                        <span class="px-2 py-0.5 rounded-md font-semibold border <?= !empty($wali_license['is_valid']) ? 'bg-emerald-50 text-primary-green border-emerald-200' : 'bg-red-50 text-emergency-red border-red-200'; ?>">
                            <?= !empty($wali_license['is_valid']) ? 'Lisensi Aktif' : 'Nonaktif'; ?>
                        </span>
                    </div>
                    <p class="text-text-muted">Kode Lisensi: <strong class="font-mono text-deep-green"><?= htmlspecialchars($wali_license['license_key']); ?></strong> &bull; Maks. <strong><?= (int)$wali_license['max_devices_per_user']; ?> perangkat bersamaan</strong></p>
                    <p class="text-[11px] text-text-muted">Berlaku sampai <?= date('d M Y', strtotime($wali_license['berlaku_sampai'])); ?> (<?= htmlspecialchars($wali_license['paket_lisensi']); ?>).</p>
                </div>

                <div class="pt-3.5 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <h4 class="font-bold text-deep-green">Perangkat Sedang Login (<?= count($wali_devices); ?>)</h4>
                        <?php if (count($wali_devices) > 1): ?>
                        <form method="POST" onsubmit="return confirm('Keluarkan semua perangkat lain dari akun Anda?');">
                            <input type="hidden" name="action" value="revoke_other_wali_devices">
                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-red-50 hover:bg-red-100 text-emergency-red border border-red-200 font-semibold text-[11px]">
                                Keluarkan Perangkat Lain
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($wali_devices)): ?>
                        <div class="divide-y divide-border-color border border-border-color rounded-lg px-3">
                        <?php foreach ($wali_devices as $wd):
                            $is_cur_wd = ($wali_tok_hash !== '' && hash_equals($wali_tok_hash, $wd['token_hash']));
                        ?>
                            <div class="py-2.5 flex items-center justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-deep-green">
                                        <?= htmlspecialchars($wd['device_name']); ?>
                                        <?php if ($is_cur_wd): ?>
                                            <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] bg-emerald-50 text-primary-green border border-emerald-200">Perangkat Ini</span>
                                        <?php endif; ?>
                                    </p>
                                    <p class="text-[11px] text-text-muted mt-0.5">IP: <?= htmlspecialchars($wd['ip_address'] ?: '-'); ?> &bull; Aktif: <?= tgl_indo($wd['last_active']); ?></p>
                                </div>
                                <?php if (!$is_cur_wd): ?>
                                <form method="POST" onsubmit="return confirm('Keluarkan perangkat ini?');">
                                    <input type="hidden" name="action" value="revoke_wali_device">
                                    <input type="hidden" name="device_row_id" value="<?= (int)$wd['id']; ?>">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg border border-red-200 bg-red-50 hover:bg-red-100 text-emergency-red font-semibold text-[11px]">Keluarkan</button>
                                </form>
                                <?php else: ?>
                                <a href="logout.php" class="px-2.5 py-1 rounded-lg border border-border-color text-text-muted font-semibold text-[11px] hover:bg-app-bg">Keluar</a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-text-muted py-1">Masuk dengan mencentang opsi simpan sesi agar daftar perangkat terpantau di sini.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="px-5 py-3 bg-app-bg border-t border-border-color text-right">
                <button type="button" onclick="document.getElementById('modal-perangkat-wali').classList.add('hidden')" class="px-4 py-1.5 rounded-lg bg-primary-green hover:bg-deep-green text-white text-xs font-semibold transition">Tutup</button>
            </div>
        </div>
    </div>

    <!-- LIVE CHAT CS WIDGET (TERINTEGRASI api_chat.php) -->
    <div class="fixed bottom-6 right-6 z-50">
        <button id="wali-chat-btn" onclick="toggleWaliChat()"
            class="w-12 h-12 bg-primary-green hover:bg-deep-green text-white rounded-full flex items-center justify-center shadow-lg transition relative">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
            </svg>
            <span id="wali-chat-badge" class="hidden absolute -top-1 -right-1 w-5 h-5 bg-emergency-red rounded-full border-2 border-white text-[10px] font-bold flex items-center justify-center">!</span>
        </button>
    </div>

    <!-- Live Chat Floating Window -->
    <div id="wali-chat-box" class="hidden fixed bottom-22 right-4 sm:right-6 z-50 w-[calc(100vw-2rem)] sm:w-96 bg-white rounded-xl shadow-lg border border-border-color overflow-hidden flex-col"
         style="max-height:520px; display:none;">

        <!-- Header Chat -->
        <div class="bg-deep-green p-4 text-white flex-shrink-0">
            <div class="flex items-center gap-2 mb-2.5">
                <button onclick="waliSwitchTab('chat')" id="wali-tab-chat"
                    class="flex-1 py-1.5 text-xs font-bold rounded-lg bg-primary-green text-white transition">
                    Chat CS Medis
                </button>
                <button onclick="waliSwitchTab('profil')" id="wali-tab-profil"
                    class="flex-1 py-1.5 text-xs font-bold rounded-lg text-emerald-300 hover:bg-white/10 transition">
                    Profil Saya
                </button>
                <button onclick="toggleWaliChat()" class="text-emerald-200 hover:text-white ml-1 flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-full bg-primary-green flex items-center justify-center flex-shrink-0">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                </div>
                <div>
                    <div class="text-xs font-bold text-white">CS Poskestren Al-Bahjah</div>
                    <div class="flex items-center gap-1.5 text-[10px] text-emerald-300">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 inline-block"></span>
                        Petugas Siaga Melayani
                    </div>
                </div>
            </div>
        </div>

        <!-- Chat Messages Container -->
        <div id="wali-chat-messages" class="flex-1 overflow-y-auto p-4 space-y-3 text-xs bg-app-bg custom-scrollbar" style="min-height:220px; max-height:280px;">
            <div class="flex items-start gap-2">
                <div class="w-7 h-7 bg-primary-green text-white rounded-full flex items-center justify-center flex-shrink-0 text-[10px] font-bold">CS</div>
                <div class="bg-white p-3 rounded-xl rounded-tl-none border border-border-color max-w-[85%]">
                    <p class="font-bold text-primary-green mb-0.5 text-[11px]">Petugas Poskestren</p>
                    Assalamu’alaikum, Ayah / Bunda <strong><?= htmlspecialchars($user_name); ?></strong>. Ada yang bisa kami bantu terkait kondisi kesehatan ananda?
                    <span class="block text-[9px] text-text-muted mt-1"><?= date('H:i'); ?> WIB</span>
                </div>
            </div>
        </div>

        <!-- Panel Profil Saya -->
        <div id="wali-profil-panel" class="hidden flex-1 overflow-y-auto p-4 text-xs bg-white custom-scrollbar" style="max-height:280px;">
            <div class="text-center mb-4">
                <div class="w-12 h-12 bg-deep-green text-white rounded-xl flex items-center justify-center font-bold text-lg mx-auto mb-2">
                    <?= strtoupper(substr($user_name, 0, 1)); ?>
                </div>
                <div class="font-bold text-sm text-deep-green"><?= htmlspecialchars($user_name); ?></div>
                <span class="inline-block mt-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                    Akun Wali Santri
                </span>
            </div>

            <div class="space-y-2 text-xs">
                <div class="p-2.5 bg-app-bg rounded-xl border border-border-color">
                    <span class="text-[10px] text-text-muted uppercase block">Username / No. HP</span>
                    <strong class="text-deep-green font-mono"><?= htmlspecialchars($_SESSION['username'] ?? '-'); ?></strong>
                </div>
                <?php if ($santri_data): ?>
                <div class="p-2.5 bg-light-green rounded-xl border border-emerald-200">
                    <span class="text-[10px] text-primary-green uppercase font-bold block">Ananda Terkait</span>
                    <strong class="text-deep-green block"><?= htmlspecialchars($santri_data['nama_lengkap']); ?> (<?= $santri_data['nis']; ?>)</strong>
                    <span class="text-[11px] text-text-muted">Kamar: <?= htmlspecialchars($santri_data['kamar_asrama'] ?? '-'); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick reply suggestions -->
        <div class="px-3 py-2 bg-white border-t border-border-color flex gap-2 overflow-x-auto text-[11px] flex-shrink-0 custom-scrollbar">
            <button onclick="waliQuickMsg('Bagaimana kondisi ananda saya saat ini?')"
                class="px-2.5 py-1.5 bg-app-bg border border-border-color hover:bg-emerald-50 hover:text-primary-green text-text-main rounded-xl whitespace-nowrap transition font-semibold">
                Status ananda
            </button>
            <button onclick="waliQuickMsg('Kapan jadwal jam besuk santri di poskestren?')"
                class="px-2.5 py-1.5 bg-app-bg border border-border-color hover:bg-emerald-50 hover:text-primary-green text-text-main rounded-xl whitespace-nowrap transition font-semibold">
                Jam besuk
            </button>
            <button onclick="waliQuickMsg('Obat apa saja yang diberikan dokter ke ananda?')"
                class="px-2.5 py-1.5 bg-app-bg border border-border-color hover:bg-emerald-50 hover:text-primary-green text-text-main rounded-xl whitespace-nowrap transition font-semibold">
                Info obat
            </button>
        </div>

        <!-- Input Chat -->
        <form id="wali-chat-form" onsubmit="waliSendMsg(event)" class="p-3 bg-white border-t border-border-color flex gap-2 flex-shrink-0">
            <input type="text" id="wali-chat-input" placeholder="Tulis pesan untuk nakes..."
                class="flex-1 text-xs border border-border-color rounded-xl px-3 py-2.5 focus:outline-none focus:border-primary-green bg-app-bg focus:bg-white transition"
                required>
            <button type="submit" class="bg-primary-green hover:bg-deep-green text-white p-2.5 rounded-xl transition flex items-center justify-center shadow-xs">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
            </button>
        </form>
    </div>

    <!-- ============================================================== -->
    <!-- JAVASCRIPT LOGIC & FAQ ACCORDION                               -->
    <!-- ============================================================== -->
    <script>

        // Live Chat Logic
        const WALI_SESSION_KEY = 'wali_<?= (int)$user_id; ?>';
        const WALI_NAMA        = <?= json_encode($user_name); ?>;
        let waliChatOpen       = false;
        let waliLastId         = 0;
        let waliPollTimer      = null;

        function toggleWaliChat() {
            const box = document.getElementById('wali-chat-box');
            waliChatOpen = !waliChatOpen;
            if (waliChatOpen) {
                box.style.display = 'flex';
                box.classList.remove('hidden');
                document.getElementById('wali-chat-badge').classList.add('hidden');
                loadWaliHistory();
                startWaliPolling();
            } else {
                box.style.display = 'none';
                box.classList.add('hidden');
            }
        }

        function waliSwitchTab(tab) {
            const chatMsg  = document.getElementById('wali-chat-messages');
            const profil   = document.getElementById('wali-profil-panel');
            const quickRep = document.querySelector('#wali-chat-box .px-3.py-2.bg-white.border-t');
            const form     = document.getElementById('wali-chat-form');
            const btnChat  = document.getElementById('wali-tab-chat');
            const btnProf  = document.getElementById('wali-tab-profil');

            if (tab === 'chat') {
                chatMsg.classList.remove('hidden');
                profil.classList.add('hidden');
                if (quickRep) quickRep.classList.remove('hidden');
                form.classList.remove('hidden');
                btnChat.classList.add('bg-primary-green', 'text-white');
                btnChat.classList.remove('text-emerald-300');
                btnProf.classList.remove('bg-primary-green', 'text-white');
                btnProf.classList.add('text-emerald-300');
            } else {
                chatMsg.classList.add('hidden');
                profil.classList.remove('hidden');
                if (quickRep) quickRep.classList.add('hidden');
                form.classList.add('hidden');
                btnProf.classList.add('bg-primary-green', 'text-white');
                btnProf.classList.remove('text-emerald-300');
                btnChat.classList.remove('bg-primary-green', 'text-white');
                btnChat.classList.add('text-emerald-300');
            }
        }

        function loadWaliHistory() {
            fetch(`api_chat.php?action=thread&session_key=${encodeURIComponent(WALI_SESSION_KEY)}`)
            .then(r => r.json())
            .then(data => {
                if (!data.ok || !data.messages || data.messages.length === 0) return;
                const container = document.getElementById('wali-chat-messages');
                container.innerHTML = '';
                data.messages.forEach(m => {
                    const time = new Date(m.created_at).toLocaleTimeString('id-ID', {hour:'2-digit', minute:'2-digit'});
                    if (m.dari_cs == 1) {
                        waliAppendCS(container, m.pesan, time);
                    } else {
                        waliAppendUser(container, m.pesan, time);
                    }
                    waliLastId = Math.max(waliLastId, m.id);
                });
                container.scrollTop = container.scrollHeight;
            }).catch(e => console.log('Chat fetch error:', e));
        }

        function waliSendMsg(e) {
            e.preventDefault();
            const input     = document.getElementById('wali-chat-input');
            const container = document.getElementById('wali-chat-messages');
            const text      = input.value.trim();
            if (!text) return;

            waliAppendUser(container, text);
            input.value = '';

            fetch('api_chat.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'send', pesan: text, session_key: WALI_SESSION_KEY, nama: WALI_NAMA })
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok) waliLastId = Math.max(waliLastId, data.id);
            }).catch(e => console.log('Chat send error:', e));
        }

        function waliQuickMsg(text) {
            document.getElementById('wali-chat-input').value = text;
            document.getElementById('wali-chat-form').dispatchEvent(new Event('submit', { cancelable: true }));
        }

        function startWaliPolling() {
            if (waliPollTimer) return;
            waliPollTimer = setInterval(waliPollReplies, 5000);
        }

        function waliPollReplies() {
            fetch(`api_chat.php?action=poll&session_key=${encodeURIComponent(WALI_SESSION_KEY)}&last_id=${waliLastId}`)
            .then(r => r.json())
            .then(data => {
                if (!data.ok || !data.messages || data.messages.length === 0) return;
                const container = document.getElementById('wali-chat-messages');
                data.messages.forEach(m => {
                    waliAppendCS(container, m.pesan, m.time);
                    waliLastId = Math.max(waliLastId, m.id);
                    if (!waliChatOpen) {
                        const badge = document.getElementById('wali-chat-badge');
                        badge.classList.remove('hidden');
                        badge.textContent = '!';
                    }
                });
            }).catch(e => console.log('Chat poll error:', e));
        }

        function waliAppendUser(container, text, time) {
            const t = time || new Date().toLocaleTimeString('id-ID', {hour:'2-digit', minute:'2-digit'});
            container.insertAdjacentHTML('beforeend', `
                <div class="flex justify-end">
                    <div class="bg-primary-green text-white p-3 rounded-xl rounded-tr-none max-w-[85%] text-xs">
                        ${waliEsc(text)}
                        <span class="block text-[9px] text-emerald-200 mt-1 text-right">${t}</span>
                    </div>
                </div>`);
            container.scrollTop = container.scrollHeight;
        }

        function waliAppendCS(container, text, time) {
            const t = time || new Date().toLocaleTimeString('id-ID', {hour:'2-digit', minute:'2-digit'});
            container.insertAdjacentHTML('beforeend', `
                <div class="flex items-start gap-2">
                    <div class="w-7 h-7 bg-primary-green text-white rounded-full flex items-center justify-center flex-shrink-0 text-[10px] font-bold">CS</div>
                    <div class="bg-white p-3 rounded-xl rounded-tl-none border border-border-color max-w-[85%] text-xs">
                        <p class="font-bold text-primary-green mb-0.5 text-[11px]">Petugas Poskestren</p>
                        ${waliEsc(text)}
                        <span class="block text-[9px] text-text-muted mt-1">${t}</span>
                    </div>
                </div>`);
            container.scrollTop = container.scrollHeight;
        }

        function waliEsc(str) {
            const d = document.createElement('div');
            d.textContent = str;
            return d.innerHTML;
        }
    </script>

</body>
</html>
