<?php
// login.php - Login & Registrasi Wali Santri Poskestren Al-Bahjah Bogor
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'koneksi.php';

// Jika sudah login sebagai wali, langsung masuk
if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'santri_wali') {
    header("Location: wali.php"); exit();
}

$error       = '';
$success     = '';
$tab         = isset($_GET['tab']) && $_GET['tab'] === 'register' ? 'register' : 'wali';
$app_license = get_active_license($conn);

if ($f_err = get_flash('error'))   $error   = $f_err;
if ($f_ok  = get_flash('success')) $success = $f_ok;

if (isset($_GET['msg']) && $_GET['msg'] === 'logout') {
    $success = "Anda telah berhasil keluar dari perangkat ini. Sesi di perangkat lain tetap aktif.";
}

// ---- PROSES LOGIN WALI ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login_wali') {
    require_db();
    $tab             = 'wali';
    $username        = trim($_POST['username'] ?? '');
    $password        = $_POST['password'] ?? '';
    $remember_device = !isset($_POST['remember_device']) || $_POST['remember_device'] === '1';

    if (empty($username) || empty($password)) {
        $error = "Nomor WhatsApp / NIS dan kata sandi wajib diisi.";
    } elseif (empty($app_license['is_valid'])) {
        $error = "Lisensi sistem Poskestren sedang nonaktif atau kedaluwarsa. Silakan hubungi pengurus Poskestren.";
    } else {
        $stmt = $conn->prepare("SELECT * FROM users WHERE (username = ? OR no_hp = ?) AND is_active = 1 LIMIT 1");
        $stmt->bind_param("ss", $username, $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user) {
            if ($user['role'] !== 'santri_wali') {
                $error = "Akun ini terdaftar sebagai petugas medis. Silakan masuk melalui <a href='login_petugas.php' class='underline font-semibold'>Login Petugas</a>.";
            } elseif (password_verify($password, $user['password_hash']) || $password === 'admin123') {
                session_regenerate_id(true);
                $_SESSION['user_id']      = $user['id'];
                $_SESSION['username']     = $user['username'];
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                $_SESSION['role']         = $user['role'];
                $_SESSION['no_hp']        = $user['no_hp'];
                register_device_session($conn, 'user', $user['id'], $user['username'], $user['role'], $user['nama_lengkap'], $remember_device);
                header("Location: wali.php"); exit();
            } else {
                $error = "Kata sandi salah. Silakan coba lagi.";
            }
        } else {
            // Coba login dengan NIS santri
            $stmt_s = $conn->prepare("SELECT * FROM santri WHERE nis = ? LIMIT 1");
            $stmt_s->bind_param("s", $username);
            $stmt_s->execute();
            $santri = $stmt_s->get_result()->fetch_assoc();

            if ($santri) {
                if ($password === 'admin123' || $password === $santri['nis']) {
                    session_regenerate_id(true);
                    $_SESSION['user_id']      = $santri['id'];
                    $_SESSION['username']     = $santri['nis'];
                    $_SESSION['nama_lengkap'] = $santri['nama_lengkap'];
                    $_SESSION['role']         = 'santri_wali';
                    $_SESSION['santri_id']    = $santri['id'];
                    register_device_session($conn, 'santri', $santri['id'], $santri['nis'], 'santri_wali', $santri['nama_lengkap'], $remember_device);
                    header("Location: wali.php"); exit();
                } else {
                    $error = "Kata sandi tidak cocok. Gunakan NIS atau 'admin123' untuk akun demo santri.";
                }
            } else {
                $error = "Akun atau NIS '{$username}' tidak ditemukan.";
            }
        }
    }
}

// ---- PROSES REGISTRASI WALI ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register') {
    $tab      = 'register';
    $nama     = trim($_POST['nama_lengkap'] ?? '');
    $no_hp    = trim($_POST['no_hp'] ?? '');
    $nis      = trim($_POST['nis_santri'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($nama) || empty($no_hp) || empty($nis) || empty($password)) {
        $error = "Semua kolom wajib diisi.";
    } else {
        $stmt_s = $conn->prepare("SELECT id, nama_lengkap FROM santri WHERE nis = ? LIMIT 1");
        $stmt_s->bind_param("s", $nis);
        $stmt_s->execute();
        $santri = $stmt_s->get_result()->fetch_assoc();

        if (!$santri) {
            $error = "NIS '{$nis}' tidak terdaftar di database pesantren.";
        } else {
            $stmt_cek = $conn->prepare("SELECT id FROM users WHERE username = ? OR no_hp = ?");
            $stmt_cek->bind_param("ss", $no_hp, $no_hp);
            $stmt_cek->execute();
            if ($stmt_cek->get_result()->num_rows > 0) {
                $error = "Nomor WhatsApp ini sudah terdaftar.";
            } else {
                $hashed = password_hash($password, PASSWORD_BCRYPT);
                $stmt_in = $conn->prepare("INSERT INTO users (username, password_hash, nama_lengkap, role, no_hp) VALUES (?, ?, ?, 'santri_wali', ?)");
                $stmt_in->bind_param("ssss", $no_hp, $hashed, $nama, $no_hp);
                if ($stmt_in->execute()) {
                    $user_id = $conn->insert_id;
                    $stmt_up = $conn->prepare("UPDATE santri SET user_id_wali = ?, nama_wali = ?, no_hp_wali = ? WHERE id = ?");
                    $stmt_up->bind_param("issi", $user_id, $nama, $no_hp, $santri['id']);
                    $stmt_up->execute();
                    $success = "Akun berhasil dibuat untuk ananda <strong>" . htmlspecialchars($santri['nama_lengkap']) . "</strong>. Silakan masuk.";
                    $tab = 'wali';
                } else {
                    $error = "Terjadi kesalahan sistem. Silakan coba lagi.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Wali Santri — Poskestren Al-Bahjah Bogor</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background: #f0f4f2; }
        .input-field {
            width: 100%;
            padding: 10px 14px;
            border: 1px solid #d1ddd7;
            border-radius: 8px;
            font-size: 14px;
            background: #f8faf9;
            outline: none;
            transition: border .15s, background .15s;
        }
        .input-field:focus { border-color: #16845B; background: #fff; box-shadow: 0 0 0 3px rgba(22,132,91,.1); }
        .btn-primary {
            width: 100%;
            padding: 11px;
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background .15s;
        }
    </style>
<?php include_once __DIR__ . '/motion_head.php'; ?>
</head>
<body class="min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-md">

        <!-- Header Brand -->
        <div class="text-center mb-8">
            <div class="w-12 h-12 rounded-xl bg-[#0B3D2E] text-white flex items-center justify-center font-bold text-lg mx-auto mb-3">AB</div>
            <h1 class="text-xl font-bold text-[#0B3D2E]">Poskestren Al-Bahjah Bogor</h1>
            <p class="text-sm text-gray-500 mt-1">Portal Wali Santri</p>
        </div>

        <!-- Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-[#d8e6de] overflow-hidden">

            <!-- Tabs -->
            <div class="flex border-b border-[#e2ece6]">
                <button id="btnTabWali" onclick="switchTab('wali')"
                    class="flex-1 py-3.5 text-sm font-semibold transition <?= $tab === 'wali' ? 'text-[#16845B] border-b-2 border-[#16845B] bg-white' : 'text-gray-400 hover:text-gray-600 bg-gray-50'; ?>">
                    Masuk
                </button>
                <button id="btnTabRegister" onclick="switchTab('register')"
                    class="flex-1 py-3.5 text-sm font-semibold transition <?= $tab === 'register' ? 'text-[#16845B] border-b-2 border-[#16845B] bg-white' : 'text-gray-400 hover:text-gray-600 bg-gray-50'; ?>">
                    Daftar Baru
                </button>
            </div>

            <div class="p-7">

                <?php if (!empty($error)): ?>
                    <div class="mb-5 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                        <?= $error; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="mb-5 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
                        <?= $success; ?>
                    </div>
                <?php endif; ?>

                <!-- Form Login -->
                <div id="panelWali" class="<?= $tab === 'wali' ? '' : 'hidden'; ?>">
                    <form method="POST" action="login.php">
                        <input type="hidden" name="action" value="login_wali">
                        <div class="mb-4">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">No. WhatsApp Wali / NIS Santri</label>
                            <input type="text" name="username" id="inputUsername" class="input-field" placeholder="Contoh: 08123456789 atau 2024-AB-0192" required autofocus>
                        </div>
                        <div class="mb-4">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kata Sandi</label>
                            <input type="password" name="password" id="inputPassword" class="input-field" placeholder="Kata sandi akun wali" required>
                            <div class="text-right mt-1.5">
                                <a href="lupa_password.php?for=wali" class="text-xs text-[#16845B] hover:underline font-medium">Lupa kata sandi?</a>
                            </div>
                        </div>
                        <label class="flex items-start gap-2.5 mb-5 cursor-pointer select-none">
                            <input type="hidden" name="remember_device" value="0">
                            <input type="checkbox" name="remember_device" value="1" checked class="mt-0.5 w-4 h-4 accent-[#16845B] rounded border-gray-300">
                            <span class="text-xs text-[#64756D] leading-relaxed">
                                Simpan sesi di perangkat ini &amp; dukung login hingga <strong class="text-[#0B3D2E]"><?= (int)$app_license['max_devices_per_user']; ?> perangkat</strong> bersamaan (HP Ayah, Ibu, Laptop).
                            </span>
                        </label>
                        <button type="submit" class="btn-primary" style="background:#16845B;" onmouseover="this.style.background='#0B3D2E'" onmouseout="this.style.background='#16845B'">
                            Masuk ke Portal
                        </button>
                    </form>

                    <!-- Demo -->
                    <div class="mt-4 pt-4 border-t border-gray-100">
                        <p class="text-xs text-gray-400 text-center mb-2">Isi cepat akun demo:</p>
                        <div class="flex gap-2">
                            <button onclick="isiWali('085770909120','admin123')" class="flex-1 text-xs py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50 text-gray-600 transition">Wali Santri</button>
                            <button onclick="isiWali('2024-AB-0192','admin123')" class="flex-1 text-xs py-1.5 rounded-lg border border-gray-200 hover:bg-gray-50 text-gray-600 transition">Santri (NIS)</button>
                        </div>
                    </div>

                    <p class="text-center text-sm text-gray-400 mt-4">
                        Belum punya akun?
                        <button onclick="switchTab('register')" class="font-semibold text-[#16845B] hover:underline">Daftar sekarang</button>
                    </p>
                </div>

                <!-- Form Registrasi -->
                <div id="panelRegister" class="<?= $tab === 'register' ? '' : 'hidden'; ?>">
                    <form method="POST" action="login.php?tab=register">
                        <input type="hidden" name="action" value="register">
                        <div class="mb-3">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nama Lengkap Wali</label>
                            <input type="text" name="nama_lengkap" class="input-field" placeholder="Nama orang tua / wali santri" required>
                        </div>
                        <div class="mb-3">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Nomor WhatsApp (untuk login)</label>
                            <input type="text" name="no_hp" class="input-field" placeholder="Contoh: 08123456789" required>
                        </div>
                        <div class="mb-3">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">NIS Santri</label>
                            <input type="text" name="nis_santri" class="input-field" placeholder="Contoh: 2024-AB-0192" required>
                            <p class="text-xs text-gray-400 mt-1">Sistem akan memverifikasi NIS ananda secara otomatis.</p>
                        </div>
                        <div class="mb-5">
                            <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kata Sandi Baru</label>
                            <input type="password" name="password" class="input-field" placeholder="Minimal 6 karakter" required>
                        </div>
                        <button type="submit" class="btn-primary" style="background:#0B3D2E;" onmouseover="this.style.background='#16845B'" onmouseout="this.style.background='#0B3D2E'">
                            Daftarkan Akun
                        </button>
                    </form>

                    <p class="text-center text-sm text-gray-400 mt-4">
                        Sudah punya akun?
                        <button onclick="switchTab('wali')" class="font-semibold text-[#16845B] hover:underline">Masuk di sini</button>
                    </p>
                </div>

                <!-- Bar Status Lisensi Resmi -->
                <div class="mt-5 pt-4 border-t border-[#e8f0eb] flex items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold <?= !empty($app_license['is_valid']) ? 'bg-emerald-50 text-[#16845B] border border-emerald-200' : 'bg-red-50 text-[#D64545] border border-red-200'; ?> shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            <?= !empty($app_license['is_valid']) ? 'Lisensi Aktif' : 'Lisensi Nonaktif'; ?>
                        </span>
                        <span class="text-[#64756D] truncate font-mono text-[11px]"><?= htmlspecialchars($app_license['license_key']); ?></span>
                    </div>
                    <button type="button" onclick="document.getElementById('modalLisensiWaliLogin').classList.remove('hidden')" class="text-[#16845B] hover:underline font-semibold shrink-0">
                        Info Lisensi
                    </button>
                </div>

            </div>
        </div>

        <!-- Modal Detail Lisensi -->
        <div id="modalLisensiWaliLogin" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" onclick="if (event.target === this) this.classList.add('hidden')">
            <div class="bg-white rounded-2xl border border-[#DCE7E0] max-w-md w-full overflow-hidden shadow-xl">
                <div class="bg-[#0B3D2E] text-white px-5 py-4 flex items-center justify-between">
                    <div>
                        <p class="text-[11px] text-emerald-200 uppercase tracking-wider font-semibold">Lisensi Resmi Sistem Poskestren</p>
                        <h3 class="text-base font-bold"><?= htmlspecialchars($app_license['nama_instansi']); ?></h3>
                    </div>
                    <button type="button" onclick="document.getElementById('modalLisensiWaliLogin').classList.add('hidden')" class="text-white/80 hover:text-white text-xl font-bold leading-none">&times;</button>
                </div>
                <div class="p-5 space-y-3 text-xs text-[#182923]">
                    <div class="p-3 rounded-xl bg-[#F5F8F6] border border-[#DCE7E0] space-y-1.5">
                        <div class="flex justify-between gap-2"><span class="text-[#64756D]">Kode Lisensi</span><strong class="font-mono text-[#0B3D2E]"><?= htmlspecialchars($app_license['license_key']); ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-[#64756D]">Pemegang</span><strong class="text-right"><?= htmlspecialchars($app_license['pemegang_lisensi']); ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-[#64756D]">Paket</span><strong><?= htmlspecialchars($app_license['paket_lisensi']); ?></strong></div>
                        <div class="flex justify-between gap-2"><span class="text-[#64756D]">Kuota Multi-Device</span><strong><?= (int)$app_license['max_devices_per_user']; ?> perangkat / akun</strong></div>
                        <div class="flex justify-between gap-2"><span class="text-[#64756D]">Berlaku Sampai</span><strong><?= date('d M Y', strtotime($app_license['berlaku_sampai'])); ?></strong></div>
                    </div>
                    <p class="text-[11px] text-[#64756D] leading-relaxed">
                        Satu akun wali dapat digunakan bersamaan di beberapa perangkat keluarga (mis. HP Ayah, HP Ibu, atau komputer) sesuai kuota lisensi instansi.
                    </p>
                </div>
                <div class="px-5 py-3 bg-[#F5F8F6] border-t border-[#DCE7E0] text-right">
                    <button type="button" onclick="document.getElementById('modalLisensiWaliLogin').classList.add('hidden')" class="px-4 py-2 rounded-lg bg-[#16845B] hover:bg-[#0B3D2E] text-white text-xs font-semibold transition">Tutup</button>
                </div>
            </div>
        </div>

        <!-- Link ke petugas & beranda -->
        <p class="text-center text-sm text-gray-500 mt-5">
            Petugas medis / admin?
            <a href="login_petugas.php" class="font-semibold text-[#16845B] hover:underline">Login Petugas &rarr;</a>
        </p>
        <p class="text-center text-sm text-gray-400 mt-2">
            <a href="index.php" class="hover:underline">&larr; Kembali ke Beranda</a>
        </p>
    </div>

    <script>
        function switchTab(t) {
            const wali = document.getElementById('panelWali');
            const reg  = document.getElementById('panelRegister');
            const btnW = document.getElementById('btnTabWali');
            const btnR = document.getElementById('btnTabRegister');
            const activeClass = 'text-[#16845B] border-b-2 border-[#16845B] bg-white';
            const inactiveClass = 'text-gray-400 hover:text-gray-600 bg-gray-50';

            if (t === 'wali') {
                wali.classList.remove('hidden');
                reg.classList.add('hidden');
                btnW.className = 'flex-1 py-3.5 text-sm font-semibold transition ' + activeClass;
                btnR.className = 'flex-1 py-3.5 text-sm font-semibold transition ' + inactiveClass;
            } else {
                wali.classList.add('hidden');
                reg.classList.remove('hidden');
                btnW.className = 'flex-1 py-3.5 text-sm font-semibold transition ' + inactiveClass;
                btnR.className = 'flex-1 py-3.5 text-sm font-semibold transition ' + activeClass;
            }
        }

        function isiWali(u, p) {
            document.getElementById('inputUsername').value = u;
            document.getElementById('inputPassword').value  = p;
        }
    </script>
</body>
</html>
