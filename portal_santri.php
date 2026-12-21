<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'santri') {
    header('Location: login.php');
    exit;
}

$nama_santri = $_SESSION['nama'] ?? 'Hamidah Qudsyiatun Nufus';
$nis_santri = $_SESSION['nis'] ?? '2411070087';
$dokter_jaga = $_SESSION['dokter_aktif'] ?? [
    'nama' => 'Dr. dr. H. Moh. Faqih, Sp.A',
    'spesialisasi' => 'Dokter Spesialis Anak & Kesehatan Pesantren',
    'jadwal' => 'Senin & Kamis (09.00 - 13.00 WIB)'
];

// Simulasi Riwayat Rekam Medis Sesuai Nama Santri
$all_medical_records = [
    'Hamidah Qudsyiatun Nufus' => [
        ['tanggal' => '15 Agustus 2026', 'keluhan' => 'Pusing & Masuk Angin Ringan', 'diagnosa' => 'Fatigue / Kelelahan Ringan', 'tindakan' => 'Pemberian Vitamin & Istirahat 1 Jam', 'status' => 'Selesai'],
        ['tanggal' => '20 September 2026', 'keluhan' => 'Demam ringan & Batuk', 'diagnosa' => 'Faringitis Akut', 'tindakan' => 'Pemberian Paracetamol & Lozenges', 'status' => 'Selesai']
    ],
    'Ahmad Fauzan' => [
        ['tanggal' => '24 Oktober 2026', 'keluhan' => 'Demam tinggi mendadak (39.5°C)', 'diagnosa' => 'Febris Tinggi / Suspek Infeksi', 'tindakan' => 'Kompres Hangat & Infus Observasi Poskes', 'status' => 'Dirawat / Di Poskes']
    ]
];

$riwayat_santri = $all_medical_records[$nama_santri] ?? [
    ['tanggal' => 'Hari Ini', 'keluhan' => 'Pemeriksaan Rutin Berkala', 'diagnosa' => 'Sehat / Normal', 'tindakan' => 'Edukasi Kesehatan', 'status' => 'Normal']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Santri — Poskestren Al-Bahjah Bogor</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        'primary-green': '#16845B',
                        'deep-green': '#0B3D2E',
                        'warm-yellow': '#F4C542',
                        'emergency-red': '#D64545',
                        'app-bg': '#F5F8F6',
                        'text-main': '#182923',
                        'text-muted': '#64756D',
                        'border-color': '#DCE7E0',
                    },
                    fontFamily: { sans: ['Inter', 'sans-serif'] }
                }
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>body { font-family: 'Inter', sans-serif; background-color: #F5F8F6; color: #182923; }</style>
<?php include_once __DIR__ . '/motion_head.php'; ?>
</head>
<body class="bg-app-bg text-text-main min-h-screen flex flex-col justify-between">

    <header class="bg-white border-b border-border-color sticky top-0 z-30">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 h-16 flex justify-between items-center">
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 pk-logo-badge rounded-lg p-0.5 flex items-center justify-center">
                    <img src="assets/img/logo-albahjah-bogor.png" alt="Logo Al-Bahjah Bogor">
                </div>
                <div>
                    <span class="text-sm font-bold text-deep-green block leading-tight">Portal Santri</span>
                    <span class="text-xs text-text-muted">Poskestren Al-Bahjah Bogor</span>
                </div>
            </div>
            <div class="flex items-center gap-2.5 sm:gap-3">
                <button type="button" data-pk-theme-toggle="1" onclick="window.pkToggleTheme()" class="pk-theme-btn" title="Ganti Tema Terang/Gelap">
                    <span>Gelap</span>
                </button>
                <div class="text-right hidden sm:block">
                    <p class="text-xs font-bold text-deep-green"><?php echo htmlspecialchars($nama_santri); ?></p>
                    <p class="text-[11px] text-text-muted">NIS: <?php echo htmlspecialchars($nis_santri); ?></p>
                </div>
                <a href="logout.php" class="px-3 py-1.5 bg-red-50 hover:bg-emergency-red text-emergency-red hover:text-white rounded-lg border border-red-200 text-xs font-semibold transition-colors" title="Keluar">
                    Keluar
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 sm:px-6 py-6 space-y-5 w-full">
        <?php
        $status_terakhir = $riwayat_santri[0]['status'] ?? 'Normal';
        $is_santri_sakit = (stripos($status_terakhir, 'dirawat') !== false || stripos($status_terakhir, 'sakit') !== false || stripos($status_terakhir, 'antre') !== false);
        ?>
        <div class="bg-white border border-border-color p-5 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-deep-green"><?php echo htmlspecialchars($nama_santri); ?></h1>
                <p class="text-xs text-text-muted mt-0.5">Rekam medis dan riwayat pemeriksaan kesehatan di Poskestren Al-Bahjah Bogor.</p>
            </div>
            <div class="px-3.5 py-2.5 rounded-lg bg-app-bg border border-border-color text-left sm:text-right shrink-0">
                <span class="text-[10px] uppercase font-semibold text-text-muted block">Status Kondisi</span>
                <span class="text-xs font-bold <?php echo $is_santri_sakit ? 'text-emergency-red' : 'text-primary-green'; ?> block mt-0.5">
                    <?php echo $is_santri_sakit ? 'Sedang Sakit / Dalam Perawatan' : 'Sudah Sembuh / Sehat'; ?>
                </span>
            </div>
        </div>

        <!-- Dokter Pemeriksa Aktif -->
        <div class="bg-white p-5 rounded-xl border border-border-color flex items-start gap-3.5">
            <div class="w-10 h-10 bg-emerald-50 text-primary-green border border-emerald-200 rounded-lg flex items-center justify-center shrink-0">
                <i data-lucide="stethoscope" class="w-5 h-5"></i>
            </div>
            <div class="space-y-0.5">
                <span class="text-[11px] font-semibold text-primary-green">Dokter Penanggung Jawab Poskes</span>
                <h3 class="text-sm font-bold text-deep-green"><?php echo htmlspecialchars($dokter_jaga['nama']); ?></h3>
                <p class="text-xs text-text-muted"><?php echo htmlspecialchars($dokter_jaga['spesialisasi']); ?> &bull; Jadwal: <?php echo htmlspecialchars($dokter_jaga['jadwal']); ?></p>
            </div>
        </div>

        <!-- Rekam Medis Sesuai Nama Santri -->
        <div class="bg-white rounded-xl border border-border-color p-5 space-y-4">
            <h2 class="text-sm font-bold text-deep-green">Rekam Medis &amp; Riwayat Kunjungan</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-app-bg text-text-muted border-b border-border-color uppercase font-semibold">
                        <tr>
                            <th class="px-4 py-3">Tanggal</th>
                            <th class="px-4 py-3">Keluhan Utama</th>
                            <th class="px-4 py-3">Diagnosa Medis</th>
                            <th class="px-4 py-3">Tindakan / Terapi</th>
                            <th class="px-4 py-3 text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-color text-text-main">
                        <?php foreach ($riwayat_santri as $rm): ?>
                            <tr>
                                <td class="px-4 py-4 font-medium"><?php echo $rm['tanggal']; ?></td>
                                <td class="px-4 py-4"><?php echo $rm['keluhan']; ?></td>
                                <td class="px-4 py-4 font-bold text-deep-green"><?php echo $rm['diagnosa']; ?></td>
                                <td class="px-4 py-4"><?php echo $rm['tindakan']; ?></td>
                                <td class="px-4 py-4 text-right">
                                    <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold text-[10px]"><?php echo $rm['status']; ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <footer class="bg-deep-green text-white py-6 mt-12 text-center text-xs text-gray-300">
        &copy; 2026 Poskestren Al-Bahjah Bogor. Portal Santri Terpadu.
    </footer>

    <script>lucide.createIcons();</script>
</body>
</html>