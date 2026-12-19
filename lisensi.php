<?php
// lisensi.php - Manajemen Lisensi Aplikasi & Sesi Multi-Device Poskestren Al-Bahjah Bogor
$page_title = "Lisensi & Perangkat Login";
$page_desc  = "Kelola informasi lisensi resmi sistem, kuota multi-device, dan pantau seluruh perangkat yang sedang login.";
require_once 'header.php';

if (!in_array($user_role, ['admin', 'petugas_kesehatan', 'petugas_farmasi'])) {
    set_flash('error', "Akses Ditolak: Anda tidak memiliki izin untuk halaman ini.");
    header("Location: index.php");
    exit();
}

ensure_license_and_device_tables($conn);
$current_user_id   = (int)($_SESSION['user_id'] ?? 0);
$current_auth_type = $_SESSION['auth_type'] ?? 'user';
$current_tok_hash  = $_SESSION['device_token_hash'] ?? '';

// ════════════════════════════════════════════════════════════════════
// HANDLER POST ACTIONS
// ════════════════════════════════════════════════════════════════════
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $act = $_POST['action'] ?? '';

    // 1. Update Pengaturan Lisensi (Khusus Admin)
    if ($act === 'update_lisensi' && $user_role === 'admin') {
        $lic_id         = (int)($_POST['license_id'] ?? 1);
        $license_key    = strtoupper(trim($_POST['license_key'] ?? ''));
        $nama_instansi  = trim($_POST['nama_instansi'] ?? '');
        $pemegang       = trim($_POST['pemegang_lisensi'] ?? '');
        $paket          = trim($_POST['paket_lisensi'] ?? '');
        $tipe           = trim($_POST['tipe_lisensi'] ?? '');
        $max_per_user   = max(1, min(100, (int)($_POST['max_devices_per_user'] ?? 10)));
        $max_total      = max(1, min(5000, (int)($_POST['max_total_devices'] ?? 100)));
        $berlaku_mulai  = trim($_POST['berlaku_mulai'] ?? date('Y-m-d'));
        $berlaku_sampai = trim($_POST['berlaku_sampai'] ?? date('Y-m-d', strtotime('+2 years')));
        $status         = in_array($_POST['status'] ?? '', ['aktif', 'nonaktif', 'kedaluwarsa']) ? $_POST['status'] : 'aktif';
        $catatan        = trim($_POST['catatan'] ?? '');

        if ($license_key === '' || $nama_instansi === '' || $pemegang === '') {
            set_flash('error', "Kode Lisensi, Nama Instansi, dan Pemegang Lisensi wajib diisi.");
        } else {
            $st_up = $conn->prepare("UPDATE app_licenses
                SET license_key = ?, nama_instansi = ?, pemegang_lisensi = ?, paket_lisensi = ?, tipe_lisensi = ?,
                    max_devices_per_user = ?, max_total_devices = ?, berlaku_mulai = ?, berlaku_sampai = ?, status = ?, catatan = ?
                WHERE id = ?");
            if ($st_up) {
                $st_up->bind_param(
                    "sssssiissssi",
                    $license_key, $nama_instansi, $pemegang, $paket, $tipe,
                    $max_per_user, $max_total, $berlaku_mulai, $berlaku_sampai, $status, $catatan, $lic_id
                );
                if ($st_up->execute()) {
                    set_flash('success', "Konfigurasi lisensi '{$license_key}' berhasil diperbarui (Kuota: {$max_per_user} perangkat/akun).");
                } else {
                    set_flash('error', "Gagal menyimpan lisensi: " . $conn->error);
                }
            }
        }
        header("Location: lisensi.php");
        exit();
    }

    // 2. Putuskan 1 perangkat milik sendiri
    if ($act === 'revoke_my_device') {
        $dev_row_id = (int)($_POST['device_row_id'] ?? 0);
        if ($dev_row_id > 0) {
            $st = $conn->prepare("UPDATE user_device_sessions SET is_active = 0 WHERE id = ? AND auth_type = ? AND account_id = ?");
            if ($st) {
                $st->bind_param("isi", $dev_row_id, $current_auth_type, $current_user_id);
                $st->execute();
                set_flash('success', "Akses perangkat tersebut telah dikeluarkan dari akun Anda.");
            }
        }
        header("Location: lisensi.php");
        exit();
    }

    // 3. Keluarkan semua perangkat lain milik akun sendiri
    if ($act === 'revoke_other_devices') {
        if ($current_tok_hash !== '') {
            $st = $conn->prepare("UPDATE user_device_sessions SET is_active = 0 WHERE auth_type = ? AND account_id = ? AND token_hash <> ? AND is_active = 1");
            if ($st) {
                $st->bind_param("sis", $current_auth_type, $current_user_id, $current_tok_hash);
                $st->execute();
                set_flash('success', "Seluruh perangkat lain untuk akun Anda berhasil dikeluarkan. Hanya perangkat ini yang tetap masuk.");
            }
        } else {
            $st = $conn->prepare("UPDATE user_device_sessions SET is_active = 0 WHERE auth_type = ? AND account_id = ? AND is_active = 1");
            if ($st) {
                $st->bind_param("si", $current_auth_type, $current_user_id);
                $st->execute();
                set_flash('success', "Sesi perangkat terdahulu telah dibersihkan.");
            }
        }
        header("Location: lisensi.php");
        exit();
    }

    // 4. Putuskan perangkat pengguna mana pun (Khusus Admin)
    if ($act === 'revoke_any_device' && $user_role === 'admin') {
        $dev_row_id = (int)($_POST['device_row_id'] ?? 0);
        if ($dev_row_id > 0) {
            $st = $conn->prepare("UPDATE user_device_sessions SET is_active = 0 WHERE id = ?");
            if ($st) {
                $st->bind_param("i", $dev_row_id);
                $st->execute();
                set_flash('success', "Sesi perangkat #{$dev_row_id} berhasil dihentikan oleh Admin.");
            }
        }
        header("Location: lisensi.php");
        exit();
    }
}

$license = get_active_license($conn);

// Hitung statistik sesi aktif sistem
$total_active_devices = 0;
$res_tot = $conn->query("SELECT COUNT(*) AS cnt FROM user_device_sessions WHERE is_active = 1 AND expires_at > NOW()");
if ($res_tot) {
    $total_active_devices = (int)($res_tot->fetch_assoc()['cnt'] ?? 0);
}

// Perangkat milik user yang sedang login
$my_devices = [];
$st_my = $conn->prepare("SELECT * FROM user_device_sessions WHERE auth_type = ? AND account_id = ? AND is_active = 1 AND expires_at > NOW() ORDER BY last_active DESC");
if ($st_my) {
    $st_my->bind_param("si", $current_auth_type, $current_user_id);
    $st_my->execute();
    $res_my = $st_my->get_result();
    while ($r = $res_my->fetch_assoc()) {
        $my_devices[] = $r;
    }
}

// Untuk Admin: daftar seluruh sesi perangkat aktif di sistem
$all_devices = [];
if ($user_role === 'admin') {
    $res_all = $conn->query("SELECT * FROM user_device_sessions WHERE is_active = 1 AND expires_at > NOW() ORDER BY last_active DESC LIMIT 60");
    if ($res_all) {
        while ($r = $res_all->fetch_assoc()) {
            $all_devices[] = $r;
        }
    }
}
?>

<div class="space-y-6">

    <!-- 1. RINGKASAN STATUS LISENSI & KUOTA MULTI-DEVICE -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="card p-4 border-l-4 <?= !empty($license['is_valid']) ? 'border-l-[#16845B]' : 'border-l-[#D64545]'; ?>">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#64756D]">Status Lisensi</span>
            <div class="mt-1.5 flex items-center gap-2">
                <?php if (!empty($license['is_valid'])): ?>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-[#16845B] border border-emerald-200">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        Lisensi Aktif
                    </span>
                <?php else: ?>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold bg-red-50 text-[#D64545] border border-red-200">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z"/></svg>
                        <?= htmlspecialchars(ucfirst($license['status'])); ?>
                    </span>
                <?php endif; ?>
            </div>
            <p class="text-[11px] font-mono text-[#0B3D2E] font-bold mt-2 truncate"><?= htmlspecialchars($license['license_key']); ?></p>
        </div>

        <div class="card p-4">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#64756D]">Perangkat Akun Anda</span>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span class="text-2xl font-bold text-[#0B3D2E]"><?= count($my_devices); ?></span>
                <span class="text-xs text-[#64756D]">/ <?= (int)$license['max_devices_per_user']; ?> maks. device</span>
            </div>
            <p class="text-[11px] text-[#64756D] mt-1">Login bersamaan di berbagai perangkat</p>
        </div>

        <div class="card p-4">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#64756D]">Total Perangkat Sistem</span>
            <div class="mt-1 flex items-baseline gap-1.5">
                <span class="text-2xl font-bold text-[#0B3D2E]"><?= $total_active_devices; ?></span>
                <span class="text-xs text-[#64756D]">/ <?= (int)$license['max_total_devices']; ?> kuota instansi</span>
            </div>
            <p class="text-[11px] text-[#64756D] mt-1">Seluruh role (Admin, Nakes, Farmasi, Wali)</p>
        </div>

        <div class="card p-4">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-[#64756D]">Masa Berlaku Lisensi</span>
            <div class="mt-1 text-lg font-bold text-[#0B3D2E]"><?= date('d M Y', strtotime($license['berlaku_sampai'])); ?></div>
            <p class="text-[11px] text-[#16845B] font-semibold mt-1">Sisa <?= (int)$license['sisa_hari']; ?> hari aktif</p>
        </div>
    </div>

    <!-- 2. PERANGKAT AKTIF AKUN ANDA (MULTI-DEVICE SESSION MANAGER) -->
    <div class="card overflow-hidden">
        <div class="p-5 border-b border-[#DCE7E0] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-[#0B3D2E]">Perangkat Login Aktif Akun Anda</h2>
                <p class="text-xs text-[#64756D] mt-0.5">
                    Anda dapat masuk dengan akun <strong><?= htmlspecialchars($user_name); ?></strong> di hingga <strong><?= (int)$license['max_devices_per_user']; ?> perangkat</strong> berbeda secara bersamaan (Laptop, PC Poli, Tablet, HP).
                </p>
            </div>
            <?php if (count($my_devices) > 1): ?>
            <form method="POST" onsubmit="return confirm('Keluarkan semua perangkat lain dan biarkan perangkat ini saja yang login?');">
                <input type="hidden" name="action" value="revoke_other_devices">
                <button type="submit" class="px-3.5 py-2 rounded-lg border border-red-200 bg-red-50 hover:bg-red-100 text-[#D64545] text-xs font-semibold transition whitespace-nowrap">
                    Keluarkan Semua Perangkat Lain
                </button>
            </form>
            <?php endif; ?>
        </div>

        <div class="overflow-x-auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Perangkat &amp; Browser</th>
                        <th>Tipe</th>
                        <th>Alamat IP</th>
                        <th>Terakhir Aktif</th>
                        <th>Kedaluwarsa Token</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($my_devices)): ?>
                        <?php foreach ($my_devices as $dev):
                            $is_current = ($current_tok_hash !== '' && hash_equals($current_tok_hash, $dev['token_hash']));
                        ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-lg <?= $is_current ? 'bg-emerald-50 text-[#16845B] border border-emerald-200' : 'bg-[#F5F8F6] text-[#64756D] border border-[#DCE7E0]'; ?> flex items-center justify-center shrink-0">
                                        <?php if ($dev['device_type'] === 'Mobile'): ?>
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                        <?php elseif ($dev['device_type'] === 'Tablet'): ?>
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                        <?php else: ?>
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="font-semibold text-[#0B3D2E] flex items-center gap-2 flex-wrap">
                                            <span><?= htmlspecialchars($dev['device_name']); ?></span>
                                            <?php if ($is_current): ?>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-[#16845B] border border-emerald-200">Perangkat Ini</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-[11px] text-[#64756D]">OS: <?= htmlspecialchars($dev['os_name']); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-[#F5F8F6] border border-[#DCE7E0] text-[#182923]">
                                    <?= htmlspecialchars($dev['device_type']); ?>
                                </span>
                            </td>
                            <td class="font-mono text-xs text-[#64756D]"><?= htmlspecialchars($dev['ip_address'] ?: '-'); ?></td>
                            <td class="text-xs text-[#182923]"><?= tgl_indo($dev['last_active']); ?></td>
                            <td class="text-xs text-[#64756D]"><?= tgl_indo($dev['expires_at'], false); ?></td>
                            <td class="text-right">
                                <?php if ($is_current): ?>
                                    <a href="logout.php" class="inline-block px-3 py-1.5 rounded-lg border border-[#DCE7E0] hover:bg-slate-50 text-xs font-semibold text-[#64756D]">
                                        Keluar
                                    </a>
                                <?php else: ?>
                                    <form method="POST" class="inline" onsubmit="return confirm('Keluarkan sesi pada perangkat ini?');">
                                        <input type="hidden" name="action" value="revoke_my_device">
                                        <input type="hidden" name="device_row_id" value="<?= (int)$dev['id']; ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 hover:bg-red-100 text-[#D64545] text-xs font-semibold transition">
                                            Keluarkan
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center py-8 text-xs text-[#64756D]">
                                Belum ada token perangkat persisten untuk sesi ini. Silakan login ulang dengan mencentang opsi "Tetap masuk di perangkat ini".
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 3. KONFIGURASI LISENSI APLIKASI (EDITABLE UNTUK ADMIN, READ-ONLY UNTUK PETUGAS) -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 card p-6">
            <div class="flex items-center justify-between gap-3 pb-4 mb-5 border-b border-[#DCE7E0]">
                <div>
                    <h2 class="text-base font-bold text-[#0B3D2E]">Sertifikat &amp; Pengaturan Lisensi Aplikasi</h2>
                    <p class="text-xs text-[#64756D] mt-0.5">Kontrak lisensi resmi perangkat lunak dan batas kuota multi-device Poskestren Al-Bahjah Bogor.</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-[#F5F8F6] border border-[#DCE7E0] text-[#0B3D2E]">
                    <?= $user_role === 'admin' ? 'Mode Kelola Admin' : 'Mode Baca'; ?>
                </span>
            </div>

            <?php if ($user_role === 'admin'): ?>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="update_lisensi">
                <input type="hidden" name="license_id" value="<?= (int)$license['id']; ?>">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Kode Lisensi (License Key)</label>
                        <input type="text" name="license_key" value="<?= htmlspecialchars($license['license_key']); ?>" class="input-field font-mono uppercase" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Status Lisensi</label>
                        <select name="status" class="input-field">
                            <option value="aktif" <?= $license['status'] === 'aktif' ? 'selected' : ''; ?>>Aktif</option>
                            <option value="nonaktif" <?= $license['status'] === 'nonaktif' ? 'selected' : ''; ?>>Nonaktif</option>
                            <option value="kedaluwarsa" <?= $license['status'] === 'kedaluwarsa' ? 'selected' : ''; ?>>Kedaluwarsa</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Nama Instansi Terdaftar</label>
                        <input type="text" name="nama_instansi" value="<?= htmlspecialchars($license['nama_instansi']); ?>" class="input-field" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Pemegang Lisensi / Yayasan</label>
                        <input type="text" name="pemegang_lisensi" value="<?= htmlspecialchars($license['pemegang_lisensi']); ?>" class="input-field" required>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Paket / Edisi Lisensi</label>
                        <input type="text" name="paket_lisensi" value="<?= htmlspecialchars($license['paket_lisensi']); ?>" class="input-field" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Tipe Lisensi</label>
                        <input type="text" name="tipe_lisensi" value="<?= htmlspecialchars($license['tipe_lisensi']); ?>" class="input-field" required>
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Maks. Device / Akun</label>
                        <input type="number" min="1" max="100" name="max_devices_per_user" value="<?= (int)$license['max_devices_per_user']; ?>" class="input-field" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Maks. Total Device</label>
                        <input type="number" min="1" max="5000" name="max_total_devices" value="<?= (int)$license['max_total_devices']; ?>" class="input-field" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Berlaku Mulai</label>
                        <input type="date" name="berlaku_mulai" value="<?= htmlspecialchars($license['berlaku_mulai']); ?>" class="input-field" required>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#182923] mb-1">Berlaku Sampai</label>
                        <input type="date" name="berlaku_sampai" value="<?= htmlspecialchars($license['berlaku_sampai']); ?>" class="input-field" required>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#182923] mb-1">Catatan Lisensi</label>
                    <textarea name="catatan" rows="2" class="input-field"><?= htmlspecialchars($license['catatan'] ?? ''); ?></textarea>
                </div>

                <div class="pt-2 flex justify-end">
                    <button type="submit" class="btn-green">Simpan Konfigurasi Lisensi</button>
                </div>
            </form>
            <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                <div class="p-3.5 rounded-xl bg-[#F5F8F6] border border-[#DCE7E0]">
                    <span class="text-[10px] uppercase font-bold text-[#64756D] block">Kode Lisensi</span>
                    <strong class="font-mono text-sm text-[#0B3D2E]"><?= htmlspecialchars($license['license_key']); ?></strong>
                </div>
                <div class="p-3.5 rounded-xl bg-[#F5F8F6] border border-[#DCE7E0]">
                    <span class="text-[10px] uppercase font-bold text-[#64756D] block">Edisi &amp; Tipe</span>
                    <strong class="text-[#0B3D2E]"><?= htmlspecialchars($license['paket_lisensi']); ?></strong>
                </div>
                <div class="p-3.5 rounded-xl bg-[#F5F8F6] border border-[#DCE7E0]">
                    <span class="text-[10px] uppercase font-bold text-[#64756D] block">Instansi Terdaftar</span>
                    <strong class="text-[#0B3D2E]"><?= htmlspecialchars($license['nama_instansi']); ?></strong>
                </div>
                <div class="p-3.5 rounded-xl bg-[#F5F8F6] border border-[#DCE7E0]">
                    <span class="text-[10px] uppercase font-bold text-[#64756D] block">Pemegang Lisensi</span>
                    <strong class="text-[#0B3D2E]"><?= htmlspecialchars($license['pemegang_lisensi']); ?></strong>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- 4. KETENTUAN LISENSI RESMI -->
        <div class="card p-6 bg-[#F5F8F6] space-y-3">
            <div class="flex items-center gap-2 text-[#0B3D2E]">
                <svg class="w-5 h-5 text-[#16845B]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <h3 class="text-sm font-bold">Ketentuan Lisensi &amp; Privasi</h3>
            </div>
            <p class="text-xs text-[#182923] leading-relaxed">
                Perangkat lunak <strong>SPK Health &amp; Triase Poskestren Al-Bahjah Bogor</strong> dilisensikan secara resmi untuk mendukung pelayanan triase SAW, rekam medis santri, pengelolaan farmasi, serta akses wali santri.
            </p>
            <ul class="text-xs text-[#64756D] space-y-2 list-disc pl-4">
                <li>Satu akun diizinkan aktif bersamaan hingga <strong class="text-[#0B3D2E]"><?= (int)$license['max_devices_per_user']; ?> perangkat</strong> sesuai paket lisensi instansi.</li>
                <li>Setiap perangkat menggunakan token terenkripsi (SHA-256) terpisah sehingga keluar pada satu perangkat tidak memutuskan sesi perangkat lain.</li>
                <li>Administrator berhak mencabut akses perangkat yang tidak dikenal atau menonaktifkan sesi secara jarak jauh.</li>
                <li>Seluruh data klinis santri dilindungi kerahasiaannya sesuai etika pelayanan kesehatan pesantren.</li>
            </ul>
        </div>
    </div>

    <?php if ($user_role === 'admin'): ?>
    <!-- 5. PANEL MONITORING SEMUA PERANGKAT PENGGUNA (KHUSUS ADMIN) -->
    <div class="card overflow-hidden">
        <div class="p-5 border-b border-[#DCE7E0] flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-[#0B3D2E]">Monitoring Perangkat Terhubung Seluruh Pengguna</h2>
                <p class="text-xs text-[#64756D] mt-0.5">Daftar semua perangkat aktif milik Admin, Dokter, Perawat, Farmasi, dan Wali Santri.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 text-[#16845B] border border-emerald-200">
                <?= count($all_devices); ?> Sesi Aktif
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Pengguna &amp; Role</th>
                        <th>Perangkat</th>
                        <th>IP Address</th>
                        <th>Terakhir Aktif</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($all_devices)): ?>
                        <?php foreach ($all_devices as $ad):
                            $is_me = ($current_tok_hash !== '' && hash_equals($current_tok_hash, $ad['token_hash']));
                        ?>
                        <tr>
                            <td>
                                <div class="font-semibold text-[#0B3D2E]"><?= htmlspecialchars($ad['nama_lengkap'] ?: $ad['username']); ?></div>
                                <div class="text-[11px] text-[#64756D]">
                                    <span class="font-mono"><?= htmlspecialchars($ad['username']); ?></span> &bull; <?= htmlspecialchars($ad['role']); ?>
                                </div>
                            </td>
                            <td>
                                <div class="text-xs font-semibold text-[#182923] flex items-center gap-1.5">
                                    <span><?= htmlspecialchars($ad['device_name']); ?></span>
                                    <?php if ($is_me): ?>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-[#16845B]">Sesi Ini</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-[11px] text-[#64756D]"><?= htmlspecialchars($ad['device_type']); ?> &bull; <?= htmlspecialchars($ad['os_name']); ?></div>
                            </td>
                            <td class="font-mono text-xs text-[#64756D]"><?= htmlspecialchars($ad['ip_address'] ?: '-'); ?></td>
                            <td class="text-xs text-[#182923]"><?= tgl_indo($ad['last_active']); ?></td>
                            <td class="text-right">
                                <?php if ($is_me): ?>
                                    <span class="text-[11px] text-[#64756D] font-semibold">Perangkat Aktif</span>
                                <?php else: ?>
                                    <form method="POST" class="inline" onsubmit="return confirm('Hentikan akses perangkat pengguna ini?');">
                                        <input type="hidden" name="action" value="revoke_any_device">
                                        <input type="hidden" name="device_row_id" value="<?= (int)$ad['id']; ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 hover:bg-red-100 text-[#D64545] text-xs font-semibold transition">
                                            Putuskan Akses
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-8 text-xs text-[#64756D]">Belum ada sesi perangkat aktif tercatat.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php require_once 'footer.php'; ?>
