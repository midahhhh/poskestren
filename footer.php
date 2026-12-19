        </main>

        <?php $footer_lic = function_exists('get_active_license') && isset($conn) ? get_active_license($conn) : null; ?>
        <footer class="p-3 sm:px-6 sm:py-3.5 border-t border-[#d8e6de] bg-white text-xs text-[#64756D] flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left mt-auto">
            <span>Poskestren Al-Bahjah Bogor &mdash; SPK Triase SAW</span>
            <span class="flex items-center gap-2 flex-wrap justify-center">
                <?php if ($footer_lic): ?>
                    <a href="lisensi.php" class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-[#F5F8F6] border border-[#DCE7E0] text-[#0B3D2E] font-mono text-[11px] hover:border-[#16845B] transition">
                        Lisensi: <?= htmlspecialchars($footer_lic['license_key']); ?>
                    </a>
                <?php endif; ?>
                <span>&copy; <?= date('Y'); ?> Al-Bahjah Health System</span>
            </span>
        </footer>
    </div>

    <script>
        function konfirmasiHapus(pesan, url) {
            if (confirm(pesan || "Apakah Anda yakin ingin menghapus data ini?")) {
                window.location.href = url;
            }
        }
    </script>
<?php if (ob_get_level() > 0) ob_end_flush(); ?>
</body>
</html>
