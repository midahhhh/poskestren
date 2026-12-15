<?php
// google_auth.php - Autentikasi Google OAuth 2.0 khusus Portal Wali Santri
require_once 'koneksi.php';

$client_id     = load_env_var('GOOGLE_CLIENT_ID');
$client_secret = load_env_var('GOOGLE_CLIENT_SECRET');

// Deteksi Redirect URI otomatis (mendukung localhost XAMPP & Vercel HTTPS)
$is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
$scheme   = $is_https ? 'https' : 'http';
$host_hdr = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dir_path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/google_auth.php')), '/');
$default_redirect_uri = $scheme . '://' . $host_hdr . $dir_path . '/google_auth.php';
$redirect_uri = load_env_var('GOOGLE_REDIRECT_URI', $default_redirect_uri);

$action = $_GET['action'] ?? ($_SESSION['google_oauth_intent'] ?? 'login');
if (!in_array($action, ['login', 'register'], true)) {
    $action = 'login';
}

// 1. Jika Google OAuth belum dikonfigurasi, beri petunjuk konfigurasi yang jelas
if (empty($client_id) || empty($client_secret)) {
    $target_tab = ($action === 'register') ? '&tab=register' : '';
    set_flash('error', 'Login Google belum dapat dijalankan karena <code>GOOGLE_CLIENT_ID</code> dan <code>GOOGLE_CLIENT_SECRET</code> belum dikonfigurasi.');
    header('Location: login.php?google_setup=1' . $target_tab);
    exit();
}

// 2. Tangani pembatalan / error dari Google
if (isset($_GET['error'])) {
    set_flash('error', 'Autentikasi Google dibatalkan atau gagal (' . htmlspecialchars((string)$_GET['error']) . '). Silakan coba kembali.');
    header('Location: login.php');
    exit();
}

// 3. Callback dari Google dengan authorization code
if (isset($_GET['code'])) {
    require_db();
    ensure_google_auth_schema($conn);

    $state_recv  = (string)($_GET['state'] ?? '');
    $state_saved = (string)($_SESSION['google_oauth_state'] ?? '');
    $intent      = $_SESSION['google_oauth_intent'] ?? 'login';
    unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_intent']);

    if (empty($state_recv) || empty($state_saved) || !hash_equals($state_saved, $state_recv)) {
        set_flash('error', 'Sesi keamanan OAuth tidak valid atau telah kedaluwarsa. Silakan ulangi masuk dengan Google.');
        header('Location: login.php');
        exit();
    }

    if (!function_exists('curl_init')) {
        set_flash('error', 'Ekstensi PHP cURL belum aktif di server untuk memverifikasi token Google.');
        header('Location: login.php');
        exit();
    }

    // Tukar authorization code dengan access token
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_POSTFIELDS     => http_build_query([
            'code'          => (string)$_GET['code'],
            'client_id'     => $client_id,
            'client_secret' => $client_secret,
            'redirect_uri'  => $redirect_uri,
            'grant_type'    => 'authorization_code',
        ]),
    ]);
    $token_raw = curl_exec($ch);
    $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $token_data = json_decode((string)$token_raw, true);
    if ($http_code !== 200 || empty($token_data['access_token'])) {
        set_flash('error', 'Gagal memverifikasi otorisasi Google. Periksa kesesuaian Client ID, Client Secret, dan Redirect URI.');
        header('Location: login.php');
        exit();
    }

    // Ambil profil Google terverifikasi
    $ch_u = curl_init('https://openidconnect.googleapis.com/v1/userinfo');
    curl_setopt_array($ch_u, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token_data['access_token']],
    ]);
    $user_raw  = curl_exec($ch_u);
    $user_code = (int)curl_getinfo($ch_u, CURLINFO_HTTP_CODE);
    curl_close($ch_u);

    $g_user = json_decode((string)$user_raw, true);
    $g_sub   = trim((string)($g_user['sub'] ?? ''));
    $g_email = strtolower(trim((string)($g_user['email'] ?? '')));
    $g_name  = trim((string)($g_user['name'] ?? 'Wali Santri'));
    $g_verif = !empty($g_user['email_verified']);

    if ($user_code !== 200 || empty($g_email) || !$g_verif) {
        set_flash('error', 'Email akun Google tidak terverifikasi atau tidak dapat dibaca.');
        header('Location: login.php');
        exit();
    }

    // Cari akun pada tabel users
    $stmt = $conn->prepare("SELECT * FROM users WHERE (google_sub = ? OR email = ? OR username = ?) AND is_active = 1 LIMIT 1");
    $stmt->bind_param("sss", $g_sub, $g_email, $g_email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user) {
        if ($user['role'] !== 'santri_wali') {
            set_flash('error', 'Akun Google ini terdaftar sebagai petugas medis/admin. Silakan masuk melalui Login Petugas.');
            header('Location: login_petugas.php');
            exit();
        }

        // Lengkapi google_sub & email bila sebelumnya belum tersimpan
        if (empty($user['google_sub']) || empty($user['email'])) {
            $up = $conn->prepare("UPDATE users SET google_sub = ?, email = ? WHERE id = ?");
            if ($up) {
                $up->bind_param("ssi", $g_sub, $g_email, $user['id']);
                $up->execute();
            }
        }

        // Jika pengguna sengaja dari tab daftar dan belum ada santri tertaut, arahkan ke pendaftaran santri tambahan bila perlu
        if ($intent === 'register') {
            $cek_anak = $conn->prepare("SELECT id FROM santri WHERE user_id_wali = ? LIMIT 1");
            $cek_anak->bind_param("i", $user['id']);
            $cek_anak->execute();
            if ($cek_anak->get_result()->num_rows === 0) {
                $_SESSION['google_pending'] = [
                    'email' => $g_email,
                    'name'  => $g_name,
                    'sub'   => $g_sub,
                ];
                set_flash('success', "Akun Google {$g_email} berhasil ditautkan. Lengkapi data santri untuk menghubungkan data anak Anda.");
                header('Location: login.php?tab=register');
                exit();
            }
        }

        unset($_SESSION['google_pending']);
        session_regenerate_id(true);
        $_SESSION['user_id']      = $user['id'];
        $_SESSION['username']     = $user['username'];
        $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
        $_SESSION['role']         = $user['role'];
        $_SESSION['no_hp']        = $user['no_hp'] ?? '';
        $_SESSION['email']        = $g_email;

        header('Location: wali.php');
        exit();
    }

    // Akun Google belum terdaftar: arahkan ke tab Daftar Baru dengan data Google terverifikasi
    $_SESSION['google_pending'] = [
        'email' => $g_email,
        'name'  => $g_name,
        'sub'   => $g_sub,
    ];
    set_flash('success', "Akun Google {$g_email} terverifikasi. Silakan lengkapi data santri (nama santri, wali, dan kamar asrama) untuk mendaftar.");
    header('Location: login.php?tab=register');
    exit();
}

// 4. Inisiasi redirect menuju Google OAuth 2.0
$state = bin2hex(random_bytes(16));
$_SESSION['google_oauth_state']  = $state;
$_SESSION['google_oauth_intent'] = $action;

$auth_url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
    'client_id'     => $client_id,
    'redirect_uri'  => $redirect_uri,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'access_type'   => 'online',
    'prompt'        => 'select_account',
    'state'         => $state,
]);

header('Location: ' . $auth_url);
exit();
