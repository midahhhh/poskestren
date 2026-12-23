<?php
// index.php - Beranda Publik Poskestren Al-Bahjah Bogor
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'koneksi.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Poskestren Al-Bahjah Bogor - Sistem Triase & Kesehatan Santri</title>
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
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #F5F8F6; color: #182923; }
        .chat-drawer { transition: transform 0.3s ease-in-out, opacity 0.3s ease-in-out; }
    </style>
<?php include_once __DIR__ . '/motion_head.php'; ?>
</head>
<body class="bg-app-bg text-text-main flex flex-col min-h-screen scroll-smooth">

    <!-- NAVBAR -->
    <header class="sticky top-0 z-40 bg-white border-b border-border-color">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="flex justify-between items-center h-16">
                <a href="#" class="flex items-center space-x-2.5">
                    <div class="w-10 h-10 pk-logo-badge rounded-lg p-0.5 flex items-center justify-center">
                        <img src="assets/img/logo-albahjah-bogor.png" alt="Logo Al-Bahjah Bogor">
                    </div>
                    <div>
                        <span class="text-sm font-bold text-deep-green block leading-tight">Poskestren</span>
                        <span class="text-[11px] text-text-muted font-medium block">Al-Bahjah Bogor</span>
                    </div>
                </a>

                <nav class="hidden md:flex items-center space-x-6">
                    <a href="#tentang" class="text-xs font-semibold text-text-muted hover:text-deep-green transition-colors">Tentang Sistem</a>
                    <a href="#latar-belakang" class="text-xs font-semibold text-text-muted hover:text-deep-green transition-colors">Profil Pesantren</a>
                    <a href="#alur-pelayanan" class="text-xs font-semibold text-text-muted hover:text-deep-green transition-colors">Alur Pelayanan</a>
                </nav>

                <div class="hidden md:flex items-center space-x-2.5">
                    <button type="button" data-pk-theme-toggle="1" onclick="window.pkToggleTheme()" class="pk-theme-btn" title="Ganti Tema Terang/Gelap">
                        <span>Gelap</span>
                    </button>
                    <a href="login_petugas.php" class="inline-flex items-center px-3.5 py-2 text-xs font-semibold text-deep-green border border-border-color hover:bg-app-bg rounded-lg transition gap-1.5">
                        <i data-lucide="stethoscope" class="w-3.5 h-3.5"></i> Petugas Medis
                    </a>
                    <a href="login.php" class="inline-flex items-center px-4 py-2 text-xs font-semibold text-white bg-primary-green hover:bg-deep-green rounded-lg transition gap-1.5">
                        <i data-lucide="user-check" class="w-3.5 h-3.5"></i> Portal Wali Santri
                    </a>
                </div>

                <div class="flex md:hidden items-center gap-2">
                    <button type="button" data-pk-theme-toggle="1" data-pk-theme-compact="1" onclick="window.pkToggleTheme()" class="pk-theme-btn" title="Ganti Tema Terang/Gelap"></button>
                    <button id="mobile-menu-btn" class="p-2 rounded-lg text-text-muted hover:text-text-main hover:bg-app-bg">
                        <i data-lucide="menu" class="w-5 h-5"></i>
                    </button>
                </div>
            </div>
        </div>

        <div id="mobile-menu" class="hidden md:hidden bg-white border-b border-border-color px-4 pt-2 pb-4 space-y-1.5 text-sm">
            <a href="#tentang" class="block px-3 py-2 rounded-lg font-medium text-text-main hover:bg-app-bg">Tentang Sistem</a>
            <a href="#latar-belakang" class="block px-3 py-2 rounded-lg font-medium text-text-main hover:bg-app-bg">Profil Pesantren</a>
            <a href="#alur-pelayanan" class="block px-3 py-2 rounded-lg font-medium text-text-main hover:bg-app-bg">Alur Pelayanan</a>
            <a href="login_petugas.php" class="block px-3 py-2 rounded-lg font-medium text-deep-green hover:bg-app-bg">Login Petugas Medis</a>
            <a href="login.php" class="block w-full text-center px-4 py-2 mt-2 font-semibold text-white bg-primary-green rounded-lg">Portal Wali Santri</a>
        </div>
    </header>

    <!-- HERO SECTION -->
    <section class="bg-white py-12 md:py-16 border-b border-border-color">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                <div class="lg:col-span-7 space-y-4">
                    <p class="text-xs font-semibold text-primary-green">Pos Kesehatan Pesantren Al-Bahjah Cabang Bogor</p>
                    <h1 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-deep-green leading-tight">
                        Layanan Kesehatan &amp; Triase Digital Santri Al-Bahjah Bogor
                    </h1>
                    <p class="text-text-muted text-sm sm:text-base leading-relaxed">
                        Sistem pendukung keputusan triase medis (SAW), rekam medis santri, layanan farmasi, dan pemantauan kesehatan untuk wali santri secara terpadu.
                    </p>
                    <div class="flex flex-wrap gap-3 pt-2">
                        <a href="login.php" class="inline-flex items-center px-5 py-2.5 text-sm font-semibold text-white bg-primary-green hover:bg-deep-green rounded-lg transition gap-2">
                            <i data-lucide="user-check" class="w-4 h-4"></i> Akses Portal Wali Santri
                        </a>
                        <button onclick="toggleChat()" class="inline-flex items-center px-5 py-2.5 text-sm font-semibold text-deep-green bg-app-bg border border-border-color hover:bg-slate-100 rounded-lg transition gap-2">
                            <i data-lucide="message-square" class="w-4 h-4 text-primary-green"></i> Tanya Layanan Poskestren
                        </button>
                    </div>
                </div>
                <div class="lg:col-span-5">
                    <div class="bg-app-bg p-5 sm:p-6 rounded-xl border border-border-color space-y-4">
                        <div class="flex items-center justify-between border-b border-border-color pb-3.5">
                            <div>
                                <div class="text-xs text-text-muted">Status Operasional</div>
                                <div class="text-base font-bold text-deep-green">Siaga 24 Jam (Triase Darurat)</div>
                            </div>
                            <span class="px-2.5 py-1 rounded-md text-xs font-semibold bg-emerald-50 text-primary-green border border-emerald-200">Aktif</span>
                        </div>
                        <div class="space-y-2.5 text-xs sm:text-sm">
                            <div class="flex justify-between">
                                <span class="text-text-muted">Poli Pemeriksaan Rutin</span>
                                <span class="font-semibold text-text-main">08.00 – 16.00 WIB</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-text-muted">Kunjungan Dokter</span>
                                <span class="font-semibold text-text-main">Sesuai Jadwal Shift</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-text-muted">Ruang Observasi &amp; Rawat Inap</span>
                                <span class="font-semibold text-primary-green">Putra &amp; Putri (24 Jam)</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-text-muted">Hotline Darurat</span>
                                <a href="tel:082125359515" class="font-mono font-bold text-emergency-red hover:underline">082125359515</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- TENTANG SISTEM -->
    <section id="tentang" class="py-12 md:py-14 bg-app-bg">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="max-w-2xl mb-8 space-y-2">
                <h2 class="text-xl sm:text-2xl font-bold text-deep-green">Tentang Sistem SPK Poskestren</h2>
                <p class="text-text-muted text-xs sm:text-sm leading-relaxed">
                    Dikembangkan untuk membantu tenaga kesehatan pesantren menentukan prioritas penanganan medis secara terukur dan terhubung dengan rekam medis serta farmasi.
                </p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div class="bg-white p-5 rounded-xl border border-border-color space-y-2.5">
                    <div class="w-9 h-9 bg-emerald-50 text-primary-green border border-emerald-200 rounded-lg flex items-center justify-center">
                        <i data-lucide="sliders" class="w-4 h-4"></i>
                    </div>
                    <h3 class="text-sm sm:text-base font-bold text-deep-green">Metode Triase Prioritas SAW</h3>
                    <p class="text-xs text-text-muted leading-relaxed">Urutan penanganan santri ditentukan berdasarkan skor klinis (suhu, skala nyeri, komorbid, durasi keluhan, dan tanda vital) serta dukungan Emergency Override.</p>
                </div>
                <div class="bg-white p-5 rounded-xl border border-border-color space-y-2.5">
                    <div class="w-9 h-9 bg-emerald-50 text-primary-green border border-emerald-200 rounded-lg flex items-center justify-center">
                        <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                    </div>
                    <h3 class="text-sm sm:text-base font-bold text-deep-green">Rekam Medis &amp; Farmasi Terpadu</h3>
                    <p class="text-xs text-text-muted leading-relaxed">Riwayat pemeriksaan dokter, diagnosis, resep elektronik, dan mutasi stok obat terhubung dalam satu sistem untuk mencegah kesalahan pemberian terapi.</p>
                </div>
                <div class="bg-white p-5 rounded-xl border border-border-color space-y-2.5">
                    <div class="w-9 h-9 bg-emerald-50 text-primary-green border border-emerald-200 rounded-lg flex items-center justify-center">
                        <i data-lucide="users" class="w-4 h-4"></i>
                    </div>
                    <h3 class="text-sm sm:text-base font-bold text-deep-green">Portal Wali &amp; Santri</h3>
                    <p class="text-xs text-text-muted leading-relaxed">Wali santri dapat memantau kondisi kesehatan ananda, diagnosis dokter, resep obat, dan riwayat kunjungan dengan tetap menjaga privasi data medis.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- LATAR BELAKANG -->
    <section id="latar-belakang" class="py-12 md:py-14 bg-white border-y border-border-color">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                <div class="lg:col-span-6 space-y-3">
                    <h2 class="text-xl sm:text-2xl font-bold text-deep-green">
                        Pondok Pesantren Al-Bahjah Bogor
                    </h2>
                    <p class="text-text-muted text-xs sm:text-sm leading-relaxed">
                        Pondok Pesantren Al-Bahjah Bogor merupakan bagian dari Lembaga Pengembangan Dakwah (LPD) Al-Bahjah yang diasuh oleh <strong class="text-text-main">Buya Yahya</strong>, berfokus pada pembinaan akhlak, pendidikan Al-Qur'an, dan tafaqquh fiddin.
                    </p>
                    <p class="text-text-muted text-xs sm:text-sm leading-relaxed">
                        <strong class="text-text-main">Poskestren Al-Bahjah Bogor</strong> bertugas menjaga kesehatan fisik santri, melakukan skrining keluhan harian, serta menyiapkan pertolongan pertama dan rujukan medis apabila diperlukan.
                    </p>
                </div>
                <div class="lg:col-span-6">
                    <div class="bg-app-bg p-5 sm:p-6 rounded-xl border border-border-color space-y-4">
                        <h3 class="text-sm sm:text-base font-bold text-deep-green border-b border-border-color pb-2.5">Misi Pelayanan Poskestren</h3>
                        <ul class="space-y-3">
                            <?php foreach ([
                                "Memberikan pertolongan pertama kesehatan yang cepat dan sesuai kaidah medis.",
                                "Mewujudkan lingkungan santri yang bersih, higienis, dan tertib sanitasi kamar.",
                                "Menyediakan akses informasi riwayat kesehatan yang jelas dan dapat dipertanggungjawabkan kepada wali santri."
                            ] as $misi): ?>
                            <li class="flex items-start gap-2.5">
                                <div class="p-1 bg-white border border-emerald-200 text-primary-green rounded mt-0.5 flex-shrink-0">
                                    <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                </div>
                                <span class="text-xs sm:text-sm text-text-main"><?= $misi; ?></span>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ALUR PELAYANAN -->
    <section id="alur-pelayanan" class="py-12 md:py-14 bg-app-bg">
        <div class="max-w-6xl mx-auto px-4 sm:px-6">
            <div class="max-w-2xl mb-8 space-y-2">
                <h2 class="text-xl sm:text-2xl font-bold text-deep-green">Alur Pelayanan Kesehatan Poskestren</h2>
                <p class="text-text-muted text-xs sm:text-sm">Tahapan pelayanan dari kedatangan santri, skrining triase, pemeriksaan dokter, hingga penyerahan obat.</p>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <?php
                $steps = [
                    ['num'=>'01','color'=>'bg-deep-green','title'=>'Kedatangan & Registrasi','desc'=>'Santri datang ke Poskestren dan didata oleh petugas menggunakan NIS atau nama lengkap.'],
                    ['num'=>'02','color'=>'bg-primary-green','title'=>'Pemeriksaan & Triase SAW','desc'=>'Petugas mencatat tanda vital awal dan sistem menghitung prioritas antrean (P1/P2/P3).'],
                    ['num'=>'03','color'=>'bg-deep-green','title'=>'Tindakan Medis & RME','desc'=>'Dokter menetapkan diagnosis, keputusan rawat (Rawat Jalan/Inap/Rujukan RS), dan resep obat.'],
                    ['num'=>'04','color'=>'bg-primary-green','title'=>'Penyerahan Obat / Izin','desc'=>'Farmasi menyiapkan obat sesuai resep dan status izin istirahat belajar diterbitkan.'],
                ];
                foreach ($steps as $step):
                ?>
                <div class="bg-white p-5 rounded-xl border border-border-color space-y-2.5">
                    <div class="w-8 h-8 <?= $step['color']; ?> text-white rounded-lg flex items-center justify-center font-bold text-xs"><?= $step['num']; ?></div>
                    <h3 class="text-sm font-bold text-deep-green"><?= $step['title']; ?></h3>
                    <p class="text-xs text-text-muted leading-relaxed"><?= $step['desc']; ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- FOOTER -->
    <footer class="bg-deep-green text-white mt-auto border-t border-primary-green/20">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-10">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
                <div class="space-y-3 md:col-span-2">
                    <div class="flex items-center space-x-2.5">
                        <div class="w-9 h-9 pk-logo-badge rounded-lg p-0.5 flex items-center justify-center">
                            <img src="assets/img/logo-albahjah-bogor.png" alt="Logo Al-Bahjah Bogor">
                        </div>
                        <span class="text-base font-bold">Poskestren Al-Bahjah Bogor</span>
                    </div>
                    <p class="text-xs text-gray-300 max-w-sm leading-relaxed">Sistem Informasi Triase Medis SAW &amp; Manajemen Kesehatan Santri Terpadu.</p>
                </div>
                <div>
                    <h4 class="text-xs font-semibold text-warm-yellow mb-3">Navigasi Cepat</h4>
                    <ul class="space-y-1.5 text-xs text-gray-300">
                        <li><a href="#tentang" class="hover:text-white transition-colors">Tentang Sistem</a></li>
                        <li><a href="#latar-belakang" class="hover:text-white transition-colors">Profil Pesantren</a></li>
                        <li><a href="#alur-pelayanan" class="hover:text-white transition-colors">Alur Pelayanan</a></li>
                        <li><a href="login.php" class="hover:text-white transition-colors">Portal Wali Santri</a></li>
                        <li><a href="login_petugas.php" class="hover:text-white transition-colors">Login Petugas Medis</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="text-xs font-semibold text-warm-yellow mb-3">Kontak Darurat</h4>
                    <p class="text-xs text-gray-300 leading-relaxed mb-2">Kampus Pondok Pesantren Al-Bahjah Bogor, Jawa Barat.</p>
                    <a href="tel:082125359515" class="text-xs font-mono text-gray-200 hover:text-white block mb-2.5">Hotline: 082125359515</a>
                    <button onclick="toggleChat()" class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold bg-primary-green hover:bg-emerald-700 rounded-lg transition-colors">
                        <i data-lucide="message-square" class="w-3.5 h-3.5"></i> Layanan CS Poskestren
                    </button>
                </div>
            </div>
            <?php $idx_lic = function_exists('get_active_license') && isset($conn) ? get_active_license($conn) : null; ?>
            <div class="border-t border-gray-700/60 mt-8 pt-6 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-gray-400">
                <span>&copy; <?= date('Y'); ?> Poskestren Al-Bahjah Bogor. All rights reserved.</span>
                <?php if ($idx_lic): ?>
                <span class="text-[11px] text-emerald-200/90">
                    Lisensi Resmi: <strong class="font-mono"><?= htmlspecialchars($idx_lic['license_key']); ?></strong> &bull; Multi-Device (Maks. <?= (int)$idx_lic['max_devices_per_user']; ?> perangkat/akun)
                </span>
                <?php endif; ?>
            </div>
        </div>
    </footer>

    <!-- CS CHAT WIDGET -->
    <div class="fixed bottom-6 right-6 z-50">
        <button id="chat-toggle-btn" onclick="toggleChat()" class="w-12 h-12 bg-primary-green hover:bg-deep-green text-white rounded-full flex items-center justify-center shadow-lg transition relative" title="Chat Bantuan Poskestren">
            <i data-lucide="message-circle" class="w-5 h-5"></i>
        </button>

        <div id="chat-box" class="hidden absolute bottom-14 right-0 w-[calc(100vw-2rem)] sm:w-96 bg-white rounded-xl shadow-lg border border-border-color overflow-hidden chat-drawer">
            <div class="bg-deep-green px-4 py-3 text-white flex justify-between items-center">
                <div>
                    <h4 class="text-xs sm:text-sm font-bold">Layanan Bantuan Poskestren</h4>
                    <p class="text-[11px] text-emerald-200">Asisten informasi &amp; petugas siaga</p>
                </div>
                <button onclick="toggleChat()" class="text-gray-300 hover:text-white p-1 rounded-lg hover:bg-white/10 transition-colors"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>

            <div id="chat-messages" class="p-4 h-72 overflow-y-auto space-y-3 bg-app-bg text-xs">
                <div class="flex items-start space-x-2">
                    <div class="w-7 h-7 bg-primary-green text-white rounded-full flex items-center justify-center flex-shrink-0 text-[10px] font-bold">CS</div>
                    <div class="bg-white p-3 rounded-xl rounded-tl-none border border-border-color text-text-main max-w-[85%]">
                        <p class="font-semibold text-primary-green mb-1">Asisten Poskestren</p>
                        Assalamu'alaikum Wr. Wb. Ada yang bisa dibantu terkait jadwal layanan, informasi antrean santri, alur triase, atau pertolongan pertama?
                    </div>
                </div>
            </div>

            <!-- Quick prompt pills -->
            <div class="px-3 py-2 bg-white border-t border-border-color flex gap-1.5 overflow-x-auto text-[11px] no-scrollbar">
                <button onclick="sendQuickMsg('Jam operasional poskestren?')" class="px-2.5 py-1 bg-app-bg border border-border-color hover:border-primary-green text-text-main rounded-lg whitespace-nowrap transition-colors">Jam Buka</button>
                <button onclick="sendQuickMsg('Berapa antrean pasien saat ini?')" class="px-2.5 py-1 bg-app-bg border border-border-color hover:border-primary-green text-text-main rounded-lg whitespace-nowrap transition-colors">Cek Antrean</button>
                <button onclick="sendQuickMsg('Bagaimana alur triase SAW santri?')" class="px-2.5 py-1 bg-app-bg border border-border-color hover:border-primary-green text-text-main rounded-lg whitespace-nowrap transition-colors">Triase SAW</button>
                <button onclick="sendQuickMsg('Pertolongan pertama santri demam')" class="px-2.5 py-1 bg-app-bg border border-border-color hover:border-primary-green text-text-main rounded-lg whitespace-nowrap transition-colors">Santri Demam</button>
                <button onclick="sendQuickMsg('Berapa nomor telepon darurat poskestren?')" class="px-2.5 py-1 bg-app-bg border border-border-color hover:border-primary-green text-text-main rounded-lg whitespace-nowrap transition-colors">Darurat</button>
            </div>

            <form id="chat-form" class="p-3 bg-white border-t border-border-color flex gap-2">
                <input type="text" id="chat-input" placeholder="Tulis pertanyaan Anda..." class="flex-1 text-xs border border-border-color rounded-lg px-3 py-2 focus:outline-none focus:border-primary-green bg-app-bg focus:bg-white" required autocomplete="off">
                <button type="submit" id="chat-send-btn" class="px-3 py-2 bg-primary-green text-white rounded-lg hover:bg-deep-green transition-colors flex items-center justify-center">
                    <i data-lucide="send" class="w-4 h-4"></i>
                </button>
            </form>
        </div>
    </div>

    <script>
        lucide.createIcons();

        document.getElementById('mobile-menu-btn').addEventListener('click', () => {
            document.getElementById('mobile-menu').classList.toggle('hidden');
        });

        // ── Session key unik per browser tab ─────────────────────────
        let SESSION_KEY = sessionStorage.getItem('cs_session_key');
        if (!SESSION_KEY) {
            SESSION_KEY = 'guest_' + Date.now() + '_' + Math.random().toString(36).substr(2,8);
            sessionStorage.setItem('cs_session_key', SESSION_KEY);
        }
        let lastMsgId = 0;
        let pollTimer = null;

        function toggleChat() {
            const box = document.getElementById('chat-box');
            box.classList.toggle('hidden');
            if (!box.classList.contains('hidden')) {
                startPolling();
                document.getElementById('chat-input').focus();
            }
        }

        // ── Kirim pesan cepat dari tombol rekomendasi ────────────────
        function sendQuickMsg(text) {
            document.getElementById('chat-input').value = text;
            document.getElementById('chat-form').dispatchEvent(new Event('submit', { cancelable: true }));
        }

        // ── Event submit obrolan AI ──────────────────────────────────
        document.getElementById('chat-form').addEventListener('submit', function(e) {
            e.preventDefault();
            const input     = document.getElementById('chat-input');
            const btn       = document.getElementById('chat-send-btn');
            const container = document.getElementById('chat-messages');
            const text      = input.value.trim();
            if (!text) return;

            // 1. Tampilkan pesan pengguna
            appendMsg(container, text);
            input.value = '';
            btn.disabled = true;

            // 2. Tampilkan indikator mengetik AI
            showAITypingIndicator(container);

            // 3. Kirim ke api_chat.php
            fetch('api_chat.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ action: 'send', pesan: text, session_key: SESSION_KEY, nama: 'Pengunjung' })
            })
            .then(r => r.json())
            .then(data => {
                removeAITypingIndicator();
                btn.disabled = false;
                if (data.ok) {
                    lastMsgId = Math.max(lastMsgId, data.id || 0);
                    const aiReply = data.reply || 'Pesan Anda telah kami terima.';
                    appendAIMsg(container, aiReply, data.time || '', data.sender || 'Asisten AI Poskestren');
                } else {
                    appendAIMsg(container, 'Mohon maaf, sistem sedang sibuk. Silakan coba kembali atau hubungi nomor darurat 082125359515.');
                }
            })
            .catch(err => {
                console.error('Chat AI error:', err);
                removeAITypingIndicator();
                btn.disabled = false;
                appendAIMsg(container, 'Gagal terhubung ke server. Pastikan koneksi internet Anda aktif atau hubungi hotline kami di 082125359515.');
            });
        });

        // ── Polling balasan realtime dari staf poskestren ─────────────
        function startPolling() {
            if (pollTimer) return;
            pollTimer = setInterval(pollReplies, 5000);
        }

        function pollReplies() {
            fetch(`api_chat.php?action=poll&session_key=${SESSION_KEY}&last_id=${lastMsgId}`)
            .then(r => r.json())
            .then(data => {
                if (data.ok && data.messages.length > 0) {
                    const container = document.getElementById('chat-messages');
                    data.messages.forEach(m => {
                        appendAIMsg(container, m.pesan, m.time, 'Petugas Poskestren');
                        lastMsgId = Math.max(lastMsgId, m.id);
                    });
                }
            })
            .catch(() => {});
        }

        // ── Indikator AI Sedang Mengetik ──────────────────────────────
        function showAITypingIndicator(container) {
            removeAITypingIndicator();
            const html = `
                <div id="ai-typing-indicator" class="flex items-start space-x-2">
                    <div class="w-7 h-7 bg-primary-green text-white rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold shadow-sm">
                        <i data-lucide="bot" class="w-4 h-4"></i>
                    </div>
                    <div class="bg-white px-3 py-2.5 rounded-2xl rounded-tl-none border border-border-color text-xs text-muted-text flex items-center gap-1.5 shadow-sm">
                        <span class="w-2 h-2 rounded-full bg-primary-green animate-bounce"></span>
                        <span class="w-2 h-2 rounded-full bg-primary-green animate-bounce [animation-delay:0.2s]"></span>
                        <span class="w-2 h-2 rounded-full bg-primary-green animate-bounce [animation-delay:0.4s]"></span>
                        <span class="text-[11px] text-muted-text ml-1.5 font-medium">Asisten AI sedang berpikir...</span>
                    </div>
                </div>`;
            container.insertAdjacentHTML('beforeend', html);
            lucide.createIcons();
            container.scrollTop = container.scrollHeight;
        }

        function removeAITypingIndicator() {
            const el = document.getElementById('ai-typing-indicator');
            if (el) el.remove();
        }

        // ── Render Pesan Pengguna ─────────────────────────────────────
        function appendMsg(container, text) {
            const t = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
            container.insertAdjacentHTML('beforeend', `
                <div class="flex items-start justify-end space-x-2">
                    <div class="bg-primary-green text-white p-3 rounded-xl rounded-tr-none text-xs max-w-[85%] leading-relaxed">
                        ${escapeHtml(text)}
                        <span class="block text-[10px] text-emerald-200 text-right mt-1">${t}</span>
                    </div>
                </div>`);
            container.scrollTop = container.scrollHeight;
        }

        // ── Render Pesan AI / CS ──────────────────────────────────────
        function appendAIMsg(container, text, time, sender) {
            const t = time || new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
            const senderName = sender || 'Asisten Poskestren';
            const formattedText = formatAIMessage(text);

            container.insertAdjacentHTML('beforeend', `
                <div class="flex items-start space-x-2">
                    <div class="w-7 h-7 bg-primary-green text-white rounded-full flex items-center justify-center flex-shrink-0 text-[10px] font-bold">
                        CS
                    </div>
                    <div class="bg-white p-3 rounded-xl rounded-tl-none border border-border-color text-xs text-text-main max-w-[85%]">
                        <p class="font-semibold text-primary-green mb-1">${escapeHtml(senderName)}</p>
                        <div class="leading-relaxed space-y-1">${formattedText}</div>
                        <span class="block text-[10px] text-gray-400 mt-1.5">${t}</span>
                    </div>
                </div>`);
            lucide.createIcons();
            container.scrollTop = container.scrollHeight;
        }

        function formatAIMessage(text) {
            if (!text) return '';
            // Escape HTML dulu untuk keamanan XSS
            let safe = escapeHtml(text);
            // Format bold **teks** -> <strong>teks</strong>
            safe = safe.replace(/\*\*(.*?)\*\*/g, '<strong class="font-semibold text-deep-green">$1</strong>');
            // Format baris baru
            safe = safe.replace(/\n/g, '<br>');
            return safe;
        }

        function escapeHtml(text) {
            const d = document.createElement('div');
            d.textContent = text;
            return d.innerHTML;
        }
    </script>
</body>
</html>
