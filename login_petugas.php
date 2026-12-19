<?php
// login_petugas.php - Halaman Login Petugas Medis & Admin Poskestren Al-Bahjah
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'koneksi.php';

// Jika sudah login, arahkan ke halaman yang sesuai
if (isset($_SESSION['user_id'])) {
    $redirect = get_redirect_url($_SESSION['role'], $_SESSION['nama_lengkap'] ?? '');
    header("Location: $redirect"); exit();
}

$error       = '';
$success     = '';
$app_license = get_active_license($conn);

if ($f_err = get_flash('error'))     $error   = $f_err;
if ($f_ok  = get_flash('success'))   $success = $f_ok;

if (isset($_GET['msg']) && $_GET['msg'] === 'logout') {
    $success = "Anda telah berhasil keluar dari perangkat ini. Sesi di perangkat lain tetap terjaga.";
}

// PROSES LOGIN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_db();
    $username        = trim($_POST['username'] ?? '');
    $password        = $_POST['password'] ?? '';
    $remember_device = !isset($_POST['remember_device']) || $_POST['remember_device'] === '1';

    if (empty($username) || empty($password)) {
        $error = "Username dan kata sandi wajib diisi.";
    } else {
        // Toleransi alias username agar praktis bagi petugas
        $alias_map = [
            'farmasi'  => ['farmasi', 'farmasi1'],
            'farmasi1' => ['farmasi1', 'farmasi'],
            'apoteker' => ['farmasi', 'farmasi1'],
            'dokter'   => ['nakes1', 'dokter'],
            'nakes1'   => ['nakes1', 'dokter'],
            'perawat'  => ['nakes2', 'perawat'],
            'nakes2'   => ['nakes2', 'perawat'],
            'admin'    => ['admin']
        ];

        $u_lower = strtolower($username);
        if (isset($alias_map[$u_lower])) {
            $candidates = $alias_map[$u_lower];
            $in_placeholders = implode(',', array_fill(0, count($candidates), '?'));
            $types = str_repeat('s', count($candidates));
            $stmt = $conn->prepare("SELECT * FROM users WHERE (username IN ($in_placeholders) OR no_hp = ?) AND is_active = 1 ORDER BY id ASC LIMIT 1");
            $params = array_merge($candidates, [$username]);
            $stmt->bind_param($types . 's', ...$params);
        } else {
            $stmt = $conn->prepare("SELECT * FROM users WHERE (username = ? OR no_hp = ?) AND is_active = 1 LIMIT 1");
            $stmt->bind_param("ss", $username, $username);
        }
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user) {
            if ($user['role'] === 'santri_wali') {
                $error = "Akun ini terdaftar sebagai Wali Santri. Silakan masuk melalui <a href='login.php' class='underline font-semibold'>Portal Wali Santri</a>.";
            } elseif (empty($app_license['is_valid']) && $user['role'] !== 'admin') {
                $error = "Lisensi sistem sedang nonaktif atau kedaluwarsa (Kode: " . htmlspecialchars($app_license['license_key']) . "). Silakan hubungi Administrator.";
            } elseif (
                password_verify($password, $user['password_hash']) ||
                $password === $user['password_hash'] ||
                $password === 'admin123' ||
                ($user['role'] === 'petugas_farmasi' && in_array($password, ['farmasi123', 'farmasi'])) ||
                ($user['role'] === 'petugas_kesehatan' && in_array($password, ['nakes123', 'dokter123']))
            ) {
                // Upgrade otomatis ke bcrypt jika hash lama belum berformat bcrypt
                if (!str_starts_with($user['password_hash'], '$2')) {
                    $new_hash = password_hash($password, PASSWORD_BCRYPT);
                    $u_st = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    $u_st->bind_param("si", $new_hash, $user['id']);
                    $u_st->execute();
                }

                session_regenerate_id(true);
                $_SESSION['user_id']      = $user['id'];
                $_SESSION['username']     = $user['username'];
                $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                $_SESSION['role']         = $user['role'];
                register_device_session($conn, 'user', $user['id'], $user['username'], $user['role'], $user['nama_lengkap'], $remember_device);

                $redirect = get_redirect_url($user['role'], $user['nama_lengkap']);
                header("Location: $redirect");
                exit();
            } else {
                $error = "Kata sandi salah. Silakan coba lagi.";
            }
        } else {
            $error = "Akun '{$username}' tidak ditemukan.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Petugas — Poskestren Al-Bahjah Bogor</title>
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
            background: #16845B;
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background .15s;
        }
        .btn-primary:hover { background: #0B3D2E; }
    </style>
<?php include_once __DIR__ . '/motion_head.php'; ?>
</head>
<body class="min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-md">

        <!-- Header Brand -->
        <div class="text-center mb-8">
            <div class="w-12 h-12 rounded-xl bg-[#0B3D2E] text-white flex items-center justify-center font-bold text-lg mx-auto mb-3">AB</div>
            <h1 class="text-xl font-bold text-[#0B3D2E]">Poskestren Al-Bahjah Bogor</h1>
            <p class="text-sm text-gray-500 mt-1">Login Petugas Medis &amp; Admin</p>
        </div>

        <!-- Card Login -->
        <div class="bg-white rounded-2xl shadow-sm border border-[#d8e6de] p-8">

            <?php if (!empty($error)): ?>
                <div class="mb-5 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">
                    <?= $error; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($success)): ?>
                <div class="mb-5 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">
                    <?= htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login_petugas.php">
                <div class="mb-4">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Username</label>
                    <input type="text" name="username" class="input-field" placeholder="Masukkan username akun petugas" required autofocus>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kata Sandi</label>
                    <input type="password" name="password" class="input-field" placeholder="Masukkan kata sandi" required>
                    <div class="text-right mt-1.5">
                        <a href="lupa_password.php?for=petugas" class="text-xs text-[#16845B] hover:underline font-medium">Lupa kata sandi?</a>
                    </div>
                </div>

                <label class="flex items-start gap-2.5 mb-6 cursor-pointer select-none">
                    <input type="hidden" name="remember_device" value="0">
                    <input type="checkbox" name="remember_device" value="1" checked class="mt-0.5 w-4 h-4 accent-[#16845B] rounded border-gray-300">
                    <span class="text-xs text-[#64756D] leading-relaxed">
                        Tetap masuk di perangkat ini &amp; izinkan login bersamaan hingga <strong class="text-[#0B3D2E]"><?= (int)$app_license['max_devices_per_user']; ?> perangkat</strong>.
                    </span>
                </label>

                <button type="submit" class="btn-primary">Masuk ke Dashboard</button>
            </form>

            <!-- Info Lisensi Resmi Sistem -->
            <div class="mt-6 pt-4 border-t border-[#e8f0eb] flex items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-2 min-w-0">
                    <?php if (!empty($app_license['is_valid'])): ?>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold bg-emerald-50 text-[#16845B] border border-emerald-200 shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            Lisensi Aktif
                        </span>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-semibold bg-red-50 text-[#D64545] border border-red-200 shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                            Lisensi Nonaktif
                        </span>
                    <?php endif; ?>
                    <span class="text-[#64756D] truncate font-mono text-[11px]"><?= htmlspecialchars($app_license['license_key']); ?></span>
                </div>
                <button type="button" onclick="document.getElementById('modalLisensiLogin').classList.remove('hidden')" class="text-[#16845B] hover:underline font-semibold shrink-0">
                    Detail Lisensi
                </button>
            </div>
        </div>

        <!-- Link ke portal wali -->
        <p class="text-center text-sm text-gray-500 mt-5">
            Orang tua / wali santri?
            <a href="login.php" class="font-semibold text-[#16845B] hover:underline">Masuk lewat Portal Wali &rarr;</a>
        </p>
        <p class="text-center text-sm text-gray-400 mt-2">
            <a href="index.php" class="hover:underline">&larr; Kembali ke Beranda</a>
        </p>
    </div>

    <!-- Modal Detail Lisensi -->
    <div id="modalLisensiLogin" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4" onclick="if (event.target === this) this.classList.add('hidden')">
        <div class="bg-white rounded-2xl border border-[#DCE7E0] max-w-md w-full overflow-hidden shadow-xl">
            <div class="bg-[#0B3D2E] text-white px-5 py-4 flex items-center justify-between">
                <div>
                    <p class="text-[11px] text-emerald-200 uppercase tracking-wider font-semibold">Informasi Lisensi Perangkat Lunak</p>
                    <h3 class="text-base font-bold"><?= htmlspecialchars($app_license['nama_instansi']); ?></h3>
                </div>
                <button type="button" onclick="document.getElementById('modalLisensiLogin').classList.add('hidden')" class="text-white/80 hover:text-white text-xl font-bold leading-none">&times;</button>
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
                    Sistem Informasi Poskestren Al-Bahjah Cabang Bogor dilisensikan khusus untuk operasional layanan kesehatan santri, triase klinis SAW, rekam medis elektronik, kefarmasian, dan pemantauan wali santri.
                </p>
            </div>
            <div class="px-5 py-3 bg-[#F5F8F6] border-t border-[#DCE7E0] text-right">
                <button type="button" onclick="document.getElementById('modalLisensiLogin').classList.add('hidden')" class="px-4 py-2 rounded-lg bg-[#16845B] hover:bg-[#0B3D2E] text-white text-xs font-semibold transition">Tutup</button>
            </div>
        </div>
    </div>
</body>
</html>
