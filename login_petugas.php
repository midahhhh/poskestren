<?php
// login_petugas.php - Halaman Login Petugas Medis & Admin Poskestren Al-Bahjah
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

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = "Sesi formulir tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman dan coba lagi.";
    } elseif (login_is_blocked('petugas', 5, 300)) {
        $error = "Terlalu banyak percobaan login gagal. Silakan tunggu 5 menit sebelum mencoba lagi.";
    } elseif (empty($username) || empty($password)) {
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
            } elseif (password_verify($password, $user['password_hash'])) {
                login_clear_failures('petugas');
                if (password_needs_rehash($user['password_hash'], PASSWORD_BCRYPT)) {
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
                login_record_failure('petugas', 300);
                $error = "Kata sandi salah. Silakan coba lagi.";
            }
        } else {
            login_record_failure('petugas', 300);
            $error = "Akun '" . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . "' tidak ditemukan.";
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
            <div class="w-14 h-14 rounded-xl pk-logo-badge p-1 flex items-center justify-center mx-auto mb-3"><img src="assets/img/logo-albahjah-bogor.png" alt="Logo Al-Bahjah Bogor"></div>
            <h1 class="text-xl font-bold text-[#0B3D2E]">Poskestren Al-Bahjah Bogor</h1>
            <p class="text-sm text-gray-500 mt-1">Login Petugas Medis &amp; Admin</p>
        </div>

        <!-- Card Login -->
        <div class="bg-white rounded-xl border border-[#d8e6de] p-8">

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
                <?= csrf_field(); ?>
                <div class="mb-4">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Username</label>
                    <input type="text" name="username" class="input-field" placeholder="Masukkan username akun petugas" required autofocus>
                </div>

                <div class="mb-6">
                    <label class="block text-sm font-semibold text-gray-700 mb-1.5">Kata Sandi</label>
                    <input type="password" name="password" class="input-field" placeholder="Masukkan kata sandi" required>
                    <div class="text-right mt-1.5">
                        <a href="lupa_password.php?for=petugas" class="text-xs text-[#16845B] hover:underline font-medium">Lupa kata sandi?</a>
                    </div>
                </div>

                <button type="submit" class="btn-primary">Masuk ke Dashboard</button>
            </form>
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
</body>
</html>
