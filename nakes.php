<?php
// nakes.php - Papan Shift Petugas Poskestren Al-Bahjah Bogor
$page_title = "Petugas Jaga Shift";
$page_desc  = "Dokter, perawat, dan apoteker yang bertugas saat ini.";
require_once 'header.php';

// Hanya admin & petugas kesehatan yang bisa akses
if (!in_array($user_role, ['admin', 'petugas_kesehatan'])) {
    set_flash('error', "Akses Ditolak.");
    header("Location: dashboard.php"); exit;
}

// ── Buat tabel shift_jaga jika belum ada ─────────────────────
$conn->query("CREATE TABLE IF NOT EXISTS shift_jaga (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    posisi      VARCHAR(50)  NOT NULL UNIQUE,  -- 'dokter', 'perawat', 'farmasi'
    nama        VARCHAR(150) NOT NULL,
    catatan     VARCHAR(255) DEFAULT '',
    updated_by  INT DEFAULT NULL,
    updated_at  DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Isi default jika kosong
$cek = $conn->query("SELECT COUNT(*) c FROM shift_jaga")->fetch_assoc()['c'];
if ($cek == 0) {
    $conn->query("INSERT INTO shift_jaga (posisi, nama, catatan) VALUES
        ('dokter',  'dr. H. Ahmad Fauzan, Sp.A',   'Dokter Penanggung Jawab'),
        ('perawat', 'Ns. Hendra Pratama, S.Kep',    'Perawat Triase'),
        ('farmasi', 'Apt. Rahmat Hidayat, S.Farm',  'Apoteker Jaga')");
}

// ── Proses update shift (hanya admin) ───────────────────────
$flash_ok  = '';
$flash_err = '';
if ($f = get_flash('success')) $flash_ok  = $f;
if ($f = get_flash('error'))   $flash_err = $f;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_shift') {
    if ($user_role !== 'admin') {
        set_flash('error', "Hanya Admin yang dapat mengubah data petugas shift.");
        header("Location: nakes.php"); exit;
    }

    $posisi  = trim($_POST['posisi']  ?? '');
    $nama    = trim($_POST['nama']    ?? '');
    $catatan = trim($_POST['catatan'] ?? '');
    $uid     = $_SESSION['user_id'];

    if (empty($posisi) || empty($nama)) {
        set_flash('error', "Posisi dan nama wajib diisi.");
        header("Location: nakes.php"); exit;
    }

    // Upsert — update jika sudah ada, insert jika belum
    $stmt = $conn->prepare("INSERT INTO shift_jaga (posisi, nama, catatan, updated_by) VALUES (?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE nama=VALUES(nama), catatan=VALUES(catatan), updated_by=VALUES(updated_by)");
    $stmt->bind_param("sssi", $posisi, $nama, $catatan, $uid);
    if ($stmt->execute()) {
        set_flash('success', "Data petugas shift berhasil diperbarui.");
    } else {
        set_flash('error', "Gagal menyimpan. Coba lagi.");
    }
    header("Location: nakes.php"); exit;
}

// ── Ambil data shift saat ini ────────────────────────────────
$shift = [];
$res   = $conn->query("SELECT sj.*, u.nama_lengkap as diubah_oleh
                        FROM shift_jaga sj
                        LEFT JOIN users u ON u.id = sj.updated_by
                        ORDER BY FIELD(posisi,'dokter','perawat','farmasi')");
while ($r = $res->fetch_assoc()) $shift[$r['posisi']] = $r;

// ── Ambil semua user aktif per role untuk dropdown ───────────
$dokter_list  = [];
$perawat_list = [];
$farmasi_list = [];
$res_users = $conn->query("SELECT id, nama_lengkap, role FROM users WHERE is_active=1 AND role != 'santri_wali' ORDER BY role, nama_lengkap");
while ($u = $res_users->fetch_assoc()) {
    if ($u['role'] === 'admin' || $u['role'] === 'petugas_kesehatan') {
        // Cek apakah nama mengandung prefix dokter
        $nama_low = strtolower($u['nama_lengkap']);
        $is_dr = strpos($nama_low,'dr.') !== false || strpos($nama_low,'sp.') !== false;
        if ($is_dr) $dokter_list[]  = $u;
        else        $perawat_list[] = $u;
    } elseif ($u['role'] === 'petugas_farmasi') {
        $farmasi_list[] = $u;
    }
}

// Konfigurasi posisi
$posisi_config = [
    'dokter'  => ['label'=>'Dokter Jaga',   'badge'=>'bg-emerald-50 text-[#16845B] border-emerald-200', 'btn'=>'bg-[#16845B] hover:bg-[#0B3D2E]', 'border'=>'border-t-[#16845B]', 'list'=>$dokter_list],
    'perawat' => ['label'=>'Perawat Triase', 'badge'=>'bg-blue-50 text-blue-700 border-blue-200',         'btn'=>'bg-blue-700 hover:bg-blue-800',   'border'=>'border-t-blue-600',   'list'=>$perawat_list],
    'farmasi' => ['label'=>'Apoteker Jaga',  'badge'=>'bg-purple-50 text-purple-700 border-purple-200',   'btn'=>'bg-purple-700 hover:bg-purple-800','border'=>'border-t-purple-600', 'list'=>$farmasi_list],
];
?>

<!-- Flash messages -->
<?php if (!empty($flash_ok)): ?>
<div class="mb-5 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm flex items-center justify-between">
    <span><?= htmlspecialchars($flash_ok); ?></span>
    <button onclick="this.parentElement.remove()" class="text-emerald-600 font-bold ml-3">&times;</button>
</div>
<?php endif; ?>
<?php if (!empty($flash_err)): ?>
<div class="mb-5 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm flex items-center justify-between">
    <span><?= htmlspecialchars($flash_err); ?></span>
    <button onclick="this.parentElement.remove()" class="text-red-600 font-bold ml-3">&times;</button>
</div>
<?php endif; ?>

<!-- Header info -->
<div class="flex items-center justify-between mb-6 flex-wrap gap-2">
    <div>
        <p class="text-sm text-gray-500 mt-0.5">
            Shift aktif saat ini &mdash;
            <strong class="text-[#0B3D2E]"><?= date('l, d F Y'); ?></strong> &bull;
            <strong class="text-[#0B3D2E]"><?= date('H:i'); ?> WIB</strong>
        </p>
    </div>
    <?php if ($user_role === 'admin'): ?>
    <span class="text-xs font-semibold px-3 py-1 rounded-lg bg-purple-100 text-purple-700 border border-purple-200">
        Mode Admin — Kelola Shift
    </span>
    <?php endif; ?>
</div>

<!-- ── PAPAN NAMA SHIFT (3 kartu bersih) ────────────────────── -->
<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-7">
    <?php foreach ($posisi_config as $posisi => $cfg):
        $data = $shift[$posisi] ?? null;
        $nama_jaga   = $data['nama']    ?? '(Belum diatur)';
        $catatan_jaga = $data['catatan'] ?? '';
        $diubah_oleh  = $data['diubah_oleh'] ?? null;
        $diubah_saat  = $data['updated_at']  ?? null;
    ?>
    <div class="card p-5 border-t-4 <?= $cfg['border']; ?> flex flex-col gap-3">

        <!-- Badge posisi -->
        <div class="flex items-center justify-between">
            <span class="px-2 py-0.5 rounded text-[11px] font-bold uppercase tracking-wider border <?= $cfg['badge']; ?>">
                <?= $cfg['label']; ?>
            </span>
        </div>

        <!-- Nama petugas -->
        <div>
            <div class="text-lg font-bold text-[#0B3D2E] leading-snug">
                <?= htmlspecialchars($nama_jaga); ?>
            </div>
            <?php if (!empty($catatan_jaga)): ?>
            <div class="text-xs text-[#64756D] mt-1">
                <?= htmlspecialchars($catatan_jaga); ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Info update -->
        <?php if ($diubah_oleh && $diubah_saat): ?>
        <div class="text-[11px] text-[#64756D] border-t border-[#DCE7E0] pt-2.5">
            Diperbarui oleh <strong class="text-[#182923]"><?= htmlspecialchars($diubah_oleh); ?></strong><br>
            <?= tgl_indo($diubah_saat, true); ?>
        </div>
        <?php endif; ?>

        <!-- Tombol edit (hanya admin) -->
        <?php if ($user_role === 'admin'): ?>
        <button type="button" onclick="bukaEdit('<?= $posisi; ?>', '<?= htmlspecialchars(addslashes($nama_jaga)); ?>', '<?= htmlspecialchars(addslashes($catatan_jaga)); ?>', '<?= $cfg['label']; ?>')"
                class="mt-auto py-2 px-3 rounded-lg text-white text-xs font-semibold transition w-full <?= $cfg['btn']; ?>">
            Ganti Petugas Shift
        </button>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>

<!-- ── DAFTAR SEMUA AKUN AKTIF (read-only, info saja) ────── -->
<div class="card overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
        <div>
            <h2 class="text-sm font-bold text-[#0B3D2E]">Direktori Akun Petugas Aktif</h2>
            <p class="text-xs text-gray-400 mt-0.5">Semua akun yang terdaftar di sistem. Untuk menambah/nonaktifkan akun hubungi admin.</p>
        </div>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="bg-gray-50 text-xs text-gray-500 font-semibold border-b border-gray-100 uppercase tracking-wide">
                    <th class="px-5 py-3 text-left">Nama Lengkap</th>
                    <th class="px-5 py-3 text-left">Username</th>
                    <th class="px-5 py-3 text-left">Role</th>
                    <th class="px-5 py-3 text-left">No. HP</th>
                    <th class="px-5 py-3 text-center">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php
                $res_all = $conn->query("SELECT * FROM users WHERE role != 'santri_wali' ORDER BY role, nama_lengkap ASC");
                $role_label = [
                    'admin'             => ['label'=>'Dokter / Admin',  'bg'=>'bg-purple-100 text-purple-700'],
                    'petugas_kesehatan' => ['label'=>'Tenaga Medis',    'bg'=>'bg-emerald-100 text-emerald-700'],
                    'petugas_farmasi'   => ['label'=>'Farmasi',         'bg'=>'bg-blue-100 text-blue-700'],
                ];
                if ($res_all) while ($u = $res_all->fetch_assoc()):
                    $rl = $role_label[$u['role']] ?? ['label'=>ucfirst($u['role']),'bg'=>'bg-gray-100 text-gray-600'];
                ?>
                <tr class="hover:bg-gray-50 transition">
                    <td class="px-5 py-3.5">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-full bg-[#0B3D2E] text-white flex items-center justify-center font-bold text-sm flex-shrink-0">
                                <?= strtoupper(mb_substr($u['nama_lengkap'], 0, 1)); ?>
                            </div>
                            <span class="font-semibold text-[#0B3D2E]"><?= htmlspecialchars($u['nama_lengkap']); ?></span>
                        </div>
                    </td>
                    <td class="px-5 py-3.5 font-mono text-gray-500 text-xs">@<?= htmlspecialchars($u['username']); ?></td>
                    <td class="px-5 py-3.5">
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full <?= $rl['bg']; ?>">
                            <?= $rl['label']; ?>
                        </span>
                    </td>
                    <td class="px-5 py-3.5 font-mono text-xs text-gray-500"><?= htmlspecialchars($u['no_hp'] ?: '-'); ?></td>
                    <td class="px-5 py-3.5 text-center">
                        <?php if ($u['is_active']): ?>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded bg-emerald-100 text-emerald-700">Aktif</span>
                        <?php else: ?>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded bg-gray-100 text-gray-500">Nonaktif</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ── MODAL EDIT SHIFT (hanya admin) ───────────────────────── -->
<?php if ($user_role === 'admin'): ?>
<div id="modal-shift" class="fixed inset-0 z-50 bg-black/50 items-center justify-center p-4" style="display:none;">
    <div class="card w-full max-w-md p-6 max-h-[92vh] overflow-y-auto pk-modal-anim">

        <!-- Header modal -->
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-[#DCE7E0]">
            <div>
                <div id="modal-title" class="font-bold text-sm text-[#0B3D2E]">Ganti Petugas Shift</div>
                <div class="text-xs text-[#64756D] mt-0.5">Masukkan nama petugas yang bertugas shift ini.</div>
            </div>
            <button type="button" onclick="tutupModal()" class="text-slate-400 hover:text-slate-700 text-xl font-bold leading-none">&times;</button>
        </div>

        <form method="POST" action="nakes.php" class="space-y-4">
            <input type="hidden" name="action" value="update_shift">
            <input type="hidden" name="posisi" id="modal-posisi">

            <div>
                <label class="block text-xs font-semibold text-[#182923] mb-1.5">Nama Petugas Jaga</label>
                <!-- Input manual -->
                <input type="text" name="nama" id="modal-nama" required
                       placeholder="Ketik nama lengkap beserta gelar..."
                       class="input-field">
                <!-- Atau pilih dari akun terdaftar -->
                <div id="dropdown-container" class="mt-2">
                    <label class="block text-[11px] text-[#64756D] mb-1">Atau pilih dari akun terdaftar:</label>
                    <select id="modal-dropdown" onchange="pilihDariDropdown(this.value)" class="input-field">
                        <option value="">Pilih nama dari sistem...</option>
                    </select>
                </div>
                <!-- Data akun per posisi (hidden JSON) -->
                <script id="data-dokter"  type="application/json"><?= json_encode(array_map(fn($u)=>$u['nama_lengkap'], $dokter_list));  ?></script>
                <script id="data-perawat" type="application/json"><?= json_encode(array_map(fn($u)=>$u['nama_lengkap'], $perawat_list)); ?></script>
                <script id="data-farmasi" type="application/json"><?= json_encode(array_map(fn($u)=>$u['nama_lengkap'], $farmasi_list)); ?></script>
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#182923] mb-1.5">Keterangan / Jabatan</label>
                <input type="text" name="catatan" id="modal-catatan"
                       placeholder="Contoh: Dokter Penanggung Jawab, Shift Pagi..."
                       class="input-field">
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="tutupModal()" class="btn-outline">
                    Batal
                </button>
                <button type="submit" class="btn-green">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function bukaEdit(posisi, nama, catatan, label) {
        document.getElementById('modal-shift').style.display = 'flex';
        document.getElementById('modal-title').textContent   = 'Ganti Petugas: ' + label;
        document.getElementById('modal-posisi').value        = posisi;
        document.getElementById('modal-nama').value          = nama;
        document.getElementById('modal-catatan').value       = catatan;

        // Isi dropdown sesuai posisi
        const dataEl = document.getElementById('data-' + posisi);
        const dropdown = document.getElementById('modal-dropdown');
        dropdown.innerHTML = '<option value="">Pilih nama dari sistem...</option>';
        if (dataEl) {
            const names = JSON.parse(dataEl.textContent);
            names.forEach(n => {
                const opt = document.createElement('option');
                opt.value = n;
                opt.textContent = n;
                if (n === nama) opt.selected = true;
                dropdown.appendChild(opt);
            });
        }
        document.getElementById('modal-nama').focus();
    }

    function tutupModal() {
        document.getElementById('modal-shift').style.display = 'none';
    }

    function pilihDariDropdown(val) {
        if (val) document.getElementById('modal-nama').value = val;
    }

    // Tutup klik backdrop
    document.getElementById('modal-shift').addEventListener('click', function(e) {
        if (e.target === this) tutupModal();
    });
</script>
<?php endif; ?>

<?php require_once 'footer.php'; ?>
