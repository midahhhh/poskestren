<?php
// farmasi.php - Pelayanan Resep Farmasi & Manajemen Stok Obat (Khusus Admin)
$page_title = "Manajemen Stok & Farmasi";
$page_desc  = "Kelola persediaan obat, tambah obat baru, restock pasokan, dan audit mutasi.";
require_once 'header.php';

// Hak akses: KHUSUS ADMIN
if ($user_role !== 'admin') {
    set_flash('error', "Akses Ditolak: Modul Farmasi ini khusus untuk Admin. Apoteker diarahkan ke Dashboard Farmasi.");
    header("Location: dashboard_farmasi.php"); exit;
}

$active_tab = $_GET['tab'] ?? 'resep';

// ── Serahkan Resep (atomic transaction) ─────────────────────
if (isset($_GET['serahkan_resep_id'])) {
    $resep_id  = (int)$_GET['serahkan_resep_id'];
    $petugas_id = $_SESSION['user_id'];
    $conn->begin_transaction();
    try {
        $q = $conn->query("SELECT rd.*, o.nama_obat, o.stok_sekarang
                           FROM resep_obat_detail rd JOIN obat o ON rd.obat_id=o.id
                           WHERE rd.resep_id=$resep_id FOR UPDATE");
        while ($it = $q->fetch_assoc()) {
            if ($it['stok_sekarang'] < $it['jumlah'])
                throw new Exception("Stok '{$it['nama_obat']}' tidak cukup (ada {$it['stok_sekarang']}, diminta {$it['jumlah']}).");
            $conn->query("UPDATE obat SET stok_sekarang=stok_sekarang-{$it['jumlah']} WHERE id={$it['obat_id']}");
            $ket = "Penyerahan resep #$resep_id";
            $stmt = $conn->prepare("INSERT INTO obat_mutasi_stok (obat_id,jenis_mutasi,jumlah,keterangan,user_id) VALUES (?,?,?,?,?)");
            $mut  = 'keluar';
            $stmt->bind_param("isisi", $it['obat_id'], $mut, $it['jumlah'], $ket, $petugas_id);
            $stmt->execute();
        }
        $conn->query("UPDATE resep_obat SET status_resep='selesai', petugas_farmasi_id=$petugas_id WHERE id=$resep_id");
        $conn->commit();
        set_flash('success', "Resep #$resep_id berhasil diserahkan. Stok terpotong otomatis.");
    } catch (Exception $e) {
        $conn->rollback();
        set_flash('error', "Gagal: " . $e->getMessage());
    }
    header("Location: farmasi.php?tab=resep"); exit;
}

// ── Proses resep ─────────────────────────────────────────────
if (isset($_GET['proses_resep_id'])) {
    $rid = (int)$_GET['proses_resep_id'];
    $conn->query("UPDATE resep_obat SET status_resep='diproses' WHERE id=$rid");
    set_flash('success', "Status resep diperbarui ke 'Sedang Disiapkan'.");
    header("Location: farmasi.php?tab=resep"); exit;
}

// ── Tambah obat baru ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='tambah_obat') {
    $kode  = trim($_POST['kode_obat']);
    $nama  = trim($_POST['nama_obat']);
    $kat   = (int)$_POST['kategori_id'];
    $sat   = trim($_POST['satuan']);
    $stok  = (int)$_POST['stok_sekarang'];
    $min   = (int)$_POST['stok_minimal'];
    $exp   = $_POST['exp_date'];
    $ket   = trim($_POST['keterangan']??'');
    if ($kat > 0 && !empty($nama) && !empty($kode) && !empty($sat) && !empty($exp)) {
        $stmt  = $conn->prepare("INSERT INTO obat (kategori_id,kode_obat,nama_obat,satuan,stok_minimal,stok_sekarang,exp_date,keterangan) VALUES (?,?,?,?,?,?,?,?)");
        $stmt->bind_param("isssiiss", $kat,$kode,$nama,$sat,$min,$stok,$exp,$ket);
        if ($stmt->execute()) {
            $oid = $conn->insert_id;
            $uid = $_SESSION['user_id'];
            if ($stok > 0) {
                $jm  = 'masuk'; $kt = "Stok awal (" . ($ket ?: "Logistik Farmasi") . ")";
                $s2  = $conn->prepare("INSERT INTO obat_mutasi_stok (obat_id,jenis_mutasi,jumlah,keterangan,user_id) VALUES (?,?,?,?,?)");
                $s2->bind_param("isisi", $oid,$jm,$stok,$kt,$uid);
                $s2->execute();
            }
            set_flash('success', "Obat '$nama' ($kode) berhasil ditambahkan.");
        } else {
            set_flash('error', "Gagal menambah obat: " . ($conn->error ?: "Kode mungkin sudah terdaftar."));
        }
    } else {
        set_flash('error', "Mohon lengkapi seluruh kolom formulir obat.");
    }
    header("Location: farmasi.php?tab=inventaris"); exit;
}

// ── Edit obat ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='edit_obat') {
    $id    = (int)($_POST['obat_id'] ?? 0);
    $kat   = (int)($_POST['kategori_id'] ?? 0);
    $kode  = trim($_POST['kode_obat'] ?? '');
    $nama  = trim($_POST['nama_obat'] ?? '');
    $sat   = trim($_POST['satuan'] ?? '');
    $stok  = isset($_POST['stok_sekarang']) ? (int)$_POST['stok_sekarang'] : null;
    $min   = (int)($_POST['stok_minimal'] ?? 10);
    $exp   = $_POST['exp_date'] ?? '';
    $ket   = trim($_POST['keterangan'] ?? '');
    $uid   = $_SESSION['user_id'] ?? 1;

    if ($id > 0 && $kat > 0 && !empty($nama) && !empty($kode) && !empty($sat) && !empty($exp)) {
        $q_lama = $conn->query("SELECT stok_sekarang FROM obat WHERE id = $id LIMIT 1");
        $stok_lama = ($q_lama && $r = $q_lama->fetch_assoc()) ? (int)$r['stok_sekarang'] : 0;

        if ($stok !== null) {
            $st = $conn->prepare("UPDATE obat SET kategori_id=?,kode_obat=?,nama_obat=?,satuan=?,stok_sekarang=?,stok_minimal=?,exp_date=?,keterangan=? WHERE id=?");
            $st->bind_param("isssiissi", $kat, $kode, $nama, $sat, $stok, $min, $exp, $ket, $id);
        } else {
            $st = $conn->prepare("UPDATE obat SET kategori_id=?,kode_obat=?,nama_obat=?,satuan=?,stok_minimal=?,exp_date=?,keterangan=? WHERE id=?");
            $st->bind_param("isssissi", $kat, $kode, $nama, $sat, $min, $exp, $ket, $id);
        }

        if ($st && $st->execute()) {
            if ($stok !== null && $stok !== $stok_lama) {
                $selisih = abs($stok - $stok_lama);
                $jenis_m = $stok > $stok_lama ? 'masuk' : 'keluar';
                $kt_m = "Penyesuaian stok saat edit data (sebelumnya $stok_lama, sekarang $stok)";
                $s2 = $conn->prepare("INSERT INTO obat_mutasi_stok (obat_id,jenis_mutasi,jumlah,keterangan,user_id) VALUES (?,?,?,?,?)");
                $s2->bind_param("isisi", $id, $jenis_m, $selisih, $kt_m, $uid);
                $s2->execute();
            }
            set_flash('success', "Data obat '$nama' berhasil diperbarui.");
        } else {
            set_flash('error', "Gagal memperbarui obat: " . ($conn->error ?: "Kode mungkin sudah ada."));
        }
    } else {
        set_flash('error', "Mohon lengkapi seluruh kolom formulir obat.");
    }
    header("Location: farmasi.php?tab=inventaris"); exit;
}

// ── Restock ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='restock_obat') {
    $oid  = (int)$_POST['obat_id'];
    $jml  = (int)$_POST['jumlah'];
    $ket  = trim($_POST['keterangan']??'Penerimaan pasokan');
    $uid  = $_SESSION['user_id'];
    if ($oid>0 && $jml>0) {
        $conn->begin_transaction();
        try {
            $conn->query("UPDATE obat SET stok_sekarang=stok_sekarang+$jml WHERE id=$oid");
            $jm='masuk';
            $stmt = $conn->prepare("INSERT INTO obat_mutasi_stok (obat_id,jenis_mutasi,jumlah,keterangan,user_id) VALUES (?,?,?,?,?)");
            $stmt->bind_param("isisi", $oid,$jm,$jml,$ket,$uid);
            $stmt->execute();
            $conn->commit();
            set_flash('success', "Stok berhasil ditambah (+$jml).");
        } catch (Throwable $e) {
            $conn->rollback();
            set_flash('error', "Gagal restock: " . $e->getMessage());
        }
    }
    header("Location: farmasi.php?tab=inventaris"); exit;
}

// ── Hapus obat ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='hapus_obat') {
    $oid = (int)($_POST['obat_id'] ?? 0);
    if ($oid > 0) {
        $res_cek = $conn->query("SELECT COUNT(*) c FROM resep_obat_detail rd 
                                 JOIN resep_obat r ON rd.resep_id=r.id 
                                 WHERE rd.obat_id=$oid AND r.status_resep IN ('menunggu_proses','diproses')");
        $cek = ($res_cek && $res_cek instanceof mysqli_result) ? (int)($res_cek->fetch_assoc()['c'] ?? 0) : 0;
        if ($cek > 0) {
            set_flash('error', "Obat tidak dapat dihapus karena masih tercatat dalam antrean resep aktif.");
        } else {
            $conn->begin_transaction();
            try {
                $conn->query("DELETE FROM obat_mutasi_stok WHERE obat_id = $oid");
                $conn->query("DELETE FROM resep_obat_detail WHERE obat_id = $oid");
                $del = $conn->query("DELETE FROM obat WHERE id = $oid");
                if (!$del) throw new Exception($conn->error ?: "Gagal menghapus data obat.");
                $conn->commit();
                set_flash('success', "Obat berhasil dihapus.");
            } catch (Throwable $e) {
                $conn->rollback();
                set_flash('error', "Gagal menghapus obat: " . $e->getMessage());
            }
        }
    }
    header("Location: farmasi.php?tab=inventaris"); exit;
}

// ── Ambil Data ───────────────────────────────────────────────
$res_resep = $conn->query(
    "SELECT r.*, k.no_antrean, k.keluhan_utama, k.tanggal_berobat,
            s.nama_lengkap, s.nis, s.kamar_asrama,
            u.nama_lengkap as nama_apoteker
     FROM resep_obat r
     JOIN kunjungan_sakit k ON r.kunjungan_id=k.id
     JOIN santri s ON k.santri_id=s.id
     LEFT JOIN users u ON r.petugas_farmasi_id=u.id
     ORDER BY FIELD(r.status_resep,'menunggu_proses','diproses','selesai'), r.id DESC"
);
$res_obat = $conn->query(
    "SELECT o.*, ok.nama_kategori FROM obat o
     LEFT JOIN obat_kategori ok ON o.kategori_id=ok.id
     ORDER BY (o.stok_sekarang<=o.stok_minimal) DESC, o.stok_sekarang ASC"
);
$res_kat    = $conn->query("SELECT * FROM obat_kategori ORDER BY nama_kategori ASC");
$res_mutasi = $conn->query(
    "SELECT m.*, o.nama_obat, o.satuan, u.nama_lengkap as nama_user
     FROM obat_mutasi_stok m
     JOIN obat o ON m.obat_id=o.id
     LEFT JOIN users u ON m.user_id=u.id
     ORDER BY m.id DESC LIMIT 20"
);
// Hitung statistik
$total_resep   = $conn->query("SELECT COUNT(*) c FROM resep_obat WHERE status_resep='menunggu_proses'")->fetch_assoc()['c'];
$diproses      = $conn->query("SELECT COUNT(*) c FROM resep_obat WHERE status_resep='diproses'")->fetch_assoc()['c'];
$stok_kritis   = $conn->query("SELECT COUNT(*) c FROM obat WHERE stok_sekarang<=stok_minimal")->fetch_assoc()['c'];
$hampir_exp    = $conn->query("SELECT COUNT(*) c FROM obat WHERE exp_date<=DATE_ADD(CURDATE(),INTERVAL 60 DAY)")->fetch_assoc()['c'];
?>

<div style="display:flex;flex-direction:column;gap:18px;max-width:1200px;width:100%;margin:0 auto;">

    <!-- Stat cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <?php
        $stats = [
            ['label' => 'Menunggu Diproses', 'value' => $total_resep, 'color' => '#D64545', 'border' => $total_resep > 0 ? 'border-red-200' : ''],
            ['label' => 'Sedang Disiapkan',  'value' => $diproses,    'color' => '#1d4ed8', 'border' => ''],
            ['label' => 'Stok Kritis',       'value' => $stok_kritis, 'color' => '#f97316', 'border' => $stok_kritis > 0 ? 'border-amber-200' : ''],
            ['label' => 'Hampir Expired',    'value' => $hampir_exp,  'color' => '#b45309', 'border' => $hampir_exp > 0 ? 'border-amber-200' : ''],
        ];
        foreach ($stats as $s):
        ?>
        <div class="card p-4 <?= $s['border']; ?>">
            <div class="text-xs text-gray-500 mb-1"><?= $s['label']; ?></div>
            <div class="text-2xl font-bold" style="color:<?= $s['color']; ?>"><?= $s['value']; ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Tab bar -->
    <div class="bg-white border border-[#d8e6de] rounded p-1.5 flex gap-1 no-print overflow-x-auto whitespace-nowrap">
        <a href="farmasi.php?tab=resep" class="px-4 py-2 rounded text-xs font-semibold transition shrink-0 <?= $active_tab==='resep' ? 'bg-[#16845B] text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">
            Antrean Resep <?php if ($total_resep>0): ?><span class="bg-red-500 text-white rounded px-1.5 py-0.5 text-[10px] ml-1"><?=$total_resep?></span><?php endif; ?>
        </a>
        <a href="farmasi.php?tab=inventaris" class="px-4 py-2 rounded text-xs font-semibold transition shrink-0 <?= $active_tab==='inventaris' ? 'bg-[#16845B] text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">
            Inventaris Obat <?php if ($stok_kritis>0): ?><span class="bg-amber-500 text-white rounded px-1.5 py-0.5 text-[10px] ml-1"><?=$stok_kritis?> kritis</span><?php endif; ?>
        </a>
        <a href="farmasi.php?tab=mutasi" class="px-4 py-2 rounded text-xs font-semibold transition shrink-0 <?= $active_tab==='mutasi' ? 'bg-[#16845B] text-white' : 'text-gray-600 hover:bg-gray-100'; ?>">
            Log Mutasi Stok
        </a>
    </div>

            <!-- ══════════ TAB 1: ANTREAN RESEP ══════════ -->
            <?php if ($active_tab === 'resep'): ?>
            <div class="card" style="overflow:hidden;">
                <div style="padding:16px 20px;border-bottom:1px solid #e8f0eb;display:flex;align-items:center;justify-content:space-between;">
                    <div>
                        <div style="font-weight:700;font-size:14px;color:#0B3D2E;">Antrean Resep Digital</div>
                        <div style="font-size:12px;color:#64756D;margin-top:2px;">Resep dari pemeriksaan dokter langsung masuk ke sini.</div>
                    </div>
                    <span style="font-size:11px;font-weight:600;padding:4px 12px;border-radius:999px;background:#e0f2fe;color:#0369a1;border:1px solid #bae6fd;">Atomic Transaction</span>
                </div>

                <div style="padding:16px 20px;display:flex;flex-direction:column;gap:12px;">
                    <?php if (!$res_resep || $res_resep->num_rows===0): ?>
                    <div style="text-align:center;padding:40px;color:#9ca3af;font-size:13px;">Belum ada antrean resep.</div>
                    <?php else: while ($r = $res_resep->fetch_assoc()):
                        $rid    = $r['id'];
                        $items  = $conn->query("SELECT rd.*,o.nama_obat,o.satuan,o.stok_sekarang FROM resep_obat_detail rd JOIN obat o ON rd.obat_id=o.id WHERE rd.resep_id=$rid");
                        $st     = $r['status_resep'];
                        $st_bg  = $st==='selesai'?'#f0fdf4':($st==='diproses'?'#eff6ff':'#fffbeb');
                        $st_bd  = $st==='selesai'?'#bbf7d0':($st==='diproses'?'#bfdbfe':'#fde68a');
                        $st_cl  = $st==='selesai'?'#15803d':($st==='diproses'?'#1d4ed8':'#92400e');
                        $st_lbl = $st==='selesai'?'Diserahkan':($st==='diproses'?'Sedang Disiapkan':'Menunggu');
                    ?>
                    <div class="border border-[#d8e6de] rounded-xl overflow-hidden <?= $st==='selesai'?'opacity-75':''; ?>">
                        <!-- Header resep -->
                        <div style="background:<?=$st_bg?>;border-bottom:1px solid <?=$st_bd?>;padding:12px 16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                            <div style="display:flex;align-items:center;gap:12px;">
                                <div style="width:36px;height:36px;background:#0B3D2E;border-radius:9px;display:flex;align-items:center;justify-content:center;font-family:monospace;font-size:11px;font-weight:700;color:#fff;flex-shrink:0;">R<?=$r['id']?></div>
                                <div>
                                    <div style="font-weight:700;font-size:13px;color:#0B3D2E;"><?=htmlspecialchars($r['nama_lengkap'])?></div>
                                    <div style="font-size:11px;color:#64756D;">NIS: <?=$r['nis']?> &bull; <?=htmlspecialchars($r['kamar_asrama'])?> &bull; <?=$r['no_antrean']?></div>
                                </div>
                            </div>
                            <span style="padding:4px 12px;border-radius:999px;font-size:11px;font-weight:700;background:<?=$st_bg?>;color:<?=$st_cl?>;border:1px solid <?=$st_bd?>;"><?=$st_lbl?></span>
                        </div>

                        <!-- Item obat -->
                        <div style="padding:14px 16px;">
                            <div style="font-size:10px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.06em;margin-bottom:8px;">Item Obat & Dosis</div>
                            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:8px;">
                                <?php while ($it=$items->fetch_assoc()):
                                    $stok_ok = $it['stok_sekarang'] >= $it['jumlah'];
                                ?>
                                <div style="padding:10px 12px;background:<?=$stok_ok?'#f8faf9':'#fef2f2'?>;border:1px solid <?=$stok_ok?'#d8e6de':'#fecaca'?>;border-radius:9px;display:flex;align-items:center;justify-content:space-between;gap:8px;">
                                    <div>
                                        <div style="font-weight:600;font-size:12px;color:#0B3D2E;"><?=htmlspecialchars($it['nama_obat'])?></div>
                                        <div style="font-size:11px;color:#16845B;margin-top:2px;"><?=htmlspecialchars($it['dosis_instruksi'])?></div>
                                    </div>
                                    <div style="text-align:right;flex-shrink:0;">
                                        <div style="font-weight:700;font-size:13px;color:#0B3D2E;"><?=$it['jumlah']?> <?=$it['satuan']?></div>
                                        <div style="font-size:10px;color:<?=$stok_ok?'#64756D':'#D64545'?>;font-weight:600;">Sisa: <?=$it['stok_sekarang']?></div>
                                    </div>
                                </div>
                                <?php endwhile; ?>
                            </div>
                            <?php if (!empty($r['catatan_resep'])): ?>
                            <div class="mt-2.5 text-[11px] text-[#64756D] italic">Catatan: "<?=htmlspecialchars($r['catatan_resep'])?>"</div>
                            <?php endif; ?>
                        </div>

                        <!-- Aksi -->
                        <?php if ($st !== 'selesai'): ?>
                        <div class="px-4 py-3 border-t border-[#DCE7E0] bg-[#f8faf9] flex items-center justify-between flex-wrap gap-2">
                            <div class="text-[11px] text-[#64756D]">Verifikasi stok fisik sebelum penyerahan.</div>
                            <div class="flex gap-2">
                                <?php if ($st==='menunggu_proses'): ?>
                                <a href="farmasi.php?proses_resep_id=<?=$r['id']?>" class="px-3.5 py-1.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white text-xs font-semibold inline-flex items-center gap-1.5 transition">
                                    <i data-lucide="settings" style="width:13px;height:13px;"></i> Siapkan
                                </a>
                                <?php endif; ?>
                                <button onclick="serahkan(<?=$r['id']?>, '<?=htmlspecialchars(addslashes($r['nama_lengkap']))?>')"
                                        class="btn-green" style="font-size:12px;padding:7px 14px;">
                                    <i data-lucide="check" style="width:13px;height:13px;"></i> Serahkan ke Pasien
                                </button>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="px-4 py-2.5 border-t border-emerald-200 text-[11px] text-emerald-700 bg-emerald-50">
                            Diserahkan oleh <?=htmlspecialchars($r['nama_apoteker']??'Apoteker')?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endwhile; endif; ?>
                </div>
            </div>

            <!-- ══════════ TAB 2: INVENTARIS ══════════ -->
            <?php elseif ($active_tab === 'inventaris'): ?>
            <div class="card" style="overflow:hidden;">
                <div style="padding:16px 20px;border-bottom:1px solid #e8f0eb;display:flex;align-items:center;justify-content:space-between;">
                    <div>
                        <div style="font-weight:700;font-size:14px;color:#0B3D2E;">Inventaris Stok Obat</div>
                        <div style="font-size:12px;color:#64756D;margin-top:2px;">Merah = stok kritis. Kuning = mendekati expired.</div>
                    </div>
                    <button onclick="document.getElementById('modalTambah').style.display='flex'" class="btn btn-green" style="font-size:12px;padding:7px 14px;" id="btn-tambah-obat">
                        <i data-lucide="plus" style="width:13px;height:13px;"></i> Tambah Obat
                    </button>
                </div>
                <div style="overflow-x:auto;">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th>Kode &amp; Nama</th>
                                <th>Kategori</th>
                                <th>Satuan</th>
                                <th class="text-center">Stok</th>
                                <th class="text-center">Min</th>
                                <th>Expired</th>
                                <th class="text-right no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($res_obat) while ($ob=$res_obat->fetch_assoc()):
                                $kritis = $ob['stok_sekarang'] <= $ob['stok_minimal'];
                                $exp_ts = !empty($ob['exp_date']) ? strtotime($ob['exp_date']) : false;
                                $exp60  = $exp_ts !== false && $exp_ts <= strtotime('+60 days');
                            ?>
                            <tr class="<?= $kritis ? 'bg-red-50/40' : ''; ?>">
                                <td>
                                    <div class="font-semibold text-[13px] text-[#0B3D2E]"><?=htmlspecialchars($ob['nama_obat'])?></div>
                                    <div class="font-mono text-[10px] text-[#64756D]"><?=htmlspecialchars($ob['kode_obat'])?></div>
                                    <?php if (!empty($ob['keterangan'])): ?>
                                    <div class="mt-1 px-2 py-0.5 rounded bg-amber-50 border border-amber-200 text-[10px] text-amber-800 max-w-[260px]">
                                        <strong>Catatan Apoteker:</strong> <?=htmlspecialchars($ob['keterangan'])?>
                                    </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-xs text-[#64756D]"><?=htmlspecialchars($ob['nama_kategori']??'-')?></td>
                                <td class="text-xs"><?=htmlspecialchars($ob['satuan'])?></td>
                                <td class="text-center">
                                    <span class="px-2.5 py-0.5 rounded text-xs font-bold border <?= $kritis ? 'bg-red-50 text-[#D64545] border-red-200' : 'bg-emerald-50 text-[#16845B] border-emerald-200'; ?>"><?=(int)$ob['stok_sekarang']?></span>
                                </td>
                                <td class="text-center text-xs font-semibold text-[#64756D]"><?=(int)$ob['stok_minimal']?></td>
                                <td>
                                    <div class="text-xs font-semibold <?= $exp60 ? 'text-[#D64545]' : 'text-[#182923]'; ?>"><?=$exp_ts ? date('d/m/Y',$exp_ts) : '-'?></div>
                                    <?php if ($exp60): ?><div class="text-[10px] text-[#D64545] font-semibold">Mendekati ED</div><?php endif; ?>
                                </td>
                                <td class="text-right no-print">
                                    <div class="inline-flex gap-1.5 items-center">
                                        <button type="button" 
                                                data-id="<?=(int)$ob['id']?>" 
                                                data-nama="<?=htmlspecialchars($ob['nama_obat'], ENT_QUOTES, 'UTF-8')?>" 
                                                data-satuan="<?=htmlspecialchars($ob['satuan'], ENT_QUOTES, 'UTF-8')?>" 
                                                onclick="bukaRestock(this.dataset.id, this.dataset.nama, this.dataset.satuan)"
                                                class="px-2.5 py-1 rounded-lg bg-[#0B3D2E] hover:bg-[#16845B] text-white text-[11px] font-semibold transition">
                                            + Restock
                                        </button>
                                        <button type="button" 
                                                data-obat='<?=htmlspecialchars(json_encode($ob, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8')?>' 
                                                onclick="bukaEditObat(JSON.parse(this.dataset.obat))"
                                                class="px-2.5 py-1 rounded-lg bg-emerald-50 text-[#16845B] border border-emerald-200 hover:bg-emerald-100 text-[11px] font-semibold transition">
                                            Edit
                                        </button>
                                        <button type="button" 
                                                data-id="<?=(int)$ob['id']?>" 
                                                data-nama="<?=htmlspecialchars($ob['nama_obat'], ENT_QUOTES, 'UTF-8')?>" 
                                                onclick="hapusObat(this.dataset.id, this.dataset.nama)"
                                                class="px-2.5 py-1 rounded-lg bg-red-50 text-[#D64545] border border-red-200 hover:bg-red-100 text-[11px] font-semibold transition">
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ══════════ TAB 3: LOG MUTASI ══════════ -->
            <?php elseif ($active_tab === 'mutasi'): ?>
            <div class="card" style="overflow:hidden;">
                <div style="padding:16px 20px;border-bottom:1px solid #e8f0eb;">
                    <div style="font-weight:700;font-size:14px;color:#0B3D2E;">Audit Trail Mutasi Stok</div>
                    <div style="font-size:12px;color:#64756D;margin-top:2px;">Riwayat semua perubahan stok masuk & keluar (20 terkini).</div>
                </div>
                <div style="overflow-x:auto;">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Nama Obat</th>
                                <th class="text-center">Jenis</th>
                                <th class="text-center">Jumlah</th>
                                <th>Keterangan</th>
                                <th class="text-right">Petugas</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$res_mutasi || $res_mutasi->num_rows===0): ?>
                            <tr><td colspan="6" class="py-8 text-center text-[#64756D] text-xs">Belum ada data mutasi.</td></tr>
                            <?php else: while ($m=$res_mutasi->fetch_assoc()):
                                $masuk = $m['jenis_mutasi']==='masuk';
                            ?>
                            <tr>
                                <td class="text-xs font-mono text-[#64756D]"><?=tgl_indo($m['created_at'],true)?></td>
                                <td class="text-[13px] font-semibold text-[#0B3D2E]"><?=htmlspecialchars($m['nama_obat'])?></td>
                                <td class="text-center">
                                    <span class="px-2.5 py-0.5 rounded text-[10px] font-bold uppercase border <?= $masuk ? 'bg-emerald-50 text-[#16845B] border-emerald-200' : 'bg-red-50 text-[#D64545] border-red-200'; ?>"><?=$m['jenis_mutasi']?></span>
                                </td>
                                <td class="text-center text-[13px] font-bold <?= $masuk ? 'text-[#16845B]' : 'text-[#D64545]'; ?>">
                                    <?=$masuk?'+':'-'?><?=$m['jumlah']?> <?=htmlspecialchars($m['satuan'])?>
                                </td>
                                <td class="text-xs text-[#64756D]"><?=htmlspecialchars($m['keterangan'])?></td>
                                <td class="text-xs text-right text-[#182923]"><?=htmlspecialchars($m['nama_user']??'Sistem')?></td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        </div><!-- /container -->

    <!-- ── MODAL TAMBAH OBAT ─────────────────────────────────── -->
    <div id="modalTambah" style="display:none;position:fixed;inset:0;z-index:50;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:16px;">
        <div class="card pk-modal-anim" style="max-width:520px;width:100%;padding:clamp(14px,4vw,24px);max-height:90vh;overflow-y:auto;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #d8e6de;">
                <div style="font-weight:700;font-size:14px;color:#0B3D2E;">Tambah Obat Baru</div>
                <button onclick="document.getElementById('modalTambah').style.display='none'" style="background:none;border:none;cursor:pointer;font-size:20px;color:#9ca3af;">&times;</button>
            </div>
            <form method="POST" action="farmasi.php" style="display:flex;flex-direction:column;gap:14px;">
                <input type="hidden" name="action" value="tambah_obat">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Kode Obat</label>
                        <input type="text" name="kode_obat" required placeholder="OBT-011" class="input-field">
                    </div>
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Kategori</label>
                        <select name="kategori_id" required class="input-field">
                            <?php
                            // Reset pointer kategori
                            if ($res_kat) {
                                $res_kat->data_seek(0);
                                while ($kat=$res_kat->fetch_assoc()):
                            ?>
                            <option value="<?=$kat['id']?>"><?=htmlspecialchars($kat['nama_kategori'])?></option>
                            <?php endwhile; } ?>
                        </select>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Nama Lengkap Obat & Dosis</label>
                    <input type="text" name="nama_obat" required placeholder="Contoh: Amoxicillin 500mg Kapsul" class="input-field">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Satuan</label>
                        <input type="text" name="satuan" required placeholder="Tablet" class="input-field">
                    </div>
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Stok Awal</label>
                        <input type="number" name="stok_sekarang" required value="50" min="0" class="input-field">
                    </div>
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Stok Min</label>
                        <input type="number" name="stok_minimal" required value="10" min="1" class="input-field">
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Tanggal Expired</label>
                    <input type="date" name="exp_date" required value="<?=date('Y-m-d',strtotime('+1 year'))?>" class="input-field">
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Keterangan / Indikasi</label>
                    <input type="text" name="keterangan" placeholder="Kegunaan umum obat..." class="input-field">
                </div>
                <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:4px;">
                    <button type="button" onclick="document.getElementById('modalTambah').style.display='none'" class="btn btn-outline">Batal</button>
                    <button type="submit" class="btn btn-green">Simpan Obat</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ── MODAL RESTOCK ─────────────────────────────────────── -->
    <div id="modalRestock" style="display:none;position:fixed;inset:0;z-index:50;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:16px;">
        <div class="card pk-modal-anim" style="max-width:400px;width:100%;padding:clamp(14px,4vw,24px);max-height:90vh;overflow-y:auto;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #d8e6de;">
                <div style="font-weight:700;font-size:14px;color:#0B3D2E;">Restock Pasokan Obat</div>
                <button onclick="document.getElementById('modalRestock').style.display='none'" style="background:none;border:none;cursor:pointer;font-size:20px;color:#9ca3af;">&times;</button>
            </div>
            <form method="POST" action="farmasi.php" style="display:flex;flex-direction:column;gap:14px;">
                <input type="hidden" name="action" value="restock_obat">
                <input type="hidden" name="obat_id" id="rs_id">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Nama Obat</label>
                    <input type="text" id="rs_nama" readonly class="input-field" style="background:#f0f4f2;cursor:not-allowed;">
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Jumlah Tambahan</label>
                    <div style="display:flex;align-items:center;gap:10px;">
                        <input type="number" name="jumlah" required value="20" min="1" class="input-field" style="flex:1;">
                        <span id="rs_sat" style="font-size:12px;font-weight:600;color:#64756D;white-space:nowrap;"></span>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Keterangan Sumber</label>
                    <input type="text" name="keterangan" value="Pengadaan rutin logistik poskestren" class="input-field">
                </div>
                <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:4px;">
                    <button type="button" onclick="document.getElementById('modalRestock').style.display='none'" class="btn btn-outline">Batal</button>
                    <button type="submit" class="btn btn-green">Tambah Stok</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ── MODAL EDIT OBAT ───────────────────────────────────── -->
    <div id="modalEdit" style="display:none;position:fixed;inset:0;z-index:50;background:rgba(0,0,0,.5);align-items:center;justify-content:center;padding:16px;">
        <div class="card pk-modal-anim" style="max-width:520px;width:100%;padding:clamp(14px,4vw,24px);max-height:90vh;overflow-y:auto;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #d8e6de;">
                <div style="font-weight:700;font-size:14px;color:#0B3D2E;">Edit Data Obat</div>
                <button type="button" onclick="document.getElementById('modalEdit').style.display='none'" style="background:none;border:none;cursor:pointer;font-size:20px;color:#9ca3af;">&times;</button>
            </div>
            <form method="POST" action="farmasi.php" style="display:flex;flex-direction:column;gap:14px;">
                <input type="hidden" name="action" value="edit_obat">
                <input type="hidden" name="obat_id" id="edit_id">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Kode Obat</label>
                        <input type="text" name="kode_obat" id="edit_kode" required class="input-field">
                    </div>
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Kategori</label>
                        <select name="kategori_id" id="edit_kat" required class="input-field">
                            <?php
                            if ($res_kat) {
                                $res_kat->data_seek(0);
                                while ($kat=$res_kat->fetch_assoc()):
                            ?>
                            <option value="<?=$kat['id']?>"><?=htmlspecialchars($kat['nama_kategori'])?></option>
                            <?php endwhile; } ?>
                        </select>
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Nama Obat</label>
                    <input type="text" name="nama_obat" id="edit_nama" required class="input-field">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Satuan</label>
                        <input type="text" name="satuan" id="edit_sat" required class="input-field">
                    </div>
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Stok Fisik</label>
                        <input type="number" name="stok_sekarang" id="edit_stok" required min="0" class="input-field">
                    </div>
                    <div>
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Stok Min</label>
                        <input type="number" name="stok_minimal" id="edit_min" required min="1" class="input-field">
                    </div>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Tanggal Expired</label>
                    <input type="date" name="exp_date" id="edit_exp" required class="input-field">
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:5px;">Keterangan / Indikasi</label>
                    <input type="text" name="keterangan" id="edit_ket" class="input-field">
                </div>
                <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:4px;">
                    <button type="button" onclick="document.getElementById('modalEdit').style.display='none'" class="btn btn-outline">Batal</button>
                    <button type="submit" class="btn btn-green">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Form Hapus Obat Tersembunyi -->
    <form id="formHapusObat" method="POST" action="farmasi.php" style="display:none;">
        <input type="hidden" name="action" value="hapus_obat">
        <input type="hidden" name="obat_id" id="hapus_id">
    </form>

    <script>
        function serahkan(id, nama) {
            if (confirm('Serahkan obat kepada ' + nama + ' dan potong stok inventaris?')) {
                window.location = 'farmasi.php?serahkan_resep_id=' + id;
            }
        }

        function bukaRestock(id, nama, sat) {
            document.getElementById('rs_id').value   = id;
            document.getElementById('rs_nama').value = nama;
            document.getElementById('rs_sat').textContent = sat;
            document.getElementById('modalRestock').style.display = 'flex';
        }

        function bukaEditObat(ob) {
            document.getElementById('edit_id').value   = ob.id;
            document.getElementById('edit_kode').value = ob.kode_obat;
            document.getElementById('edit_nama').value = ob.nama_obat;
            document.getElementById('edit_kat').value  = ob.kategori_id;
            document.getElementById('edit_sat').value  = ob.satuan;
            document.getElementById('edit_stok').value = ob.stok_sekarang || 0;
            document.getElementById('edit_min').value  = ob.stok_minimal;
            document.getElementById('edit_exp').value  = ob.exp_date;
            document.getElementById('edit_ket').value  = ob.keterangan || '';
            document.getElementById('modalEdit').style.display = 'flex';
        }

        function hapusObat(id, nama) {
            if (confirm("Apakah Anda yakin ingin menghapus obat '" + nama + "' dari inventaris?")) {
                document.getElementById('hapus_id').value = id;
                document.getElementById('formHapusObat').submit();
            }
        }

        // Tutup modal klik backdrop
        ['modalTambah','modalRestock','modalEdit'].forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('click', function(e) {
                    if (e.target === this) this.style.display = 'none';
                });
            }
        });
    </script>

<?php require_once 'footer.php'; ?>
