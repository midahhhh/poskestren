<?php
// laporan.php - Sistem Rekapitulasi Laporan Medis, Triase SAW, dan Farmasi
// Poskestren Al-Bahjah Cabang Bogor
ob_start();

$page_title = "Laporan & Rekapitulasi Resmi";
$page_desc  = "Penyusunan laporan resmi pelayanan klinis, klasifikasi triase SAW, dan mutasi perbekalan farmasi.";
require_once 'koneksi.php';

// Hak Akses: Admin, Petugas Kesehatan, Petugas Farmasi
require_login();
$user_role = $_SESSION['role'] ?? 'guest';
if (!in_array($user_role, ['admin', 'petugas_kesehatan', 'petugas_farmasi'])) {
    set_flash('error', "Akses Ditolak: Halaman laporan hanya untuk tenaga medis dan admin.");
    header("Location: dashboard.php");
    exit();
}

// Filter Periode Tanggal (Default 30 hari terakhir agar data terkini langsung tampil)
$default_mulai = date('Y-m-d', strtotime('-30 days'));
$tgl_mulai     = trim($_GET['tgl_mulai'] ?? $default_mulai);
$tgl_selesai   = trim($_GET['tgl_selesai'] ?? date('Y-m-d'));
$jenis_laporan = ($_GET['jenis'] ?? 'kunjungan') === 'obat' ? 'obat' : 'kunjungan';

// Validasi format tanggal sederhana (YYYY-MM-DD)
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_mulai)) {
    $tgl_mulai = $default_mulai;
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_selesai)) {
    $tgl_selesai = date('Y-m-d');
}

$is_db_ready = ($conn && $conn instanceof mysqli && empty($conn->connect_error));

// Sanitasi tanggal aman
$esc_tgl_mulai   = $is_db_ready ? $conn->real_escape_string($tgl_mulai) : addslashes($tgl_mulai);
$esc_tgl_selesai = $is_db_ready ? $conn->real_escape_string($tgl_selesai) : addslashes($tgl_selesai);

// Nomor Surat Resmi Berdasarkan Bulan dan Tahun Berjalan
$bln_romawi = [
    1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
    7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'
];
$kode_unit_surat = ($jenis_laporan === 'kunjungan') ? 'LP-MED' : 'LP-FAR';
$no_surat_resmi  = sprintf('%03d/%s/PKT-AB/BGR/%s/%s', (int)date('d'), $kode_unit_surat, $bln_romawi[(int)date('n')] ?? 'XII', date('Y'));
$nama_penanggung_jawab = trim($_SESSION['nama_lengkap'] ?? '') ?: 'dr. Penanggung Jawab Medis';

// Helper format label status & prioritas formal
function label_prioritas_formal($prioritas, $skor) {
    $sk = (float)$skor;
    if ($prioritas === 'P1_Gawat_Darurat' || $sk >= 0.80) {
        return 'P1 — Gawat Darurat';
    }
    if ($prioritas === 'P2_Mendesak' || $sk >= 0.50) {
        return 'P2 — Mendesak';
    }
    return 'P3 — Biasa';
}

function label_status_antrean_formal($status) {
    $map = [
        'menunggu_triase' => 'Menunggu Triase',
        'pemeriksaan'     => 'Dalam Pemeriksaan',
        'rawat_jalan'     => 'Rawat Jalan',
        'rawat_inap'      => 'Rawat Inap',
        'rujuk_faskes'    => 'Dirujuk ke Faskes',
        'selesai'         => 'Selesai Ditangani',
    ];
    return $map[$status] ?? ucwords(str_replace('_', ' ', (string)$status));
}

// ==============================================================================
// 1. FITUR UNDUH TABEL EXCEL (.XLS RESMI BER-KOP SURAT)
// ==============================================================================
if (isset($_GET['export']) && in_array($_GET['export'], ['excel', 'tabel', 'unduh'], true)) {
    if (ob_get_length()) {
        ob_end_clean();
    }

    $filename = "Laporan_Resmi_Poskestren_" . $jenis_laporan . "_" . date('Ymd_His') . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
    echo '<head><meta http-equiv="Content-Type" content="text/html; charset=utf-8">';
    echo '<!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Laporan Resmi</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]-->';
    echo '<style>
            body { font-family: "Times New Roman", serif; font-size: 11pt; color: #111827; }
            table.data { border-collapse: collapse; width: 100%; margin-top: 10px; font-family: Arial, sans-serif; }
            table.data th { background-color: #E8EFEA; color: #0B3D2E; font-weight: bold; border: 1px solid #334155; padding: 7px; text-align: center; font-size: 10pt; }
            table.data td { border: 1px solid #64748B; padding: 6px 8px; font-size: 9.5pt; vertical-align: top; }
            .kop-yayasan { font-size: 11pt; font-weight: bold; text-align: center; }
            .kop-lembaga { font-size: 14pt; font-weight: bold; color: #0B3D2E; text-align: center; }
            .kop-alamat { font-size: 9pt; color: #334155; text-align: center; }
            .judul-dokumen { font-size: 12pt; font-weight: bold; text-align: center; text-decoration: underline; margin-top: 10px; }
            .meta { font-size: 10pt; margin-top: 6px; }
            .center { text-align: center; }
            .bold { font-weight: bold; }
          </style>';
    echo '</head><body>';

    echo '<div style="text-align:center; padding-bottom:8px; border-bottom:3px double #0B3D2E;">';
    echo '<div class="kop-yayasan">YAYASAN LEMBAGA PENGEMBANGAN DAKWAH AL-BAHJAH</div>';
    echo '<div class="kop-lembaga">POS KESEHATAN PESANTREN (POSKESTREN) AL-BAHJAH CABANG BOGOR</div>';
    echo '<div class="kop-alamat">Jl. Raya Pondok Pesantren Al-Bahjah, Kec. Megamendung, Kab. Bogor, Jawa Barat 16770 | Telp. (0251) 824-9988 | Layanan Medis: 0811-2233-4455</div>';
    echo '</div>';

    echo '<div class="judul-dokumen">' . ($jenis_laporan === 'kunjungan' ? 'LAPORAN REKAPITULASI PELAYANAN KESEHATAN SANTRI DAN TRIASE MEDIS' : 'LAPORAN REKAPITULASI MUTASI DAN PENGGUNAAN PERBEKALAN FARMASI') . '</div>';
    echo '<div class="meta" style="text-align:center;">Nomor: ' . htmlspecialchars($no_surat_resmi) . ' &nbsp;|&nbsp; Periode: ' . tgl_indo($tgl_mulai, false) . ' s.d. ' . tgl_indo($tgl_selesai, false) . '</div>';

    if ($jenis_laporan === 'kunjungan') {
        echo '<table class="data">';
        echo '<thead><tr>
                <th>No</th>
                <th>No. Antrean</th>
                <th>Tanggal Berobat</th>
                <th>NIS</th>
                <th>Nama Lengkap Santri</th>
                <th>Asrama / Kamar</th>
                <th>Keluhan Utama</th>
                <th>Tanda Vital (TD / Suhu / Nadi / SpO2)</th>
                <th>Prioritas Triase SAW</th>
                <th>Skor Akhir (V)</th>
                <th>Diagnosis Medis</th>
                <th>Tindak Lanjut</th>
                <th>Dokter Pemeriksa</th>
                <th>Status</th>
              </tr></thead><tbody>';

        $q_ex = $is_db_ready ? $conn->query("SELECT k.*, s.nama_lengkap, s.nis, s.kamar_asrama, s.kompleks_asrama,
                                                    pk.tekanan_darah, pk.suhu_tubuh, pk.nadi, pk.saturasi_oksigen,
                                                    pk.diagnosa_dokter, pk.rekomendasi_rawat, u.nama_lengkap AS nama_pemeriksa
                                             FROM kunjungan_sakit k
                                             JOIN santri s ON k.santri_id = s.id
                                             LEFT JOIN pemeriksaan_klinis pk ON pk.kunjungan_id = k.id
                                             LEFT JOIN users u ON pk.petugas_id = u.id
                                             WHERE DATE(k.tanggal_berobat) BETWEEN '{$esc_tgl_mulai}' AND '{$esc_tgl_selesai}'
                                             ORDER BY k.tanggal_berobat DESC, k.id DESC") : false;
        $no = 1;
        if ($q_ex && $q_ex->num_rows > 0) {
            while ($r = $q_ex->fetch_assoc()) {
                $ttv_parts = [];
                if (!empty($r['tekanan_darah'])) $ttv_parts[] = 'TD ' . $r['tekanan_darah'] . ' mmHg';
                if (!empty($r['suhu_tubuh'])) $ttv_parts[] = 'Suhu ' . $r['suhu_tubuh'] . ' C';
                if (!empty($r['nadi'])) $ttv_parts[] = 'Nadi ' . $r['nadi'] . 'x/mnt';
                if (!empty($r['saturasi_oksigen'])) $ttv_parts[] = 'SpO2 ' . $r['saturasi_oksigen'] . '%';
                $ttv_str = !empty($ttv_parts) ? implode('; ', $ttv_parts) : '-';

                $dokter = $r['dokter_pemeriksa'] ?: ($r['nama_pemeriksa'] ?: '-');
                $diag   = ($r['diagnosa_dokter'] && $r['diagnosa_dokter'] !== '-') ? $r['diagnosa_dokter'] : '-';

                echo '<tr>';
                echo '<td class="center">' . $no++ . '</td>';
                echo '<td class="center bold">' . htmlspecialchars($r['no_antrean']) . '</td>';
                echo '<td class="center">' . date('d/m/Y H:i', strtotime($r['tanggal_berobat'])) . '</td>';
                echo '<td class="center">' . htmlspecialchars($r['nis']) . '</td>';
                echo '<td class="bold">' . htmlspecialchars($r['nama_lengkap']) . '</td>';
                echo '<td>' . htmlspecialchars(($r['kamar_asrama'] ?? '-') . (!empty($r['kompleks_asrama']) ? ' (' . $r['kompleks_asrama'] . ')' : '')) . '</td>';
                echo '<td>' . htmlspecialchars($r['keluhan_utama']) . '</td>';
                echo '<td>' . htmlspecialchars($ttv_str) . '</td>';
                echo '<td class="center bold">' . htmlspecialchars(label_prioritas_formal($r['tingkat_prioritas'], $r['skor_saw_akhir'])) . '</td>';
                echo '<td class="center bold">' . number_format((float)$r['skor_saw_akhir'], 4) . '</td>';
                echo '<td>' . htmlspecialchars($diag) . '</td>';
                echo '<td class="center">' . htmlspecialchars($r['rekomendasi_rawat'] ?: 'Rawat Jalan') . '</td>';
                echo '<td>' . htmlspecialchars($dokter) . '</td>';
                echo '<td class="center">' . htmlspecialchars(label_status_antrean_formal($r['status_antrean'])) . '</td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="14" class="center" style="padding:14px;">Tidak terdapat data kunjungan pelayanan kesehatan pada periode ini.</td></tr>';
        }
        echo '</tbody></table>';
    } else {
        echo '<table class="data">';
        echo '<thead><tr>
                <th>No</th>
                <th>Waktu Transaksi</th>
                <th>Kode Obat</th>
                <th>Nama Obat</th>
                <th>Kategori</th>
                <th>Jenis Mutasi</th>
                <th>Jumlah</th>
                <th>Satuan</th>
                <th>Petugas Pencatat</th>
                <th>Keterangan Transaksi</th>
              </tr></thead><tbody>';

        $q_ex = $is_db_ready ? $conn->query("SELECT m.*, o.kode_obat, o.nama_obat, o.satuan, ok.nama_kategori, u.nama_lengkap AS nama_petugas
                                             FROM obat_mutasi_stok m
                                             JOIN obat o ON m.obat_id = o.id
                                             LEFT JOIN obat_kategori ok ON o.kategori_id = ok.id
                                             LEFT JOIN users u ON m.user_id = u.id
                                             WHERE DATE(m.created_at) BETWEEN '{$esc_tgl_mulai}' AND '{$esc_tgl_selesai}'
                                             ORDER BY m.created_at DESC, m.id DESC") : false;
        $no = 1;
        if ($q_ex && $q_ex->num_rows > 0) {
            while ($r = $q_ex->fetch_assoc()) {
                $is_m = ($r['jenis_mutasi'] === 'masuk');
                echo '<tr>';
                echo '<td class="center">' . $no++ . '</td>';
                echo '<td class="center">' . date('d/m/Y H:i', strtotime($r['created_at'])) . '</td>';
                echo '<td class="center bold">' . htmlspecialchars($r['kode_obat']) . '</td>';
                echo '<td class="bold">' . htmlspecialchars($r['nama_obat']) . '</td>';
                echo '<td>' . htmlspecialchars($r['nama_kategori'] ?? '-') . '</td>';
                echo '<td class="center bold">' . strtoupper(htmlspecialchars($r['jenis_mutasi'])) . '</td>';
                echo '<td class="center bold">' . ($is_m ? '+' : '-') . (int)$r['jumlah'] . '</td>';
                echo '<td class="center">' . htmlspecialchars($r['satuan']) . '</td>';
                echo '<td>' . htmlspecialchars($r['nama_petugas'] ?? '-') . '</td>';
                echo '<td>' . htmlspecialchars($r['keterangan'] ?: '-') . '</td>';
                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="10" class="center" style="padding:14px;">Tidak terdapat catatan mutasi perbekalan farmasi pada periode ini.</td></tr>';
        }
        echo '</tbody></table>';
    }

    echo '<table style="margin-top:28px; border:none; width:100%;">';
    echo '<tr>';
    echo '<td style="border:none; width:50%; text-align:center;">
            Mengetahui,<br><b>Kepala Poskestren Al-Bahjah Bogor</b><br><br><br><br>
            <b><u>Ust. H. Ahmad Fauzi, S.Pd.I.</u></b><br>NIP. 2018.AB.BGR.004
          </td>';
    echo '<td style="border:none; width:50%; text-align:center;">
            Bogor, ' . tgl_indo(date('Y-m-d'), false) . '<br><b>Penanggung Jawab Medis</b><br><br><br><br>
            <b><u>' . htmlspecialchars($nama_penanggung_jawab) . '</u></b><br>SIP/STR Poskestren Al-Bahjah Bogor
          </td>';
    echo '</tr></table>';

    echo '<div style="margin-top:18px; font-size:8.5pt; color:#475569;">Dokumen resmi diterbitkan melalui Sistem Informasi Pelayanan Kesehatan Poskestren Al-Bahjah Bogor pada ' . date('d/m/Y H:i') . ' WIB.</div>';
    echo '</body></html>';
    exit();
}

// ==============================================================================
// 2. FITUR EKSPOR CSV BERSIH (DOWNLOAD LANGSUNG)
// ==============================================================================
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (ob_get_length()) {
        ob_end_clean();
    }

    $filename = "Laporan_Poskestren_" . $jenis_laporan . "_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($output, ['POS KESEHATAN PESANTREN (POSKESTREN) AL-BAHJAH CABANG BOGOR']);
    fputcsv($output, ['Perihal', $jenis_laporan === 'kunjungan' ? 'Laporan Rekapitulasi Pelayanan Klinis & Triase SAW' : 'Laporan Rekapitulasi Mutasi Penggunaan Obat']);
    fputcsv($output, ['Nomor Dokumen', $no_surat_resmi]);
    fputcsv($output, ['Periode', $tgl_mulai . ' s.d. ' . $tgl_selesai]);
    fputcsv($output, []);

    if ($jenis_laporan === 'kunjungan') {
        fputcsv($output, ['No Antrean', 'Tanggal Berobat', 'NIS', 'Nama Santri', 'Kamar Asrama', 'Keluhan Utama', 'Tekanan Darah', 'Suhu (C)', 'Prioritas SAW', 'Skor SAW', 'Diagnosis Dokter', 'Tindak Lanjut', 'Dokter Pemeriksa', 'Status']);
        $q_csv = $is_db_ready ? $conn->query("SELECT k.*, s.nama_lengkap, s.nis, s.kamar_asrama,
                                                     pk.tekanan_darah, pk.suhu_tubuh, pk.diagnosa_dokter, pk.rekomendasi_rawat, u.nama_lengkap AS nama_pemeriksa
                                              FROM kunjungan_sakit k
                                              JOIN santri s ON k.santri_id = s.id
                                              LEFT JOIN pemeriksaan_klinis pk ON pk.kunjungan_id = k.id
                                              LEFT JOIN users u ON pk.petugas_id = u.id
                                              WHERE DATE(k.tanggal_berobat) BETWEEN '{$esc_tgl_mulai}' AND '{$esc_tgl_selesai}'
                                              ORDER BY k.tanggal_berobat DESC, k.id DESC") : false;
        if ($q_csv) {
            while ($row = $q_csv->fetch_assoc()) {
                fputcsv($output, [
                    $row['no_antrean'],
                    $row['tanggal_berobat'],
                    $row['nis'],
                    $row['nama_lengkap'],
                    $row['kamar_asrama'] ?? '-',
                    $row['keluhan_utama'],
                    $row['tekanan_darah'] ?: '-',
                    $row['suhu_tubuh'] ?: '-',
                    label_prioritas_formal($row['tingkat_prioritas'], $row['skor_saw_akhir']),
                    $row['skor_saw_akhir'],
                    ($row['diagnosa_dokter'] && $row['diagnosa_dokter'] !== '-') ? $row['diagnosa_dokter'] : '-',
                    $row['rekomendasi_rawat'] ?: 'Rawat Jalan',
                    $row['dokter_pemeriksa'] ?: ($row['nama_pemeriksa'] ?: '-'),
                    label_status_antrean_formal($row['status_antrean'])
                ]);
            }
        }
    } else {
        fputcsv($output, ['Waktu Mutasi', 'Kode Obat', 'Nama Obat', 'Kategori', 'Jenis Mutasi', 'Jumlah', 'Satuan', 'Petugas', 'Keterangan']);
        $q_csv = $is_db_ready ? $conn->query("SELECT m.*, o.kode_obat, o.nama_obat, o.satuan, ok.nama_kategori, u.nama_lengkap AS nama_petugas
                                              FROM obat_mutasi_stok m
                                              JOIN obat o ON m.obat_id = o.id
                                              LEFT JOIN obat_kategori ok ON o.kategori_id = ok.id
                                              LEFT JOIN users u ON m.user_id = u.id
                                              WHERE DATE(m.created_at) BETWEEN '{$esc_tgl_mulai}' AND '{$esc_tgl_selesai}'
                                              ORDER BY m.created_at DESC, m.id DESC") : false;
        if ($q_csv) {
            while ($row = $q_csv->fetch_assoc()) {
                fputcsv($output, [
                    $row['created_at'],
                    $row['kode_obat'],
                    $row['nama_obat'],
                    $row['nama_kategori'] ?? '-',
                    strtoupper($row['jenis_mutasi']),
                    $row['jumlah'],
                    $row['satuan'],
                    $row['nama_petugas'] ?? '-',
                    $row['keterangan'] ?: '-'
                ]);
            }
        }
    }
    fclose($output);
    exit();
}

// ==============================================================================
// QUERY DATA UNTUK LAPORAN RESMI & RINGKASAN EKSEKUTIF
// ==============================================================================
$rows_kunjungan = [];
$rows_obat      = [];
$top_diag       = [];
$top_obat       = [];

$tot_periode   = 0;
$p1_periode    = 0;
$p2_periode    = 0;
$p3_periode    = 0;
$jalan_periode = 0;
$inap_periode  = 0;
$rujuk_periode = 0;
$selesai_count = 0;

$tot_mutasi    = 0;
$mutasi_masuk  = 0;
$mutasi_keluar = 0;
$mutasi_lain   = 0;

if ($is_db_ready) {
    $sql_lap_kunjungan = "SELECT k.*, s.nama_lengkap, s.nis, s.kamar_asrama, s.kompleks_asrama,
                                 pk.tekanan_darah, pk.suhu_tubuh, pk.nadi, pk.laju_respirasi, pk.saturasi_oksigen,
                                 pk.tingkat_kesadaran, pk.diagnosa_dokter, pk.tindakan_pertama, pk.rekomendasi_rawat,
                                 u.nama_lengkap AS nama_pemeriksa
                          FROM kunjungan_sakit k
                          JOIN santri s ON k.santri_id = s.id
                          LEFT JOIN pemeriksaan_klinis pk ON pk.kunjungan_id = k.id
                          LEFT JOIN users u ON pk.petugas_id = u.id
                          WHERE DATE(k.tanggal_berobat) BETWEEN '{$esc_tgl_mulai}' AND '{$esc_tgl_selesai}'
                          ORDER BY k.tanggal_berobat DESC, k.id DESC";
    $res_lap_kunjungan = $conn->query($sql_lap_kunjungan);
    if ($res_lap_kunjungan instanceof mysqli_result) {
        while ($row = $res_lap_kunjungan->fetch_assoc()) {
            $rows_kunjungan[] = $row;
            $tot_periode++;

            $pr = $row['tingkat_prioritas'];
            $sk = (float)$row['skor_saw_akhir'];
            if ($pr === 'P1_Gawat_Darurat' || $sk >= 0.80) {
                $p1_periode++;
            } elseif ($pr === 'P2_Mendesak' || $sk >= 0.50) {
                $p2_periode++;
            } else {
                $p3_periode++;
            }

            $rek = $row['rekomendasi_rawat'] ?? '';
            if ($rek === 'Rawat Inap Poskestren' || $row['status_antrean'] === 'rawat_inap') {
                $inap_periode++;
            } elseif ($rek === 'Rujuk RS' || $row['status_antrean'] === 'rujuk_faskes') {
                $rujuk_periode++;
            } elseif ($rek === 'Rawat Jalan' || $row['status_antrean'] === 'rawat_jalan') {
                $jalan_periode++;
            }

            if ($row['status_antrean'] === 'selesai') {
                $selesai_count++;
            }
        }
    }

    $sql_top_diag = "SELECT pk.diagnosa_dokter, COUNT(*) AS jml
                     FROM pemeriksaan_klinis pk
                     JOIN kunjungan_sakit k ON pk.kunjungan_id = k.id
                     WHERE DATE(k.tanggal_berobat) BETWEEN '{$esc_tgl_mulai}' AND '{$esc_tgl_selesai}'
                       AND pk.diagnosa_dokter IS NOT NULL AND pk.diagnosa_dokter != '' AND pk.diagnosa_dokter != '-'
                     GROUP BY pk.diagnosa_dokter ORDER BY jml DESC LIMIT 5";
    $res_top_diag = $conn->query($sql_top_diag);
    if ($res_top_diag instanceof mysqli_result) {
        $top_diag = $res_top_diag->fetch_all(MYSQLI_ASSOC);
    }

    $sql_top_obat = "SELECT o.nama_obat, o.satuan, SUM(rd.jumlah) AS total_keluar
                     FROM resep_obat_detail rd
                     JOIN resep_obat r ON rd.resep_id = r.id
                     JOIN kunjungan_sakit k ON r.kunjungan_id = k.id
                     JOIN obat o ON rd.obat_id = o.id
                     WHERE DATE(k.tanggal_berobat) BETWEEN '{$esc_tgl_mulai}' AND '{$esc_tgl_selesai}'
                       AND r.status_resep = 'selesai'
                     GROUP BY o.id ORDER BY total_keluar DESC LIMIT 5";
    $res_top_obat = $conn->query($sql_top_obat);
    if ($res_top_obat instanceof mysqli_result) {
        $top_obat = $res_top_obat->fetch_all(MYSQLI_ASSOC);
    }

    if ($jenis_laporan === 'obat') {
        $sql_lap_obat = "SELECT m.*, o.kode_obat, o.nama_obat, o.satuan, ok.nama_kategori, u.nama_lengkap AS nama_petugas
                         FROM obat_mutasi_stok m
                         JOIN obat o ON m.obat_id = o.id
                         LEFT JOIN obat_kategori ok ON o.kategori_id = ok.id
                         LEFT JOIN users u ON m.user_id = u.id
                         WHERE DATE(m.created_at) BETWEEN '{$esc_tgl_mulai}' AND '{$esc_tgl_selesai}'
                         ORDER BY m.created_at DESC, m.id DESC";
        $res_lap_obat = $conn->query($sql_lap_obat);
        if ($res_lap_obat instanceof mysqli_result) {
            while ($m = $res_lap_obat->fetch_assoc()) {
                $rows_obat[] = $m;
                $tot_mutasi++;
                if ($m['jenis_mutasi'] === 'masuk') {
                    $mutasi_masuk += (int)$m['jumlah'];
                } elseif ($m['jenis_mutasi'] === 'keluar') {
                    $mutasi_keluar += (int)$m['jumlah'];
                } else {
                    $mutasi_lain += (int)$m['jumlah'];
                }
            }
        }
    }
}

// Fungsi render dokumen surat resmi (dipakai ulang di tampilan web & print view agar identik dan tidak duplikat)
function render_dokumen_laporan_resmi($ctx) {
    extract($ctx);
    ?>
    <article class="formal-sheet bg-white text-[#111827] mx-auto">
        <!-- KOP SURAT RESMI -->
        <div class="kop-header pb-3 mb-5">
            <div class="flex items-center gap-4">
                <div class="w-16 h-16 shrink-0 flex items-center justify-center">
                    <svg class="w-16 h-16" viewBox="0 0 80 80" fill="none" xmlns="http://www.w3.org/2000/svg" aria-label="Lambang Poskestren Al-Bahjah">
                        <circle cx="40" cy="40" r="37" stroke="#0B3D2E" stroke-width="2.2" fill="#FFFFFF"/>
                        <circle cx="40" cy="40" r="33" stroke="#0B3D2E" stroke-width="0.9" fill="none"/>
                        <path d="M36 20C25.5 20 18 28.8 18 40C18 51.2 25.5 60 36 60C29.8 55 27 47.6 27 40C27 32.4 29.8 25 36 20Z" fill="#0B3D2E"/>
                        <path d="M44 27H51V36H60V44H51V53H44V44H35V36H44V27Z" fill="#16845B"/>
                    </svg>
                </div>
                <div class="flex-1 text-center pr-0 sm:pr-16">
                    <div class="text-[11px] sm:text-[12px] font-bold tracking-[0.12em] uppercase text-[#1F2937]">
                        Yayasan Lembaga Pengembangan Dakwah Al-Bahjah
                    </div>
                    <h1 class="text-[15px] sm:text-[18px] font-bold uppercase tracking-[0.04em] text-[#0B3D2E] leading-tight mt-0.5">
                        Pos Kesehatan Pesantren (Poskestren) Al-Bahjah
                    </h1>
                    <div class="text-[11px] font-bold uppercase tracking-[0.08em] text-[#1F2937] mt-0.5">
                        Cabang Kabupaten Bogor
                    </div>
                    <p class="text-[9.5px] sm:text-[10px] text-[#374151] leading-snug mt-1">
                        Jl. Raya Pondok Pesantren Al-Bahjah, Kec. Megamendung, Kab. Bogor, Jawa Barat 16770<br>
                        Telp. (0251) 824-9988 &bull; Layanan Medis 24 Jam: 0811-2233-4455 &bull; Pos-el: poskestren.bogor@albahjah.or.id
                    </p>
                </div>
            </div>
            <div class="kop-rule mt-3"></div>
        </div>

        <!-- JUDUL & IDENTITAS SURAT RESMI -->
        <section class="mb-5">
            <div class="text-center mb-4">
                <h2 class="text-[13px] sm:text-[14px] font-bold uppercase underline underline-offset-4 tracking-wide text-[#111827]">
                    <?= $jenis_laporan === 'kunjungan'
                        ? 'Laporan Rekapitulasi Pelayanan Kesehatan Santri dan Triase Medis'
                        : 'Laporan Rekapitulasi Mutasi dan Penggunaan Perbekalan Farmasi'; ?>
                </h2>
            </div>

            <table class="w-full text-[11px] sm:text-[11.5px] leading-relaxed border-collapse">
                <tbody>
                    <tr>
                        <td class="w-32 py-0.5 font-semibold align-top">Nomor Surat</td>
                        <td class="w-4 py-0.5 align-top">:</td>
                        <td class="py-0.5 font-mono text-[10.5px]"><?= htmlspecialchars($no_surat_resmi); ?></td>
                    </tr>
                    <tr>
                        <td class="py-0.5 font-semibold align-top">Sifat</td>
                        <td class="py-0.5 align-top">:</td>
                        <td class="py-0.5">Resmi / Arsip Administrasi Medis</td>
                    </tr>
                    <tr>
                        <td class="py-0.5 font-semibold align-top">Lampiran</td>
                        <td class="py-0.5 align-top">:</td>
                        <td class="py-0.5">1 (Satu) Berkas Rekapitulasi Data</td>
                    </tr>
                    <tr>
                        <td class="py-0.5 font-semibold align-top">Perihal</td>
                        <td class="py-0.5 align-top">:</td>
                        <td class="py-0.5 font-semibold">
                            <?= $jenis_laporan === 'kunjungan'
                                ? 'Laporan Pelayanan Klinis Santri dan Klasifikasi Prioritas Metode SAW'
                                : 'Laporan Mutasi Penerimaan dan Pengeluaran Stok Obat Unit Farmasi'; ?>
                        </td>
                    </tr>
                    <tr>
                        <td class="py-0.5 font-semibold align-top">Periode Data</td>
                        <td class="py-0.5 align-top">:</td>
                        <td class="py-0.5"><?= htmlspecialchars(tgl_indo($tgl_mulai, false)); ?> s.d. <?= htmlspecialchars(tgl_indo($tgl_selesai, false)); ?></td>
                    </tr>
                </tbody>
            </table>
        </section>

        <!-- PARAGRAF PEMBUKA FORMAL -->
        <section class="mb-5 text-[11.5px] leading-relaxed text-justify text-[#1F2937]">
            <p class="italic mb-2">Assalamu&rsquo;alaikum Warahmatullahi Wabarakatuh.</p>
            <?php if ($jenis_laporan === 'kunjungan'): ?>
                <p>
                    Dengan memanjatkan puji syukur ke hadirat Allah Subhanahu wa Ta&rsquo;ala, bersama ini kami sampaikan laporan rekapitulasi penyelenggaraan pelayanan kesehatan santri, penetapan skala prioritas kegawatdaruratan menggunakan metode <em>Simple Additive Weighting</em> (SAW), serta tindak lanjut penanganan medis pada Pos Kesehatan Pesantren (Poskestren) Al-Bahjah Cabang Bogor untuk periode <strong><?= htmlspecialchars(tgl_indo($tgl_mulai, false)); ?></strong> sampai dengan <strong><?= htmlspecialchars(tgl_indo($tgl_selesai, false)); ?></strong>.
                </p>
            <?php else: ?>
                <p>
                    Dengan memanjatkan puji syukur ke hadirat Allah Subhanahu wa Ta&rsquo;ala, bersama ini kami sampaikan laporan rekapitulasi mutasi penerimaan, pengeluaran resep dokter, serta pengendalian persediaan perbekalan farmasi pada Unit Farmasi Pos Kesehatan Pesantren (Poskestren) Al-Bahjah Cabang Bogor untuk periode <strong><?= htmlspecialchars(tgl_indo($tgl_mulai, false)); ?></strong> sampai dengan <strong><?= htmlspecialchars(tgl_indo($tgl_selesai, false)); ?></strong>.
                </p>
            <?php endif; ?>
        </section>

        <!-- BAGIAN I: IKHTISAR KUANTITATIF -->
        <section class="mb-5">
            <h3 class="text-[11.5px] font-bold uppercase tracking-wide text-[#0B3D2E] mb-2">
                I. Ikhtisar Rekapitulasi Periode Berjalan
            </h3>

            <?php if ($jenis_laporan === 'kunjungan'): ?>
                <table class="formal-table w-full text-center text-[10.5px]">
                    <thead>
                        <tr>
                            <th>Total Kunjungan</th>
                            <th>Prioritas P1 (Darurat)</th>
                            <th>Prioritas P2 (Mendesak)</th>
                            <th>Prioritas P3 (Biasa)</th>
                            <th>Rawat Jalan</th>
                            <th>Rawat Inap Poskestren</th>
                            <th>Rujukan Faskes/RS</th>
                            <th>Selesai Ditangani</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold text-[12px]"><?= $tot_periode; ?> santri</td>
                            <td class="font-bold"><?= $p1_periode; ?> kasus</td>
                            <td class="font-bold"><?= $p2_periode; ?> kasus</td>
                            <td class="font-bold"><?= $p3_periode; ?> kasus</td>
                            <td><?= $jalan_periode; ?> kasus</td>
                            <td><?= $inap_periode; ?> kasus</td>
                            <td><?= $rujuk_periode; ?> kasus</td>
                            <td><?= $selesai_count; ?> kasus</td>
                        </tr>
                    </tbody>
                </table>
            <?php else: ?>
                <table class="formal-table w-full text-center text-[10.5px]">
                    <thead>
                        <tr>
                            <th>Total Transaksi Mutasi</th>
                            <th>Total Stok Masuk</th>
                            <th>Total Stok Keluar</th>
                            <th>Penyesuaian / Lainnya</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="font-bold text-[12px]"><?= $tot_mutasi; ?> transaksi</td>
                            <td class="font-bold">+<?= $mutasi_masuk; ?> unit</td>
                            <td class="font-bold">-<?= $mutasi_keluar; ?> unit</td>
                            <td><?= $mutasi_lain; ?> unit</td>
                        </tr>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <!-- BAGIAN II: RINCIAN DATA RESMI -->
        <section class="mb-5">
            <h3 class="text-[11.5px] font-bold uppercase tracking-wide text-[#0B3D2E] mb-2">
                <?= $jenis_laporan === 'kunjungan'
                    ? 'II. Rincian Catatan Kunjungan Klinis dan Hasil Triase SAW'
                    : 'II. Rincian Catatan Mutasi Perbekalan Farmasi'; ?>
            </h3>

            <?php if ($jenis_laporan === 'kunjungan'): ?>
                <table class="formal-table w-full text-left text-[10px]">
                    <thead>
                        <tr>
                            <th class="w-7 text-center">No</th>
                            <th class="w-24">No. Antrean &amp; Tanggal</th>
                            <th class="w-36">Identitas Santri</th>
                            <th>Keluhan &amp; Tanda Vital</th>
                            <th class="w-28 text-center">Triase SAW</th>
                            <th class="w-40">Diagnosis &amp; Tindak Lanjut</th>
                            <th class="w-24 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($rows_kunjungan)): $no = 1; ?>
                            <?php foreach ($rows_kunjungan as $row):
                                $ttv_list = [];
                                if (!empty($row['tekanan_darah'])) $ttv_list[] = 'TD ' . htmlspecialchars($row['tekanan_darah']) . ' mmHg';
                                if (!empty($row['suhu_tubuh'])) $ttv_list[] = 'Suhu ' . htmlspecialchars($row['suhu_tubuh']) . '°C';
                                if (!empty($row['nadi'])) $ttv_list[] = 'Nadi ' . (int)$row['nadi'] . 'x/mnt';
                                if (!empty($row['saturasi_oksigen'])) $ttv_list[] = 'SpO2 ' . (int)$row['saturasi_oksigen'] . '%';
                                $ttv_text = !empty($ttv_list) ? implode(' | ', $ttv_list) : 'Belum tercatat';

                                $sk = (float)$row['skor_saw_akhir'];
                                $pr_label = label_prioritas_formal($row['tingkat_prioritas'], $sk);
                                $diag_txt = (!empty($row['diagnosa_dokter']) && $row['diagnosa_dokter'] !== '-')
                                    ? $row['diagnosa_dokter']
                                    : 'Belum ditetapkan';
                                $tindakan_txt = $row['rekomendasi_rawat'] ?: 'Rawat Jalan';
                                $dokter_txt = $row['dokter_pemeriksa'] ?: ($row['nama_pemeriksa'] ?: '');
                            ?>
                            <tr>
                                <td class="text-center font-semibold"><?= $no++; ?></td>
                                <td>
                                    <div class="font-bold text-[#0B3D2E] font-mono"><?= htmlspecialchars($row['no_antrean']); ?></div>
                                    <div class="text-[9px] text-[#4B5563] mt-0.5"><?= date('d/m/Y H:i', strtotime($row['tanggal_berobat'])); ?> WIB</div>
                                </td>
                                <td>
                                    <div class="font-bold text-[#111827]"><?= htmlspecialchars($row['nama_lengkap']); ?></div>
                                    <div class="text-[9px] text-[#4B5563] mt-0.5">
                                        NIS: <?= htmlspecialchars($row['nis']); ?><br>
                                        <?= htmlspecialchars($row['kamar_asrama'] ?? '-'); ?>
                                        <?= !empty($row['kompleks_asrama']) ? '(' . htmlspecialchars($row['kompleks_asrama']) . ')' : ''; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="font-medium text-[#111827]"><?= htmlspecialchars($row['keluhan_utama']); ?></div>
                                    <div class="text-[9px] text-[#4B5563] mt-0.5">TTV: <?= $ttv_text; ?></div>
                                </td>
                                <td class="text-center">
                                    <div class="font-bold <?= ($row['tingkat_prioritas'] === 'P1_Gawat_Darurat' || $sk >= 0.80) ? 'text-[#991B1B]' : 'text-[#111827]'; ?>">
                                        <?= htmlspecialchars($pr_label); ?>
                                    </div>
                                    <div class="text-[9px] font-mono text-[#374151] mt-0.5">
                                        Skor V: <?= number_format($sk, 3); ?>
                                    </div>
                                    <?php if (!empty($row['is_emergency_override'])): ?>
                                        <div class="text-[8.5px] font-bold uppercase text-[#991B1B] mt-0.5">Override Darurat</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="font-semibold text-[#111827]"><?= htmlspecialchars($diag_txt); ?></div>
                                    <div class="text-[9px] text-[#374151] mt-0.5">Disposisi: <?= htmlspecialchars($tindakan_txt); ?></div>
                                    <?php if (!empty($dokter_txt)): ?>
                                        <div class="text-[8.5px] text-[#4B5563] mt-0.5">Pemeriksa: <?= htmlspecialchars($dokter_txt); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center font-semibold">
                                    <?= htmlspecialchars(label_status_antrean_formal($row['status_antrean'])); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="py-6 text-center text-[#4B5563] italic">
                                    Tidak terdapat data kunjungan pelayanan kesehatan pada rentang tanggal yang dipilih.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <table class="formal-table w-full text-left text-[10px]">
                    <thead>
                        <tr>
                            <th class="w-8 text-center">No</th>
                            <th class="w-28">Waktu Transaksi</th>
                            <th class="w-24 text-center">Kode Obat</th>
                            <th>Nama Obat &amp; Kategori</th>
                            <th class="w-24 text-center">Jenis Mutasi</th>
                            <th class="w-24 text-center">Jumlah</th>
                            <th>Petugas &amp; Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($rows_obat)): $no = 1; ?>
                            <?php foreach ($rows_obat as $mut): $is_m = ($mut['jenis_mutasi'] === 'masuk'); ?>
                            <tr>
                                <td class="text-center font-semibold"><?= $no++; ?></td>
                                <td class="font-mono text-[9.5px]"><?= date('d/m/Y H:i', strtotime($mut['created_at'])); ?> WIB</td>
                                <td class="text-center font-mono font-bold"><?= htmlspecialchars($mut['kode_obat']); ?></td>
                                <td>
                                    <div class="font-bold text-[#111827]"><?= htmlspecialchars($mut['nama_obat']); ?></div>
                                    <div class="text-[9px] text-[#4B5563]"><?= htmlspecialchars($mut['nama_kategori'] ?? '-'); ?></div>
                                </td>
                                <td class="text-center font-bold uppercase"><?= htmlspecialchars($mut['jenis_mutasi']); ?></td>
                                <td class="text-center font-mono font-bold">
                                    <?= $is_m ? '+' : '-'; ?><?= (int)$mut['jumlah']; ?> <?= htmlspecialchars($mut['satuan']); ?>
                                </td>
                                <td>
                                    <div class="text-[#111827]"><?= htmlspecialchars($mut['keterangan'] ?: '-'); ?></div>
                                    <?php if (!empty($mut['nama_petugas'])): ?>
                                        <div class="text-[9px] text-[#4B5563] mt-0.5">Oleh: <?= htmlspecialchars($mut['nama_petugas']); ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="py-6 text-center text-[#4B5563] italic">
                                    Tidak terdapat catatan mutasi perbekalan farmasi pada rentang tanggal yang dipilih.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>

        <!-- BAGIAN III: REKAPITULASI POLA PENYAKIT & OBAT (JIKA ADA DATA) -->
        <?php if ($jenis_laporan === 'kunjungan' && (!empty($top_diag) || !empty($top_obat))): ?>
        <section class="mb-5">
            <h3 class="text-[11.5px] font-bold uppercase tracking-wide text-[#0B3D2E] mb-2">
                III. Rekapitulasi Diagnosis Dominan dan Pemakaian Obat Terbanyak
            </h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <table class="formal-table w-full text-[10px]">
                    <thead>
                        <tr>
                            <th class="w-8 text-center">No</th>
                            <th class="text-left">Diagnosis Medis Terbanyak</th>
                            <th class="w-20 text-center">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($top_diag)): $nd = 1; foreach ($top_diag as $td): ?>
                        <tr>
                            <td class="text-center"><?= $nd++; ?></td>
                            <td><?= htmlspecialchars($td['diagnosa_dokter']); ?></td>
                            <td class="text-center font-semibold"><?= (int)$td['jml']; ?> kasus</td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="3" class="text-center text-[#4B5563] italic">Belum terdapat diagnosis spesifik tercatat.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <table class="formal-table w-full text-[10px]">
                    <thead>
                        <tr>
                            <th class="w-8 text-center">No</th>
                            <th class="text-left">Obat Paling Banyak Diresepkan</th>
                            <th class="w-24 text-center">Total Keluar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($top_obat)): $no_o = 1; foreach ($top_obat as $to): ?>
                        <tr>
                            <td class="text-center"><?= $no_o++; ?></td>
                            <td><?= htmlspecialchars($to['nama_obat']); ?></td>
                            <td class="text-center font-semibold"><?= (int)$to['total_keluar']; ?> <?= htmlspecialchars($to['satuan']); ?></td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="3" class="text-center text-[#4B5563] italic">Belum terdapat resep obat selesai pada periode ini.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>

        <!-- PARAGRAF PENUTUP FORMAL -->
        <section class="mb-7 text-[11.5px] leading-relaxed text-justify text-[#1F2937]">
            <p class="mb-2">
                Demikian laporan rekapitulasi ini disusun dengan sebenar-benarnya berdasarkan data pencatatan rekam medis elektronik Poskestren Al-Bahjah Cabang Bogor untuk dipergunakan sebagai bahan evaluasi mutu pelayanan kesehatan serta pertanggungjawaban administrasi. Atas perhatian dan arahan Bapak Pimpinan, kami haturkan terima kasih.
            </p>
            <p class="italic">Wassalamu&rsquo;alaikum Warahmatullahi Wabarakatuh.</p>
        </section>

        <!-- LEMBAR PENGESAHAN & TANDA TANGAN RESMI -->
        <section class="signature-block grid grid-cols-2 gap-8 pt-2 text-[11px] text-[#111827]">
            <div class="text-center">
                <p>Mengetahui,</p>
                <p class="font-bold">Kepala Poskestren Al-Bahjah Bogor</p>
                <div class="h-20"></div>
                <p class="font-bold underline underline-offset-4">Ust. H. Ahmad Fauzi, S.Pd.I.</p>
                <p class="text-[10px] text-[#374151] mt-0.5">NIP. 2018.AB.BGR.004</p>
            </div>
            <div class="text-center">
                <p>Bogor, <?= htmlspecialchars(tgl_indo(date('Y-m-d'), false)); ?></p>
                <p class="font-bold">Penanggung Jawab Medis</p>
                <div class="h-20"></div>
                <p class="font-bold underline underline-offset-4"><?= htmlspecialchars($nama_penanggung_jawab); ?></p>
                <p class="text-[10px] text-[#374151] mt-0.5">SIP / STR Poskestren Al-Bahjah Bogor</p>
            </div>
        </section>

        <!-- CATATAN KAKI ARSIP -->
        <div class="doc-footer mt-8 pt-2.5 border-t border-[#CBD5E1] flex flex-wrap items-center justify-between gap-2 text-[9px] text-[#475569]">
            <span>Arsip Resmi Poskestren Al-Bahjah Cabang Bogor &bull; Dokumen <?= htmlspecialchars($no_surat_resmi); ?></span>
            <span>Waktu Cetak: <?= date('d/m/Y H:i'); ?> WIB</span>
        </div>
    </article>
    <?php
}

$doc_context = compact(
    'jenis_laporan', 'no_surat_resmi', 'tgl_mulai', 'tgl_selesai',
    'tot_periode', 'p1_periode', 'p2_periode', 'p3_periode',
    'jalan_periode', 'inap_periode', 'rujuk_periode', 'selesai_count',
    'tot_mutasi', 'mutasi_masuk', 'mutasi_keluar', 'mutasi_lain',
    'rows_kunjungan', 'rows_obat', 'top_diag', 'top_obat', 'nama_penanggung_jawab'
);

// CSS shared untuk lembar dokumen resmi
$formal_css = '
    .formal-sheet {
        max-width: 210mm;
        padding: 16mm 16mm 14mm 16mm;
        border: 1px solid #cbd5e1;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        font-family: "Times New Roman", Georgia, serif;
    }
    .formal-sheet table.formal-table {
        font-family: "Inter", Arial, sans-serif;
        border-collapse: collapse;
    }
    .formal-sheet table.formal-table th {
        background-color: #f1f5f3;
        color: #0B3D2E;
        font-weight: 700;
        border: 1px solid #475569;
        padding: 6px 8px;
        line-height: 1.3;
    }
    .formal-sheet table.formal-table td {
        border: 1px solid #64748b;
        padding: 6px 8px;
        vertical-align: top;
        line-height: 1.35;
    }
    .kop-rule {
        border-top: 2.5px solid #0B3D2E;
        border-bottom: 1px solid #0B3D2E;
        height: 3px;
    }
    @page {
        size: A4 portrait;
        margin: 12mm 14mm 12mm 14mm;
    }
    @media print {
        body { background: #ffffff !important; margin: 0 !important; padding: 0 !important; }
        .no-print { display: none !important; }
        .main-content, .main-content > main { padding: 0 !important; margin: 0 !important; overflow: visible !important; }
        .formal-sheet {
            max-width: 100% !important;
            width: 100% !important;
            padding: 0 !important;
            border: none !important;
            box-shadow: none !important;
            margin: 0 !important;
        }
        table.formal-table { page-break-inside: auto; }
        table.formal-table tr { page-break-inside: avoid; page-break-after: auto; }
        table.formal-table thead { display: table-header-group; }
        .signature-block { page-break-inside: avoid; }
    }
';

// ==============================================================================
// 3. MODE CETAK DOKUMEN MANDIRI (?print=1)
// ==============================================================================
if (isset($_GET['print']) && $_GET['print'] === '1') {
    if (ob_get_length()) {
        ob_end_clean();
    }
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Cetak Laporan Resmi — Poskestren Al-Bahjah Bogor</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
        <style><?= $formal_css; ?></style>
    </head>
    <body class="bg-[#eef2f0] text-[#111827] pb-10">
        <div class="no-print bg-white border-b border-[#d8e6de] sticky top-0 z-20 mb-6">
            <div class="max-w-[210mm] mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-bold text-[#0B3D2E]">Pratinjau Dokumen Siap Cetak (A4)</p>
                    <p class="text-[11px] text-[#64756D]">Nomor: <?= htmlspecialchars($no_surat_resmi); ?> &bull; Periode <?= htmlspecialchars(tgl_indo($tgl_mulai, false)); ?> s.d. <?= htmlspecialchars(tgl_indo($tgl_selesai, false)); ?></p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="laporan.php?tgl_mulai=<?= urlencode($tgl_mulai); ?>&tgl_selesai=<?= urlencode($tgl_selesai); ?>&jenis=<?= urlencode($jenis_laporan); ?>"
                       class="px-3.5 py-2 rounded-lg border border-[#d1ddd7] bg-white hover:bg-[#f0f4f2] text-xs font-semibold text-[#0B3D2E] transition">
                        Kembali ke Laporan
                    </a>
                    <button type="button" onclick="window.print()"
                            class="px-4 py-2 rounded-lg bg-[#16845B] hover:bg-[#0B3D2E] text-white text-xs font-semibold transition cursor-pointer">
                        Cetak / Simpan PDF
                    </button>
                </div>
            </div>
        </div>

        <div class="px-3 sm:px-6 print:px-0">
            <?php render_dokumen_laporan_resmi($doc_context); ?>
        </div>
    </body>
    </html>
    <?php
    exit();
}

// ==============================================================================
// 4. TAMPILAN HALAMAN ADMIN / PETUGAS (DALAM LAYOUT HEADER.PHP)
// ==============================================================================
require_once 'header.php';
?>

<style><?= $formal_css; ?></style>

<!-- FILTER PERIODE & EKSPOR -->
<div class="card p-5 mb-6 no-print">
    <form method="GET" action="laporan.php" class="flex flex-col xl:flex-row xl:items-end justify-between gap-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end gap-3">
            <div>
                <label class="block text-xs font-semibold text-[#182923] mb-1">Tanggal Mulai</label>
                <input type="date" name="tgl_mulai" value="<?= htmlspecialchars($tgl_mulai); ?>" class="input-field !w-auto">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#182923] mb-1">Tanggal Selesai</label>
                <input type="date" name="tgl_selesai" value="<?= htmlspecialchars($tgl_selesai); ?>" class="input-field !w-auto">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#182923] mb-1">Jenis Laporan</label>
                <select name="jenis" class="input-field !w-auto">
                    <option value="kunjungan" <?= $jenis_laporan === 'kunjungan' ? 'selected' : ''; ?>>Pelayanan Klinis &amp; Triase SAW</option>
                    <option value="obat" <?= $jenis_laporan === 'obat' ? 'selected' : ''; ?>>Mutasi Penggunaan Stok Obat</option>
                </select>
            </div>

            <div>
                <button type="submit" class="btn-green">
                    <i data-lucide="filter" class="w-4 h-4"></i>
                    <span>Tampilkan Data</span>
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="laporan.php?tgl_mulai=<?= urlencode($tgl_mulai); ?>&tgl_selesai=<?= urlencode($tgl_selesai); ?>&jenis=<?= urlencode($jenis_laporan); ?>&print=1"
               target="_blank"
               class="btn-green">
                <i data-lucide="printer" class="w-4 h-4"></i>
                <span>Cetak Dokumen Resmi</span>
            </a>

            <a href="laporan.php?tgl_mulai=<?= urlencode($tgl_mulai); ?>&tgl_selesai=<?= urlencode($tgl_selesai); ?>&jenis=<?= urlencode($jenis_laporan); ?>&export=excel"
               class="btn-outline">
                <i data-lucide="file-spreadsheet" class="w-4 h-4 text-[#16845B]"></i>
                <span>Unduh Excel (.xls)</span>
            </a>

            <a href="laporan.php?tgl_mulai=<?= urlencode($tgl_mulai); ?>&tgl_selesai=<?= urlencode($tgl_selesai); ?>&jenis=<?= urlencode($jenis_laporan); ?>&export=csv"
               download="Laporan_Poskestren.csv"
               class="btn-outline">
                <i data-lucide="download" class="w-4 h-4 text-[#64756D]"></i>
                <span>Unduh CSV</span>
            </a>
        </div>
    </form>
</div>

<!-- PRATINJAU LEMBAR LAPORAN RESMI A4 -->
<div class="mb-6 overflow-x-auto pb-2">
    <?php render_dokumen_laporan_resmi($doc_context); ?>
</div>

<?php require_once 'footer.php'; ?>
