<?php
// login.php - Portal Autentikasi Google & Pendaftaran Santri untuk Wali Santri
session_start();
require_once 'koneksi.php';

// Jika sudah login sebagai wali, langsung masuk ke portal
if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'santri_wali') {
    header("Location: wali.php");
    exit();
}

$error   = '';
$success = '';
$tab     = (isset($_GET['tab']) && $_GET['tab'] === 'register') ? 'register' : 'wali';

if ($f_err = get_flash('error')) {
    $error = $f_err;
}
if ($f_ok = get_flash('success')) {
    $success = $f_ok;
}

if (isset($_GET['msg']) && $_GET['msg'] === 'logout') {
    $success = "Anda telah berhasil keluar dari portal wali santri.";
}

if (isset($_GET['clear_google']) && $_GET['clear_google'] === '1') {
    unset($_SESSION['google_pending']);
    header("Location: login.php?tab=register");
    exit();
}

$google_client_id     = load_env_var('GOOGLE_CLIENT_ID');
$google_client_secret = load_env_var('GOOGLE_CLIENT_SECRET');
$google_configured    = (!empty($google_client_id) && !empty($google_client_secret));
$show_google_setup    = isset($_GET['google_setup']) && $_GET['google_setup'] === '1';
$google_pending       = $_SESSION['google_pending'] ?? null;

$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
$scheme   = $is_https ? 'https' : 'http';
$host_hdr = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dir_path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/login.php')), '/');
$redirect_uri_hint = load_env_var('GOOGLE_REDIRECT_URI', $scheme . '://' . $host_hdr . $dir_path . '/google_auth.php');

// ---- PROSES PENDAFTARAN WALI & DATA SANTRI ----
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'register') {
    require_db();
    ensure_google_auth_schema($conn);
    $tab = 'register';

    $email_google    = strtolower(trim((string)($_POST['email_google'] ?? '')));
    if (!empty($google_pending['email'])) {
        $email_google = strtolower(trim((string)$google_pending['email']));
    }
    $google_sub      = trim((string)($google_pending['sub'] ?? ''));

    $nama_santri     = trim((string)($_POST['nama_santri'] ?? ''));
    $nis_santri      = trim((string)($_POST['nis_santri'] ?? ''));
    $kompleks_asrama = (($_POST['kompleks_asrama'] ?? '') === 'Putri') ? 'Putri' : 'Putra';
    $jenis_kelamin   = ($kompleks_asrama === 'Putri') ? 'P' : 'L';
    $kamar_asrama    = trim((string)($_POST['kamar_asrama'] ?? ''));
    $nama_wali       = trim((string)($_POST['nama_wali'] ?? ''));
    $no_hp           = trim((string)($_POST['no_hp'] ?? ''));
    $tanggal_lahir   = trim((string)($_POST['tanggal_lahir'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_lahir)) {
        $tanggal_lahir = '2010-01-01';
    }

    if (empty($email_google) || !filter_var($email_google, FILTER_VALIDATE_EMAIL)) {
        $error = "Alamat Email Google yang valid wajib diisi atau ditautkan.";
    } elseif (empty($nama_santri) || empty($nama_wali) || empty($kamar_asrama) || empty($no_hp)) {
        $error = "Nama Santri, Nama Wali, Nomor WhatsApp, dan Kamar Asrama wajib diisi.";
    } else {
        $conn->begin_transaction();
        try {
            // 1. Cek apakah email Google sudah punya akun di users
            $stmt_u = $conn->prepare("SELECT * FROM users WHERE email = ? OR username = ? LIMIT 1");
            $stmt_u->bind_param("ss", $email_google, $email_google);
            $stmt_u->execute();
            $existing_user = $stmt_u->get_result()->fetch_assoc();

            if ($existing_user) {
                if ($existing_user['role'] !== 'santri_wali') {
                    throw new Exception("Email ini sudah terdaftar sebagai akun petugas medis/admin. Gunakan email lain atau masuk lewat Login Petugas.");
                }
                // Jika user sudah ada namun belum melewati verifikasi Google pada sesi ini, minta masuk lewat Google
                if (empty($google_pending['email']) || strtolower($google_pending['email']) !== $email_google) {
                    throw new Exception("Email Google <strong>" . htmlspecialchars($email_google) . "</strong> sudah terdaftar. Silakan klik tab <strong>Masuk</strong> lalu pilih <strong>Masuk dengan Google</strong>.");
                }
                $user_id = (int)$existing_user['id'];
                $stmt_up_u = $conn->prepare("UPDATE users SET nama_lengkap = ?, no_hp = ?, email = ?, google_sub = COALESCE(NULLIF(?, ''), google_sub) WHERE id = ?");
                $stmt_up_u->bind_param("ssssi", $nama_wali, $no_hp, $email_google, $google_sub, $user_id);
                $stmt_up_u->execute();
            } else {
                // Buat username <= 50 karakter yang unik
                $base_un = substr(preg_replace('/[^a-zA-Z0-9._-]/', '', $email_google), 0, 50);
                if (strlen($email_google) <= 50) {
                    $base_un = $email_google;
                }
                $username_new = $base_un;
                $cek_un = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
                $cek_un->bind_param("s", $username_new);
                $cek_un->execute();
                if ($cek_un->get_result()->num_rows > 0) {
                    $username_new = 'wali_' . substr(md5($email_google . microtime(true)), 0, 14);
                }

                // Akun wali khusus login Google; isi password_hash acak aman agar kolom NOT NULL terpenuhi
                $random_hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
                $empty_pw    = '';
                $stmt_in = $conn->prepare("INSERT INTO users (username, password_hash, nama_lengkap, role, no_hp, email, google_sub, password) VALUES (?, ?, ?, 'santri_wali', ?, ?, ?, ?)");
                $g_sub_val = !empty($google_sub) ? $google_sub : null;
                $stmt_in->bind_param("sssssss", $username_new, $random_hash, $nama_wali, $no_hp, $email_google, $g_sub_val, $empty_pw);
                if (!$stmt_in->execute()) {
                    throw new Exception("Gagal membuat akun wali: " . $stmt_in->error);
                }
                $user_id = (int)$conn->insert_id;
            }

            // 2. Cek / buat / tautkan data Santri (nama santri, wali, kamar asrama)
            $santri_existing = null;
            if (!empty($nis_santri)) {
                $stmt_s = $conn->prepare("SELECT * FROM santri WHERE nis = ? LIMIT 1");
                $stmt_s->bind_param("s", $nis_santri);
                $stmt_s->execute();
                $santri_existing = $stmt_s->get_result()->fetch_assoc();
            }

            if ($santri_existing) {
                $sid = (int)$santri_existing['id'];
                $stmt_up_s = $conn->prepare("UPDATE santri SET nama_lengkap = ?, jenis_kelamin = ?, kamar_asrama = ?, kompleks_asrama = ?, nama_wali = ?, no_hp_wali = ?, user_id_wali = ? WHERE id = ?");
                $stmt_up_s->bind_param("ssssssii", $nama_santri, $jenis_kelamin, $kamar_asrama, $kompleks_asrama, $nama_wali, $no_hp, $user_id, $sid);
                if (!$stmt_up_s->execute()) {
                    throw new Exception("Gagal memperbarui data santri: " . $stmt_up_s->error);
                }
                $nis_final = $santri_existing['nis'];
            } else {
                // Generate NIS otomatis jika dikosongkan
                if (empty($nis_santri)) {
                    $stmt_cek_nis = $conn->prepare("SELECT id FROM santri WHERE nis = ? LIMIT 1");
                    do {
                        $nis_santri = date('Y') . '-AB-' . str_pad((string)random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
                        $stmt_cek_nis->bind_param("s", $nis_santri);
                        $stmt_cek_nis->execute();
                        $nis_ada = $stmt_cek_nis->get_result()->num_rows > 0;
                    } while ($nis_ada);
                }
                $nis_final = $nis_santri;

                $stmt_ins_s = $conn->prepare("INSERT INTO santri (nis, nama_lengkap, jenis_kelamin, kamar_asrama, kompleks_asrama, tanggal_lahir, nama_wali, no_hp_wali, user_id_wali) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt_ins_s->bind_param("ssssssssi", $nis_final, $nama_santri, $jenis_kelamin, $kamar_asrama, $kompleks_asrama, $tanggal_lahir, $nama_wali, $no_hp, $user_id);
                if (!$stmt_ins_s->execute()) {
                    throw new Exception("Gagal menyimpan data santri: " . $stmt_ins_s->error);
                }
            }

            $conn->commit();

            // Jika email Google sudah terverifikasi lewat OAuth di sesi ini, langsung masuk ke portal wali
            if (!empty($google_pending['email']) && strtolower($google_pending['email']) === $email_google) {
                unset($_SESSION['google_pending']);
                session_regenerate_id(true);
                $_SESSION['user_id']      = $user_id;
                $_SESSION['username']     = $email_google;
                $_SESSION['nama_lengkap'] = $nama_wali;
                $_SESSION['role']         = 'santri_wali';
                $_SESSION['no_hp']        = $no_hp;
                $_SESSION['email']        = $email_google;
                set_flash('success', "Selamat datang! Pendaftaran ananda {$nama_santri} (NIS: {$nis_final}, {$kamar_asrama}) berhasil disimpan.");
                header("Location: wali.php");
                exit();
            }

            $success = "Pendaftaran berhasil untuk santri <strong>" . htmlspecialchars($nama_santri) . "</strong> (NIS: <span class='font-mono'>" . htmlspecialchars($nis_final) . "</span>, " . htmlspecialchars($kamar_asrama) . " — " . htmlspecialchars($kompleks_asrama) . ") dengan Wali <strong>" . htmlspecialchars($nama_wali) . "</strong> dan Google Email <strong>" . htmlspecialchars($email_google) . "</strong>. Silakan masuk menggunakan tombol <strong>Masuk dengan Google</strong>.";
            $tab = 'wali';
        } catch (Throwable $e) {
            $conn->rollback();
            $error = $e->getMessage();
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
            padding: 10px 13px;
            border: 1px solid #d1ddd7;
            border-radius: 8px;
            font-size: 13.5px;
            background: #f8faf9;
            outline: none;
            transition: border .15s, background .15s;
        }
        .input-field:focus { border-color: #16845B; background: #fff; box-shadow: 0 0 0 3px rgba(22,132,91,.1); }
        .input-field[readonly] { background: #eef4f0; color: #0B3D2E; font-weight: 600; cursor: default; }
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
        .btn-google {
            width: 100%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 11px 16px;
            background: #ffffff;
            color: #1f2937;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            transition: background .15s, border-color .15s, box-shadow .15s;
        }
        .btn-google:hover {
            background: #f8fafc;
            border-color: #94a3b8;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
        }
    </style>
<?php include_once __DIR__ . '/motion_head.php'; ?>
</head>
<body class="min-h-screen flex items-center justify-center p-4">

    <div class="w-full max-w-lg">

        <!-- Header Brand -->
        <div class="text-center mb-6">
            <div class="w-12 h-12 rounded-xl bg-[#0B3D2E] text-white flex items-center justify-center font-bold text-lg mx-auto mb-3">AB</div>
            <h1 class="text-xl font-bold text-[#0B3D2E]">Poskestren Al-Bahjah Bogor</h1>
            <p class="text-sm text-gray-500 mt-1">Portal Wali Santri</p>
        </div>

        <!-- Card -->
        <div class="bg-white rounded-2xl shadow-sm border border-[#d8e6de] overflow-hidden">

            <!-- Tabs -->
            <div class="flex border-b border-[#e2ece6]">
                <button type="button" id="btnTabWali" onclick="switchTab('wali')"
                    class="flex-1 py-3.5 text-sm font-semibold transition <?= $tab === 'wali' ? 'text-[#16845B] border-b-2 border-[#16845B] bg-white' : 'text-gray-400 hover:text-gray-600 bg-gray-50'; ?>">
                    Masuk (Google)
                </button>
                <button type="button" id="btnTabRegister" onclick="switchTab('register')"
                    class="flex-1 py-3.5 text-sm font-semibold transition <?= $tab === 'register' ? 'text-[#16845B] border-b-2 border-[#16845B] bg-white' : 'text-gray-400 hover:text-gray-600 bg-gray-50'; ?>">
                    Daftar Santri &amp; Wali
                </button>
            </div>

            <div class="p-6 sm:p-7">

                <?php if (!empty($error)): ?>
                    <div class="mb-5 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs sm:text-sm leading-relaxed">
                        <?= $error; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="mb-5 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs sm:text-sm leading-relaxed">
                        <?= $success; ?>
                    </div>
                <?php endif; ?>

                <!-- PANEL 1: MASUK KHUSUS GOOGLE -->
                <div id="panelWali" class="<?= $tab === 'wali' ? '' : 'hidden'; ?>">
                    <div class="text-center mb-5">
                        <h2 class="text-base font-bold text-[#0B3D2E]">Masuk ke Portal Wali Santri</h2>
                        <p class="text-xs text-gray-500 mt-1 leading-relaxed">
                            Login wali santri kini cukup menggunakan akun Google terdaftar tanpa perlu mengingat kata sandi.
                        </p>
                    </div>

                    <a href="google_auth.php?action=login" class="btn-google">
                        <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"/>
                            <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"/>
                            <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"/>
                            <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"/>
                        </svg>
                        <span>Masuk dengan Google</span>
                    </a>

                    <?php if (!$google_configured || $show_google_setup): ?>
                        <div class="mt-4 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-[11.5px] text-amber-900 space-y-1.5 leading-relaxed">
                            <p class="font-bold">Konfigurasi Google OAuth Belum Terisi</p>
                            <p>Tambahkan variabel berikut pada file <code>.env</code> (XAMPP) atau <em>Environment Variables</em> (Vercel):</p>
                            <div class="p-2 rounded bg-white border border-amber-200 font-mono text-[10.5px] text-slate-800 overflow-x-auto">
                                GOOGLE_CLIENT_ID=...<br>
                                GOOGLE_CLIENT_SECRET=...<br>
                                Redirect URI: <?= htmlspecialchars($redirect_uri_hint); ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="mt-5 pt-4 border-t border-gray-100 text-center">
                        <p class="text-xs text-gray-500">
                            Santri atau wali belum terdaftar?
                            <button type="button" onclick="switchTab('register')" class="font-semibold text-[#16845B] hover:underline ml-1">
                                Daftar dengan data santri &rarr;
                            </button>
                        </p>
                    </div>
                </div>

                <!-- PANEL 2: PENDAFTARAN SANTRI BARU + AKUN WALI (GOOGLE) -->
                <div id="panelRegister" class="<?= $tab === 'register' ? '' : 'hidden'; ?>">
                    <?php if (!empty($google_pending['email'])): ?>
                        <div class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between gap-2 text-xs">
                            <div>
                                <span class="block text-[10px] font-bold uppercase tracking-wider text-emerald-800">Akun Google Terverifikasi</span>
                                <span class="font-semibold text-[#0B3D2E]"><?= htmlspecialchars($google_pending['email']); ?></span>
                            </div>
                            <a href="login.php?clear_google=1" class="text-[11px] font-semibold text-emerald-700 hover:underline shrink-0">Ganti Akun</a>
                        </div>
                    <?php else: ?>
                        <div class="mb-4">
                            <a href="google_auth.php?action=register" class="btn-google !py-2.5 !text-xs">
                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"/>
                                    <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"/>
                                    <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"/>
                                    <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"/>
                                </svg>
                                <span>Tautkan Akun Google Terlebih Dahulu</span>
                            </a>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php?tab=register" class="space-y-3.5">
                        <input type="hidden" name="action" value="register">

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Email Akun Google Wali *</label>
                            <input type="email" name="email_google" class="input-field"
                                   value="<?= htmlspecialchars($google_pending['email'] ?? ($_POST['email_google'] ?? '')); ?>"
                                   <?= !empty($google_pending['email']) ? 'readonly' : ''; ?>
                                   placeholder="contoh@gmail.com" required>
                        </div>

                        <div class="pt-2 border-t border-gray-100">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#0B3D2E] mb-2">Data Santri</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Lengkap Santri *</label>
                                    <input type="text" name="nama_santri" class="input-field"
                                           value="<?= htmlspecialchars($_POST['nama_santri'] ?? ''); ?>"
                                           placeholder="Nama lengkap ananda" required>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">NIS Santri <span class="font-normal text-gray-400">(opsional)</span></label>
                                    <input type="text" name="nis_santri" class="input-field font-mono"
                                           value="<?= htmlspecialchars($_POST['nis_santri'] ?? ''); ?>"
                                           placeholder="Kosongkan jika belum ada">
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Kompleks Asrama *</label>
                                <select name="kompleks_asrama" class="input-field" required>
                                    <option value="Putra" <?= (($_POST['kompleks_asrama'] ?? '') === 'Putra') ? 'selected' : ''; ?>>Asrama Putra (Laki-laki)</option>
                                    <option value="Putri" <?= (($_POST['kompleks_asrama'] ?? '') === 'Putri') ? 'selected' : ''; ?>>Asrama Putri (Perempuan)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1">Kamar Asrama *</label>
                                <input type="text" name="kamar_asrama" class="input-field"
                                       value="<?= htmlspecialchars($_POST['kamar_asrama'] ?? ''); ?>"
                                       placeholder="Cth: Kamar 204 (Al-Fatih)" required>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-gray-100">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-[#0B3D2E] mb-2">Data Orang Tua / Wali</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nama Lengkap Wali *</label>
                                    <input type="text" name="nama_wali" class="input-field"
                                           value="<?= htmlspecialchars($_POST['nama_wali'] ?? ($google_pending['name'] ?? '')); ?>"
                                           placeholder="Nama orang tua / wali" required>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Nomor WhatsApp Wali *</label>
                                    <input type="text" name="no_hp" class="input-field"
                                           value="<?= htmlspecialchars($_POST['no_hp'] ?? ''); ?>"
                                           placeholder="Contoh: 081234567890" required>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn-primary mt-2" style="background:#0B3D2E;" onmouseover="this.style.background='#16845B'" onmouseout="this.style.background='#0B3D2E'">
                            Daftarkan Santri &amp; Akun Google Wali
                        </button>
                    </form>

                    <p class="text-center text-xs text-gray-500 mt-4">
                        Sudah punya akun terhubung?
                        <button type="button" onclick="switchTab('wali')" class="font-semibold text-[#16845B] hover:underline">Masuk dengan Google</button>
                    </p>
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
    </script>
</body>
</html>
