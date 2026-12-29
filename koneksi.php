<?php
// koneksi.php - Koneksi ke Database MySQL Poskestren Al-Bahjah Bogor & Sistem Helper Terpadu

date_default_timezone_set('Asia/Jakarta');

// Muat file .env lokal jika tersedia (tidak menimpa Environment Variables server/hosting)
$env_file = __DIR__ . '/.env';
if (is_readable($env_file)) {
    $env_lines = @file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($env_lines)) {
        foreach ($env_lines as $env_line) {
            $env_line = trim($env_line);
            if ($env_line === '' || strpos($env_line, '#') === 0 || strpos($env_line, '=') === false) {
                continue;
            }
            list($env_key, $env_val) = explode('=', $env_line, 2);
            $env_key = trim($env_key);
            $env_val = trim($env_val, " \t\n\r\0\x0B\"'");
            if ($env_key !== '' && getenv($env_key) === false && !isset($_ENV[$env_key])) {
                putenv($env_key . '=' . $env_val);
                $_ENV[$env_key] = $env_val;
            }
        }
    }
}

// Konfigurasi Session Aman untuk Lokal & Cloud/Serverless
if (session_status() === PHP_SESSION_NONE) {
    if (getenv('VERCEL') || is_dir('/var/task')) {
        @ini_set('session.save_path', '/tmp');
    } elseif (!empty(session_save_path()) && !@is_writable(session_save_path())) {
        @ini_set('session.save_path', sys_get_temp_dir());
    }
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');

    $is_https = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (($_SERVER['SERVER_PORT'] ?? '') == 443) ||
        (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    );
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Security Headers dasar (tanpa mengganggu tampilan/CDN)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

// Deteksi environment produksi
$is_vercel = (getenv('VERCEL') == '1' || isset($_SERVER['VERCEL']) || isset($_ENV['VERCEL']) || is_dir('/var/task') || (PHP_OS_FAMILY === 'Linux' && !file_exists('/opt/lampp')));
$app_env   = getenv('APP_ENV') ?: ($is_vercel ? 'production' : 'local');
$is_prod   = ($app_env === 'production');

// Konfigurasi Database STRICT dari Environment Variables (fallback localhost hanya untuk XAMPP lokal)
$default_host     = $is_prod ? '' : 'localhost';
$default_port     = $is_prod ? 4000 : 3306;
$default_user     = $is_prod ? '' : 'root';
$default_pass     = '';
$default_database = 'poskestren_albahjah';

$host     = getenv('DB_HOST') ?: (getenv('MYSQLHOST') ?: $default_host);
$user     = getenv('DB_USER') ?: (getenv('MYSQLUSER') ?: $default_user);
$password = getenv('DB_PASSWORD') !== false ? getenv('DB_PASSWORD') : (getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : $default_pass);
$database = getenv('DB_NAME') ?: (getenv('MYSQLDATABASE') ?: $default_database);
$port     = (int)(getenv('DB_PORT') ?: (getenv('MYSQLPORT') ?: $default_port));

// Matikan exception throwing bawaan PHP 8.1+ agar tidak crash saat real_connect gagal
mysqli_report(MYSQLI_REPORT_OFF);

// Inisialisasi koneksi dengan dukungan SSL Cloud Database (seperti TiDB Cloud / Aiven)
$conn = mysqli_init();
if (!$conn) {
    die("Koneksi MySQL gagal diinisialisasi.");
}

$is_ssl = (getenv('DB_SSL') === 'true' || getenv('MYSQL_SSL') === 'true' || strpos($host, 'tidbcloud') !== false || strpos($host, 'aivencloud') !== false);
if ($is_ssl) {
    $ssl_ca = getenv('DB_SSL_CA') ?: NULL;
    $conn->ssl_set(NULL, NULL, $ssl_ca, NULL, NULL);
    $verify_cert = strtolower(getenv('DB_SSL_VERIFY') ?: 'true') !== 'false';
    $conn->options(MYSQLI_OPT_SSL_VERIFY_SERVER_CERT, $verify_cert);
}

$conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);

$db_connected = false;
$db_error = '';

if (empty($host) || empty($user)) {
    $db_error = 'Konfigurasi DB_HOST / DB_USER belum disetel pada environment server.';
} else {
    try {
        $flags = $is_ssl ? MYSQLI_CLIENT_SSL : 0;
        $connected = @$conn->real_connect($host, $user, $password, $database, $port, NULL, $flags);
        if (!$connected || $conn->connect_error) {
            $db_error = $conn->connect_error ?: mysqli_connect_error();
            error_log('[Poskestren DB Error] ' . $db_error);
            $db_connected = false;
        } else {
            $db_connected = true;
            @$conn->set_charset("utf8mb4");
            @$conn->query("SET time_zone = '+07:00'");
        }
    } catch (Throwable $e) {
        $db_connected = false;
        $db_error = $e->getMessage();
        error_log('[Poskestren DB Exception] ' . $db_error);
    }
}

// Helper: Memastikan koneksi database aktif pada halaman yang membutuhkan query
function require_db() {
    global $conn, $db_connected, $db_error, $host, $database, $port, $is_prod;
    if (!$db_connected || !$conn) {
        if ($is_prod) {
            http_response_code(503);
            die("<div style='font-family:sans-serif;padding:24px;background:#fee2e2;color:#991b1b;border-radius:12px;max-width:640px;margin:40px auto;border:1px solid #f87171;'>
                    <h3 style='margin-top:0;'>⚠️ Layanan Database Sedang Tidak Tersedia</h3>
                    <p>Sistem belum dapat terhubung ke server database. Silakan coba beberapa saat lagi atau hubungi administrator.</p>
                 </div>");
        }
        die("<div style='font-family:sans-serif;padding:24px;background:#fee2e2;color:#991b1b;border-radius:12px;max-width:640px;margin:40px auto;border:1px solid #f87171;'>
                <h3 style='margin-top:0;'>⚠️ Database Belum Terhubung</h3>
                <p>Sistem tidak dapat terhubung ke host database: <code>" . htmlspecialchars($host) . ":" . $port . "</code> dengan nama database <code>" . htmlspecialchars($database) . "</code>.</p>
                <p style='font-size:13px;color:#7f1d1d;'>Pastikan MySQL aktif (XAMPP) atau Environment Variable <b>DB_HOST</b>, <b>DB_USER</b>, <b>DB_PASSWORD</b>, dan <b>DB_NAME</b> sudah diisi di file <code>.env</code> / Project Settings.</p>
                <div style='background:#fff;padding:8px 12px;border-radius:6px;font-family:monospace;font-size:12px;color:#b91c1c;'>Error: " . htmlspecialchars($db_error) . "</div>
             </div>");
    }
}

// Helper Keamanan: CSRF Token
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf_token($token) {
    if (empty($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// Helper Keamanan: Pembatasan percobaan login (anti brute force dasar)
function login_throttle_key($scope = 'default') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return 'pk_login_fail_' . $scope . '_' . md5($ip);
}

function login_is_blocked($scope = 'default', $max_attempts = 5, $window_seconds = 300) {
    $key = login_throttle_key($scope);
    $entry = $_SESSION[$key] ?? null;
    if (!$entry || !is_array($entry)) {
        return false;
    }
    if ((time() - ($entry['first'] ?? 0)) > $window_seconds) {
        unset($_SESSION[$key]);
        return false;
    }
    return ($entry['count'] ?? 0) >= $max_attempts;
}

function login_record_failure($scope = 'default', $window_seconds = 300) {
    $key = login_throttle_key($scope);
    $now = time();
    $entry = $_SESSION[$key] ?? null;
    if (!$entry || !is_array($entry) || ($now - ($entry['first'] ?? 0)) > $window_seconds) {
        $_SESSION[$key] = ['count' => 1, 'first' => $now];
    } else {
        $_SESSION[$key]['count'] = ($entry['count'] ?? 0) + 1;
    }
}

function login_clear_failures($scope = 'default') {
    unset($_SESSION[login_throttle_key($scope)]);
}

/**
 * Cari akun petugas berdasarkan username, alias jabatan (farmasi/dokter/nakes/perawat/admin), atau nomor HP.
 */
function find_petugas_user_by_identifier($conn, $identifier) {
    $identifier = trim((string)$identifier);
    if ($identifier === '' || !$conn) {
        return null;
    }

    $alias_map = [
        'farmasi'  => ['farmasi', 'farmasi1'],
        'farmasi1' => ['farmasi1', 'farmasi'],
        'apoteker' => ['farmasi', 'farmasi1'],
        'dokter'   => ['nakes1', 'dokter'],
        'nakes'    => ['nakes2', 'nakes1', 'nakes'],
        'nakes1'   => ['nakes1', 'dokter'],
        'perawat'  => ['nakes2', 'perawat'],
        'nakes2'   => ['nakes2', 'perawat'],
        'admin'    => ['admin'],
    ];

    $u_lower = strtolower($identifier);
    if (isset($alias_map[$u_lower])) {
        $candidates = $alias_map[$u_lower];
        $in_placeholders = implode(',', array_fill(0, count($candidates), '?'));
        $types = str_repeat('s', count($candidates));
        $stmt = $conn->prepare(
            "SELECT * FROM users
             WHERE (username IN ($in_placeholders) OR no_hp = ?) AND is_active = 1
             ORDER BY CASE WHEN role != 'santri_wali' THEN 0 ELSE 1 END, FIELD(username, " . $in_placeholders . "), id ASC
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $params = array_merge($candidates, [$identifier], $candidates);
        $stmt->bind_param($types . 's' . $types, ...$params);
    } else {
        $stmt = $conn->prepare(
            "SELECT * FROM users
             WHERE (username = ? OR no_hp = ?) AND is_active = 1
             ORDER BY CASE WHEN role != 'santri_wali' THEN 0 ELSE 1 END, id ASC
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ss", $identifier, $identifier);
    }

    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/**
 * Verifikasi kata sandi pengguna terhadap password_hash (serta auto-upgrade jika tersimpan plaintext atau di kolom legacy `password`).
 */
function verify_and_upgrade_user_password($conn, $user, $plain_password) {
    if (!is_array($user) || $plain_password === '') {
        return false;
    }

    $stored_hash = (string)($user['password_hash'] ?? '');
    $legacy_pass = (string)($user['password'] ?? '');
    $verified    = false;
    $needs_save  = false;

    if ($stored_hash !== '') {
        $info = password_get_info($stored_hash);
        if (!empty($info['algo'])) {
            if (password_verify($plain_password, $stored_hash)) {
                $verified = true;
                $needs_save = password_needs_rehash($stored_hash, PASSWORD_BCRYPT);
            }
        } elseif (hash_equals($stored_hash, $plain_password)) {
            $verified = true;
            $needs_save = true;
        }
    }

    if (!$verified && $legacy_pass !== '') {
        $legacy_info = password_get_info($legacy_pass);
        if (!empty($legacy_info['algo'])) {
            $verified = password_verify($plain_password, $legacy_pass);
        } else {
            $verified = hash_equals($legacy_pass, $plain_password);
        }
        if ($verified) {
            $needs_save = true;
        }
    }

    if ($verified && $needs_save && $conn && !empty($user['id'])) {
        $new_hash = password_hash($plain_password, PASSWORD_BCRYPT);
        $uid = (int)$user['id'];
        $u_st = $conn->prepare("UPDATE users SET password_hash = ?, password = '' WHERE id = ?");
        if ($u_st) {
            $u_st->bind_param("si", $new_hash, $uid);
            @$u_st->execute();
        }
    }

    return $verified;
}

// Helper: Cek sesi login
function require_login($target = 'petugas') {
    if (!isset($_SESSION['user_id'])) {
        $_SESSION['flash_error'] = "Silakan login terlebih dahulu untuk mengakses sistem.";
        $target_url = ($target === 'wali') ? 'login.php' : 'login_petugas.php';
        header("Location: " . $target_url);
        exit();
    }
}

// Helper: Cek otorisasi role
function require_role($allowed_roles = []) {
    require_login();
    if (!in_array($_SESSION['role'], (array)$allowed_roles)) {
        $_SESSION['flash_error'] = "Akses Ditolak: Role Anda tidak memiliki izin untuk halaman ini.";
        header("Location: dashboard.php");
        exit();
    }
}

// Helper: Format tanggal Indonesia
function tgl_indo($datetime, $with_time = true) {
    if (!$datetime || $datetime == '0000-00-00 00:00:00') return '-';
    $timestamp = strtotime($datetime);
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $d = date('d', $timestamp);
    $m = $bulan[(int)date('m', $timestamp)];
    $y = date('Y', $timestamp);
    $t = date('H:i', $timestamp);
    return $with_time ? "$d $m $y, $t WIB" : "$d $m $y";
}

// Helper: Format badge prioritas triase (Clean developer aesthetic)
function badge_triase($tingkat_prioritas, $skor = null) {
    if ($tingkat_prioritas == 'P1_Gawat_Darurat' || ($skor !== null && $skor >= 0.80)) {
        return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold bg-red-100 text-red-900 border border-red-300">
                    <span class="w-1.5 h-1.5 rounded-full bg-red-600"></span>
                    P1 - Darurat
                </span>';
    } else if ($tingkat_prioritas == 'P2_Mendesak' || ($skor !== null && $skor >= 0.50)) {
        return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 text-amber-900 border border-amber-300">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-600"></span>
                    P2 - Mendesak
                </span>';
    } else {
        return '<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 text-emerald-900 border border-emerald-300">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                    P3 - Biasa
                </span>';
    }
}

// Helper: Tentukan halaman tujuan sesuai role & jabatan
function get_redirect_url($role, $nama_lengkap = '') {
    switch ($role) {
        case 'admin':
            return 'dashboard.php';

        case 'petugas_kesehatan':
            return 'dashboard_dokter.php';

        case 'petugas_farmasi':
            return 'dashboard_farmasi.php';

        case 'santri_wali':
            return 'wali.php';

        default:
            return 'dashboard.php';
    }
}
function set_flash($type, $message) {
    $_SESSION['flash_' . $type] = $message;
}

function get_flash($type) {
    if (isset($_SESSION['flash_' . $type])) {
        $msg = $_SESSION['flash_' . $type];
        unset($_SESSION['flash_' . $type]);
        return $msg;
    }
    return null;
}

// Helper: Mesin Kalkulasi SAW Terpusat
if (!function_exists('jalankan_kalkulasi_saw')) {
    function jalankan_kalkulasi_saw($conn) {
        // 1. Ambil seluruh kunjungan yang sedang menunggu triase / pemeriksaan
        $res_antrean = $conn->query("SELECT id, is_emergency_override FROM kunjungan_sakit WHERE status_antrean IN ('menunggu_triase', 'pemeriksaan')");
        $antrean_ids = [];
        $is_override_map = [];
        if ($res_antrean) {
            while ($r = $res_antrean->fetch_assoc()) {
                $antrean_ids[] = (int)$r['id'];
                $is_override_map[$r['id']] = ((int)($r['is_emergency_override'] ?? 0) === 1);
            }
        }

        if (empty($antrean_ids)) return;

        $id_list_str = implode(',', $antrean_ids);

        // 2. Ambil nilai raw untuk setiap alternatif dan kriteria
        $res_vals = $conn->query("SELECT kunjungan_id, kriteria_id, nilai_raw FROM saw_nilai_pemeriksaan WHERE kunjungan_id IN ($id_list_str)");
        $matriks_x = [];
        if ($res_vals) {
            while ($v = $res_vals->fetch_assoc()) {
                $kid = (int)$v['kunjungan_id'];
                $crit = (int)$v['kriteria_id'];
                $matriks_x[$kid][$crit] = (float)$v['nilai_raw'];
            }
        }

        // Ambil nilai skala crisp maksimum dari saw_sub_kriteria (skala standar triase 1–5)
        $res_max = $conn->query("SELECT kriteria_id, MAX(nilai_crisp) as max_c FROM saw_sub_kriteria GROUP BY kriteria_id");
        $max_kriteria = [];
        if ($res_max) {
            while ($mx = $res_max->fetch_assoc()) {
                $max_kriteria[(int)$mx['kriteria_id']] = (float)$mx['max_c'];
            }
        }
        for ($c = 1; $c <= 5; $c++) {
            if (!isset($max_kriteria[$c]) || $max_kriteria[$c] <= 0) {
                $max_kriteria[$c] = 5.0;
            }
        }

        // 3. Ambil bobot kriteria W dari saw_kriteria
        $res_w = $conn->query("SELECT id, bobot_persen FROM saw_kriteria");
        $bobot_w = [];
        if ($res_w) {
            while ($w = $res_w->fetch_assoc()) {
                $bobot_w[(int)$w['id']] = ((float)$w['bobot_persen']) / 100.0;
            }
        }

        // 4. Hitung Normalisasi (R) dan Nilai Preferensi Terbobot (V)
        foreach ($antrean_ids as $kid) {
            $skor_akhir = 0.0;
            for ($c = 1; $c <= 5; $c++) {
                $val_x   = $matriks_x[$kid][$c] ?? 1.0;
                $max_val = $max_kriteria[$c];

                // Kriteria Benefit SAW: R_ij = X_ij / Max(X_j)
                $r_ij = $max_val > 0 ? ($val_x / $max_val) : 0.0;
                $w_val = $bobot_w[$c] ?? 0.20;
                $terbobot = $r_ij * $w_val;
                $skor_akhir += $terbobot;

                // Update ke tabel saw_nilai_pemeriksaan
                $stmt_u = $conn->prepare("UPDATE saw_nilai_pemeriksaan SET nilai_normalisasi = ?, nilai_terbobot = ? WHERE kunjungan_id = ? AND kriteria_id = ?");
                if ($stmt_u) {
                    $stmt_u->bind_param("ddii", $r_ij, $terbobot, $kid, $c);
                    $stmt_u->execute();
                }
            }

            // Tentukan Tingkat Prioritas berdasarkan Skor SAW atau Emergency Override
            if (!empty($is_override_map[$kid])) {
                $prioritas = 'P1_Gawat_Darurat';
                $skor_akhir = max($skor_akhir, 1.0000);
            } else {
                if ($skor_akhir >= 0.80) {
                    $prioritas = 'P1_Gawat_Darurat';
                } elseif ($skor_akhir >= 0.50) {
                    $prioritas = 'P2_Mendesak';
                } else {
                    $prioritas = 'P3_Biasa';
                }
            }

            // Update ke tabel kunjungan_sakit
            $stmt_k_up = $conn->prepare("UPDATE kunjungan_sakit SET skor_saw_akhir = ?, tingkat_prioritas = ? WHERE id = ?");
            if ($stmt_k_up) {
                $stmt_k_up->bind_param("dsi", $skor_akhir, $prioritas, $kid);
                $stmt_k_up->execute();
            }
        }
    }
}

// Helper: Pastikan tabel rujukan_faskes tersedia untuk pencatatan rujukan RS/Faskes lanjutan
if (!function_exists('ensure_rujukan_table')) {
    function ensure_rujukan_table($conn) {
        if (!$conn || !($conn instanceof mysqli) || !empty($conn->connect_error)) {
            return false;
        }
        $sql = "CREATE TABLE IF NOT EXISTS rujukan_faskes (
            id INT(11) NOT NULL AUTO_INCREMENT,
            kunjungan_id INT(11) NOT NULL,
            no_rujukan VARCHAR(50) NOT NULL,
            faskes_tujuan VARCHAR(150) NOT NULL,
            poli_tujuan VARCHAR(100) DEFAULT 'IGD / Umum',
            alasan_rujukan TEXT DEFAULT NULL,
            pendamping VARCHAR(100) DEFAULT NULL,
            status_rujukan VARCHAR(50) DEFAULT 'Dirujuk',
            petugas_id INT(11) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_kunjungan (kunjungan_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        return (bool)@$conn->query($sql);
    }
}

// =========================================================================
// SISTEM MULTI-DEVICE LOGIN & LISENSI APLIKASI POSKESTREN
// =========================================================================

if (!function_exists('is_https_request')) {
    function is_https_request() {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    }
}

if (!function_exists('get_client_ip')) {
    function get_client_ip() {
        $xff = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($xff !== '') {
            $parts = explode(',', $xff);
            $ip = trim($parts[0]);
            if ($ip !== '') return substr($ip, 0, 45);
        }
        return substr((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 0, 45);
    }
}

if (!function_exists('parse_device_info')) {
    function parse_device_info($ua = '') {
        if ($ua === '') {
            $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        }
        $ua_low = strtolower($ua);

        $device_type = 'Desktop';
        if (strpos($ua_low, 'ipad') !== false || strpos($ua_low, 'tablet') !== false) {
            $device_type = 'Tablet';
        } elseif (strpos($ua_low, 'mobile') !== false || strpos($ua_low, 'android') !== false || strpos($ua_low, 'iphone') !== false) {
            $device_type = 'Mobile';
        }

        $browser = 'Browser Web';
        if (strpos($ua_low, 'edg/') !== false || strpos($ua_low, 'edge/') !== false) {
            $browser = 'Microsoft Edge';
        } elseif (strpos($ua_low, 'opr/') !== false || strpos($ua_low, 'opera') !== false) {
            $browser = 'Opera';
        } elseif (strpos($ua_low, 'chrome/') !== false && strpos($ua_low, 'chromium') === false) {
            $browser = 'Google Chrome';
        } elseif (strpos($ua_low, 'firefox/') !== false) {
            $browser = 'Mozilla Firefox';
        } elseif (strpos($ua_low, 'safari/') !== false && strpos($ua_low, 'chrome/') === false) {
            $browser = 'Safari';
        }

        $os = 'Perangkat Web';
        if (strpos($ua_low, 'iphone') !== false) {
            $os = 'iPhone (iOS)';
        } elseif (strpos($ua_low, 'ipad') !== false) {
            $os = 'iPad (iPadOS)';
        } elseif (strpos($ua_low, 'android') !== false) {
            $os = 'Android';
        } elseif (strpos($ua_low, 'windows') !== false) {
            $os = 'Windows';
        } elseif (strpos($ua_low, 'macintosh') !== false || strpos($ua_low, 'mac os x') !== false) {
            $os = 'macOS';
        } elseif (strpos($ua_low, 'linux') !== false) {
            $os = 'Linux';
        }

        return [
            'device_type' => $device_type,
            'browser'     => $browser,
            'os_name'     => $os,
            'device_name' => $browser . ' di ' . $os,
            'user_agent'  => substr($ua, 0, 255),
        ];
    }
}

if (!function_exists('ensure_license_and_device_tables')) {
    function ensure_license_and_device_tables($conn) {
        static $done = false;
        if ($done) return true;
        if (!$conn || !($conn instanceof mysqli) || !empty($conn->connect_error)) {
            return false;
        }

        $sql_lic = "CREATE TABLE IF NOT EXISTS app_licenses (
            id INT(11) NOT NULL AUTO_INCREMENT,
            license_key VARCHAR(64) NOT NULL,
            nama_instansi VARCHAR(150) NOT NULL,
            pemegang_lisensi VARCHAR(150) NOT NULL,
            paket_lisensi VARCHAR(80) NOT NULL DEFAULT 'Enterprise Multi-Device',
            tipe_lisensi VARCHAR(120) NOT NULL DEFAULT 'Lisensi Resmi Instansi Pesantren',
            max_devices_per_user INT(11) NOT NULL DEFAULT 10,
            max_total_devices INT(11) NOT NULL DEFAULT 100,
            berlaku_mulai DATE NOT NULL,
            berlaku_sampai DATE NOT NULL,
            status ENUM('aktif','nonaktif','kedaluwarsa') NOT NULL DEFAULT 'aktif',
            catatan TEXT DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_license_key (license_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        @$conn->query($sql_lic);

        $sql_dev = "CREATE TABLE IF NOT EXISTS user_device_sessions (
            id INT(11) NOT NULL AUTO_INCREMENT,
            auth_type ENUM('user','santri') NOT NULL DEFAULT 'user',
            account_id INT(11) NOT NULL,
            username VARCHAR(100) NOT NULL,
            nama_lengkap VARCHAR(120) NOT NULL DEFAULT '',
            role VARCHAR(50) NOT NULL,
            token_hash CHAR(64) NOT NULL,
            device_id VARCHAR(64) NOT NULL,
            device_name VARCHAR(120) NOT NULL,
            device_type ENUM('Desktop','Mobile','Tablet','Lainnya') NOT NULL DEFAULT 'Desktop',
            browser VARCHAR(60) NOT NULL DEFAULT 'Browser Web',
            os_name VARCHAR(60) NOT NULL DEFAULT 'Perangkat Web',
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_active DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_token_hash (token_hash),
            KEY idx_account (auth_type, account_id, is_active),
            KEY idx_device (device_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        @$conn->query($sql_dev);

        $cek = @$conn->query("SELECT COUNT(*) AS cnt FROM app_licenses");
        $cnt = $cek ? (int)($cek->fetch_assoc()['cnt'] ?? 0) : 0;
        if ($cnt === 0) {
            $stmt_seed = $conn->prepare("INSERT IGNORE INTO app_licenses
                (license_key, nama_instansi, pemegang_lisensi, paket_lisensi, tipe_lisensi, max_devices_per_user, max_total_devices, berlaku_mulai, berlaku_sampai, status, catatan)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif', ?)");
            if ($stmt_seed) {
                $lk   = 'ABJ-POSKESTREN-2026-MULTI';
                $inst = 'Poskestren Al-Bahjah Cabang Bogor';
                $pem  = 'Yayasan Lembaga Pengembangan Dakwah Al-Bahjah';
                $pkt  = 'Enterprise Multi-Device Edition';
                $tipe = 'Lisensi Resmi Instansi Pendidikan & Kesehatan Pesantren';
                $mpu  = 10;
                $mtd  = 100;
                $bm   = '2026-01-01';
                $bs   = '2028-12-31';
                $cat  = 'Lisensi multi-device aktif untuk operasional Admin, Dokter, Perawat, Farmasi, dan Portal Wali Santri.';
                $stmt_seed->bind_param("sssssiisss", $lk, $inst, $pem, $pkt, $tipe, $mpu, $mtd, $bm, $bs, $cat);
                @$stmt_seed->execute();
            }
        }

        $done = true;
        return true;
    }
}

if (!function_exists('get_active_license')) {
    function get_active_license($conn) {
        $fallback = [
            'id'                   => 1,
            'license_key'          => 'ABJ-POSKESTREN-2026-MULTI',
            'nama_instansi'        => 'Poskestren Al-Bahjah Cabang Bogor',
            'pemegang_lisensi'     => 'Yayasan Lembaga Pengembangan Dakwah Al-Bahjah',
            'paket_lisensi'        => 'Enterprise Multi-Device Edition',
            'tipe_lisensi'         => 'Lisensi Resmi Instansi Pendidikan & Kesehatan Pesantren',
            'max_devices_per_user' => 10,
            'max_total_devices'    => 100,
            'berlaku_mulai'        => '2026-01-01',
            'berlaku_sampai'       => '2028-12-31',
            'status'               => 'aktif',
            'catatan'              => 'Lisensi resmi multi-perangkat Poskestren Al-Bahjah Bogor.',
            'is_valid'             => true,
            'sisa_hari'            => 365,
        ];
        if (!$conn || !($conn instanceof mysqli) || !empty($conn->connect_error)) {
            return $fallback;
        }
        ensure_license_and_device_tables($conn);

        $res = @$conn->query("SELECT * FROM app_licenses ORDER BY (status = 'aktif') DESC, id ASC LIMIT 1");
        if (!$res || $res->num_rows === 0) {
            return $fallback;
        }
        $row = $res->fetch_assoc();
        $today = date('Y-m-d');
        $not_expired = empty($row['berlaku_sampai']) || ($today <= $row['berlaku_sampai']);
        $is_valid = ($row['status'] === 'aktif') && $not_expired;
        if ($row['status'] === 'aktif' && !$not_expired) {
            $row['status'] = 'kedaluwarsa';
        }
        $row['max_devices_per_user'] = max(1, (int)($row['max_devices_per_user'] ?? 10));
        $row['max_total_devices']    = max(1, (int)($row['max_total_devices'] ?? 100));
        $row['is_valid']             = $is_valid;
        $row['sisa_hari']            = !empty($row['berlaku_sampai'])
            ? max(0, (int)floor((strtotime($row['berlaku_sampai']) - strtotime($today)) / 86400))
            : 0;
        return $row;
    }
}

if (!function_exists('get_or_create_device_id')) {
    function get_or_create_device_id() {
        if (!empty($_COOKIE['poskestren_device_id']) && preg_match('/^[a-f0-9]{16,64}$/', $_COOKIE['poskestren_device_id'])) {
            return $_COOKIE['poskestren_device_id'];
        }
        if (!empty($_SESSION['device_id'])) {
            return $_SESSION['device_id'];
        }
        try {
            $did = bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            $did = hash('sha256', uniqid('dev_', true));
        }
        if (!headers_sent() && PHP_SAPI !== 'cli') {
            @setcookie('poskestren_device_id', $did, [
                'expires'  => time() + (86400 * 365),
                'path'     => '/',
                'secure'   => is_https_request(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_COOKIE['poskestren_device_id'] = $did;
        return $did;
    }
}

if (!function_exists('register_device_session')) {
    function register_device_session($conn, $auth_type, $account_id, $username, $role, $nama_lengkap, $remember_device = true) {
        if (!$conn || !($conn instanceof mysqli) || !empty($conn->connect_error)) {
            return ['ok' => false];
        }
        ensure_license_and_device_tables($conn);
        $license = get_active_license($conn);
        $max_per_user = max(1, (int)($license['max_devices_per_user'] ?? 10));

        $account_id = (int)$account_id;
        $auth_type  = ($auth_type === 'santri') ? 'santri' : 'user';
        $device_id  = get_or_create_device_id();
        $dev        = parse_device_info();
        $ip         = get_client_ip();

        // Nonaktifkan sesi lama milik perangkat fisik yang sama (agar tidak menduplikasi perangkat yang sama)
        $stmt_dup = $conn->prepare("UPDATE user_device_sessions SET is_active = 0 WHERE auth_type = ? AND account_id = ? AND device_id = ? AND is_active = 1");
        if ($stmt_dup) {
            $stmt_dup->bind_param("sis", $auth_type, $account_id, $device_id);
            @$stmt_dup->execute();
        }

        // Hitung perangkat aktif lain untuk akun ini; jika penuh >= kuota lisensi, rotasi perangkat terlama
        $stmt_cnt = $conn->prepare("SELECT id FROM user_device_sessions WHERE auth_type = ? AND account_id = ? AND is_active = 1 AND expires_at > NOW() ORDER BY last_active ASC");
        if ($stmt_cnt) {
            $stmt_cnt->bind_param("si", $auth_type, $account_id);
            $stmt_cnt->execute();
            $res_cnt = $stmt_cnt->get_result();
            $active_ids = [];
            while ($r = $res_cnt->fetch_assoc()) {
                $active_ids[] = (int)$r['id'];
            }
            if (count($active_ids) >= $max_per_user) {
                $need_trim = count($active_ids) - $max_per_user + 1;
                $to_trim = array_slice($active_ids, 0, $need_trim);
                if (!empty($to_trim)) {
                    $trim_str = implode(',', $to_trim);
                    @$conn->query("UPDATE user_device_sessions SET is_active = 0 WHERE id IN ($trim_str)");
                }
            }
        }

        try {
            $raw_token = bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            $raw_token = hash('sha256', uniqid('tok_', true) . microtime(true));
        }
        $token_hash = hash('sha256', $raw_token);
        $ttl_sec    = $remember_device ? (86400 * 30) : (3600 * 12);
        $now_str    = date('Y-m-d H:i:s');
        $exp_str    = date('Y-m-d H:i:s', time() + $ttl_sec);

        $stmt_ins = $conn->prepare("INSERT INTO user_device_sessions
            (auth_type, account_id, username, nama_lengkap, role, token_hash, device_id, device_name, device_type, browser, os_name, ip_address, user_agent, is_active, last_active, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)");
        if ($stmt_ins) {
            $stmt_ins->bind_param(
                "sisssssssssssss",
                $auth_type,
                $account_id,
                $username,
                $nama_lengkap,
                $role,
                $token_hash,
                $device_id,
                $dev['device_name'],
                $dev['device_type'],
                $dev['browser'],
                $dev['os_name'],
                $ip,
                $dev['user_agent'],
                $now_str,
                $exp_str
            );
            @$stmt_ins->execute();
        }

        $_SESSION['auth_type']         = $auth_type;
        $_SESSION['device_id']         = $device_id;
        $_SESSION['device_token_hash'] = $token_hash;

        if (!headers_sent() && PHP_SAPI !== 'cli') {
            @setcookie('poskestren_device_token', $raw_token, [
                'expires'  => $remember_device ? (time() + $ttl_sec) : 0,
                'path'     => '/',
                'secure'   => is_https_request(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        return [
            'ok'          => true,
            'device_name' => $dev['device_name'],
            'max_devices' => $max_per_user,
        ];
    }
}

if (!function_exists('revoke_current_device_session')) {
    function revoke_current_device_session($conn) {
        $hashes = [];
        if (!empty($_SESSION['device_token_hash'])) {
            $hashes[] = $_SESSION['device_token_hash'];
        }
        if (!empty($_COOKIE['poskestren_device_token'])) {
            $hashes[] = hash('sha256', $_COOKIE['poskestren_device_token']);
        }
        $hashes = array_unique(array_filter($hashes));

        if ($conn && ($conn instanceof mysqli) && empty($conn->connect_error)) {
            ensure_license_and_device_tables($conn);
            foreach ($hashes as $h) {
                $st = $conn->prepare("UPDATE user_device_sessions SET is_active = 0 WHERE token_hash = ?");
                if ($st) {
                    $st->bind_param("s", $h);
                    @$st->execute();
                }
            }
        }

        if (!headers_sent() && PHP_SAPI !== 'cli') {
            @setcookie('poskestren_device_token', '', [
                'expires'  => time() - 42000,
                'path'     => '/',
                'secure'   => is_https_request(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }
}

if (!function_exists('hydrate_session_from_device_cookie')) {
    function hydrate_session_from_device_cookie($conn) {
        if (PHP_SAPI === 'cli' || !$conn || !($conn instanceof mysqli) || !empty($conn->connect_error)) {
            return;
        }
        ensure_license_and_device_tables($conn);

        $raw_cookie = $_COOKIE['poskestren_device_token'] ?? '';
        $sess_hash  = $_SESSION['device_token_hash'] ?? '';

        // 1. Jika session sudah aktif dan terikat token perangkat, pastikan belum dicabut dari perangkat lain
        if (isset($_SESSION['user_id']) && $sess_hash !== '') {
            $st_chk = $conn->prepare("SELECT id, is_active, expires_at FROM user_device_sessions WHERE token_hash = ? LIMIT 1");
            if ($st_chk) {
                $st_chk->bind_param("s", $sess_hash);
                $st_chk->execute();
                $row_chk = $st_chk->get_result()->fetch_assoc();
                if ($row_chk && ((int)$row_chk['is_active'] !== 1 || strtotime($row_chk['expires_at']) <= time())) {
                    // Perangkat dikeluarkan dari jarak jauh / sesi kedaluwarsa
                    $_SESSION = [];
                    if (!headers_sent()) {
                        @setcookie('poskestren_device_token', '', ['expires' => time() - 42000, 'path' => '/', 'secure' => is_https_request(), 'httponly' => true, 'samesite' => 'Lax']);
                    }
                    $_SESSION['flash_error'] = "Sesi perangkat ini telah dikeluarkan atau kedaluwarsa. Silakan login kembali.";
                    return;
                }
                if ($row_chk) {
                    $ip_now = get_client_ip();
                    $now_dt = date('Y-m-d H:i:s');
                    $st_touch = $conn->prepare("UPDATE user_device_sessions SET last_active = ?, ip_address = ? WHERE id = ?");
                    if ($st_touch) {
                        $rid = (int)$row_chk['id'];
                        $st_touch->bind_param("ssi", $now_dt, $ip_now, $rid);
                        @$st_touch->execute();
                    }
                }
            }
            return;
        }

        // 2. Jika belum ada PHP session (mis. baru buka browser, ganti lambda Vercel, atau device baru ingat sesi), pulihkan dari cookie token
        if (!isset($_SESSION['user_id']) && $raw_cookie !== '' && preg_match('/^[a-f0-9]{32,128}$/', $raw_cookie)) {
            $tok_hash = hash('sha256', $raw_cookie);
            $st = $conn->prepare("SELECT * FROM user_device_sessions WHERE token_hash = ? AND is_active = 1 AND expires_at > NOW() LIMIT 1");
            if (!$st) return;
            $st->bind_param("s", $tok_hash);
            $st->execute();
            $dev_row = $st->get_result()->fetch_assoc();
            if (!$dev_row) return;

            $license = get_active_license($conn);
            if (empty($license['is_valid']) && $dev_row['role'] !== 'admin') {
                return;
            }

            if ($dev_row['auth_type'] === 'santri') {
                $st_s = $conn->prepare("SELECT * FROM santri WHERE id = ? LIMIT 1");
                if ($st_s) {
                    $aid = (int)$dev_row['account_id'];
                    $st_s->bind_param("i", $aid);
                    $st_s->execute();
                    $santri = $st_s->get_result()->fetch_assoc();
                    if ($santri) {
                        $_SESSION['user_id']           = (int)$santri['id'];
                        $_SESSION['username']          = $santri['nis'];
                        $_SESSION['nama_lengkap']      = $santri['nama_lengkap'];
                        $_SESSION['role']              = 'santri_wali';
                        $_SESSION['santri_id']         = (int)$santri['id'];
                        $_SESSION['auth_type']         = 'santri';
                        $_SESSION['device_id']         = $dev_row['device_id'];
                        $_SESSION['device_token_hash'] = $tok_hash;
                    }
                }
            } else {
                $st_u = $conn->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1 LIMIT 1");
                if ($st_u) {
                    $aid = (int)$dev_row['account_id'];
                    $st_u->bind_param("i", $aid);
                    $st_u->execute();
                    $user = $st_u->get_result()->fetch_assoc();
                    if ($user) {
                        $_SESSION['user_id']           = (int)$user['id'];
                        $_SESSION['username']          = $user['username'];
                        $_SESSION['nama_lengkap']      = $user['nama_lengkap'];
                        $_SESSION['role']              = $user['role'];
                        if (!empty($user['no_hp'])) {
                            $_SESSION['no_hp'] = $user['no_hp'];
                        }
                        $_SESSION['auth_type']         = 'user';
                        $_SESSION['device_id']         = $dev_row['device_id'];
                        $_SESSION['device_token_hash'] = $tok_hash;
                    }
                }
            }

            if (isset($_SESSION['user_id'])) {
                $ip_now = get_client_ip();
                $now_dt = date('Y-m-d H:i:s');
                $st_touch = $conn->prepare("UPDATE user_device_sessions SET last_active = ?, ip_address = ? WHERE id = ?");
                if ($st_touch) {
                    $did_row = (int)$dev_row['id'];
                    $st_touch->bind_param("ssi", $now_dt, $ip_now, $did_row);
                    @$st_touch->execute();
                }
            }
        }
    }
}

if ($db_connected) {
    ensure_license_and_device_tables($conn);
    hydrate_session_from_device_cookie($conn);
}
?>
