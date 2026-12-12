<?php
// motion_head.php - Sistem Micro-Interaction & Animasi Ringan Poskestren Al-Bahjah Bogor
// Prinsip: Cepat (160–320ms), halus, aksesibel, bebas efek berlebihan, dan nonaktif saat cetak.
if (defined('PK_MOTION_LOADED')) {
    return;
}
define('PK_MOTION_LOADED', true);
?>
<style id="pk-motion-styles">
    html {
        scroll-behavior: smooth;
    }

    /* Bar progres navigasi tipis di tepi atas layar */
    #pk-nav-progress {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        height: 2px;
        background: linear-gradient(90deg, #16845B 0%, #22c55e 60%, #0B3D2E 100%);
        transform: scaleX(0);
        transform-origin: left center;
        opacity: 0;
        z-index: 9999;
        pointer-events: none;
        transition: transform 0.35s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.2s ease;
    }
    #pk-nav-progress.is-loading {
        opacity: 1;
        transform: scaleX(0.78);
    }
    #pk-nav-progress.is-done {
        opacity: 0;
        transform: scaleX(1);
    }

    /* Animasi masuk ringkas tanpa meninggalkan transform aktif setelah selesai */
    @keyframes pkFadeUp {
        from {
            opacity: 0;
            transform: translateY(8px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes pkModalPop {
        from {
            opacity: 0;
            transform: translateY(6px) scale(0.98);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    /* Stagger halus untuk blok konten utama halaman */
    main > *:not(.fixed):not(.no-motion),
    .pk-auth-card {
        animation: pkFadeUp 0.30s cubic-bezier(0.22, 1, 0.36, 1) backwards;
    }
    main > *:not(.fixed):nth-child(1) { animation-delay: 0ms; }
    main > *:not(.fixed):nth-child(2) { animation-delay: 40ms; }
    main > *:not(.fixed):nth-child(3) { animation-delay: 80ms; }
    main > *:not(.fixed):nth-child(4) { animation-delay: 120ms; }
    main > *:not(.fixed):nth-child(5) { animation-delay: 150ms; }
    main > *:not(.fixed):nth-child(n+6) { animation-delay: 180ms; }

    /* Reveal saat scroll untuk halaman publik/panjang (hanya elemen di bawah viewport awal) */
    .pk-scroll-wait {
        opacity: 0;
        transform: translateY(12px);
        transition: opacity 0.38s cubic-bezier(0.22, 1, 0.36, 1), transform 0.38s cubic-bezier(0.22, 1, 0.36, 1);
    }
    .pk-scroll-wait.is-visible {
        opacity: 1;
        transform: translateY(0);
    }

    /* Elevasi halus khusus kartu kecil/KPI atau kartu tautan (bukan tabel/form besar) */
    a.card,
    a.card-panel,
    .grid > .card:not(:has(table)):not(:has(form)):not(:has(canvas)),
    .grid > .card-panel:not(:has(table)):not(:has(form)):not(:has(canvas)),
    .pk-hover-card {
        transition: transform 0.2s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
    }
    a.card:hover,
    a.card-panel:hover,
    .grid > .card:not(:has(table)):not(:has(form)):not(:has(canvas)):hover,
    .grid > .card-panel:not(:has(table)):not(:has(form)):not(:has(canvas)):hover,
    .pk-hover-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px -10px rgba(11, 61, 46, 0.16);
        border-color: #b7d3c4;
    }

    /* Responsivitas tombol taktil (tekan halus) */
    .btn-green,
    .btn-green-sm,
    .btn-outline,
    .btn-primary,
    button[type="submit"] {
        transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease, box-shadow 0.16s ease, transform 0.12s ease;
    }
    .btn-green:active,
    .btn-green-sm:active,
    .btn-outline:active,
    .btn-primary:active,
    button[type="submit"]:active {
        transform: scale(0.985);
    }

    /* Transisi tautan sidebar yang rapi */
    .nav-link {
        transition: background-color 0.16s ease, color 0.16s ease, transform 0.16s ease;
    }
    .nav-link:not(.active):hover {
        transform: translateX(2px);
    }

    /* Transisi baris tabel & input form */
    tbody tr {
        transition: background-color 0.14s ease;
    }
    input, select, textarea {
        transition: border-color 0.16s ease, box-shadow 0.16s ease, background-color 0.16s ease;
    }

    /* Animasi muncul untuk dialog modal */
    .pk-modal-anim {
        animation: pkModalPop 0.20s cubic-bezier(0.22, 1, 0.36, 1) backwards;
    }

    /* Hormati preferensi aksesibilitas & mode cetak */
    @media (prefers-reduced-motion: reduce) {
        html { scroll-behavior: auto; }
        *, *::before, *::after {
            animation-duration: 0.01ms !important;
            animation-iteration-count: 1 !important;
            transition-duration: 0.01ms !important;
        }
        .pk-scroll-wait {
            opacity: 1 !important;
            transform: none !important;
        }
    }
    @media print {
        #pk-nav-progress { display: none !important; }
        *, *::before, *::after {
            animation: none !important;
            transition: none !important;
        }
        .pk-scroll-wait {
            opacity: 1 !important;
            transform: none !important;
        }
    }
</style>

<script id="pk-motion-script">
(function () {
    if (window.__pkMotionInit) return;
    window.__pkMotionInit = true;

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function initProgressBar() {
        if (!document.body || document.getElementById('pk-nav-progress')) return;
        const bar = document.createElement('div');
        bar.id = 'pk-nav-progress';
        bar.setAttribute('aria-hidden', 'true');
        document.body.appendChild(bar);

        document.addEventListener('click', function (e) {
            const link = e.target.closest('a[href]');
            if (!link) return;
            const href = link.getAttribute('href') || '';
            if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.hasAttribute('download') || link.target === '_blank' || e.ctrlKey || e.metaKey || e.shiftKey) {
                return;
            }
            if (href.indexOf('export=') !== -1) return;
            bar.classList.remove('is-done');
            bar.classList.add('is-loading');
        });

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (form && form.target !== '_blank') {
                bar.classList.remove('is-done');
                bar.classList.add('is-loading');
            }
        });

        window.addEventListener('pageshow', function () {
            bar.classList.remove('is-loading', 'is-done');
        });
    }

    function initAuthCardMotion() {
        // Deteksi kartu autentikasi pada halaman standalone (login, register, reset password, install)
        const path = (window.location.pathname || '').toLowerCase();
        if (/(login|register_wali|lupa_password|reset_password|portal_santri|portal_wali|install)/.test(path)) {
            const firstBox = document.querySelector('body > div');
            if (firstBox && !firstBox.classList.contains('pk-auth-card')) {
                firstBox.classList.add('pk-auth-card');
            }
        }
    }

    function initScrollReveal() {
        if (prefersReduced || !('IntersectionObserver' in window)) return;
        // Targetkan section di halaman publik/portal atau card di bawah viewport awal
        const targets = document.querySelectorAll('body > section, main > section, main > div.card, main > div.card-panel');
        if (!targets.length) return;

        const viewH = window.innerHeight || document.documentElement.clientHeight;
        const toObserve = [];
        targets.forEach(function (el) {
            if (el.closest('.formal-sheet') || el.classList.contains('fixed')) return;
            const rect = el.getBoundingClientRect();
            if (rect.top > viewH + 30) {
                el.classList.add('pk-scroll-wait');
                toObserve.push(el);
            }
        });

        if (!toObserve.length) return;

        const observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.06, rootMargin: '0px 0px -24px 0px' });

        toObserve.forEach(function (el) {
            observer.observe(el);
        });
    }

    function initModalMotion() {
        if (prefersReduced || !('MutationObserver' in window) || !document.body) return;
        const modals = document.querySelectorAll('[id^="modal-"], [id$="Modal"], [id^="modal"]');
        modals.forEach(function (modal) {
            const obs = new MutationObserver(function (mutations) {
                mutations.forEach(function (m) {
                    if (m.attributeName === 'class' && !modal.classList.contains('hidden')) {
                        const panel = modal.firstElementChild;
                        if (panel) {
                            panel.classList.remove('pk-modal-anim');
                            void panel.offsetWidth;
                            panel.classList.add('pk-modal-anim');
                        }
                    }
                });
            });
            obs.observe(modal, { attributes: true, attributeFilter: ['class'] });
        });
    }

    function initStatCountUp() {
        if (prefersReduced) return;
        // Animasi hitungan singkat (360ms) hanya untuk angka metrik KPI integer
        const candidates = document.querySelectorAll('.card .text-2xl, .card-panel .text-2xl, .card .text-xl.mono-num, .card-panel .text-xl.mono-num');
        candidates.forEach(function (el) {
            if (el.closest('.formal-sheet') || el.closest('table')) return;
            const raw = (el.textContent || '').trim();
            if (!/^\d{1,4}$/.test(raw)) return;
            const target = parseInt(raw, 10);
            if (isNaN(target) || target < 2 || target > 9999) return;

            const duration = 360;
            const start = performance.now();
            el.textContent = '0';

            function tick(now) {
                const p = Math.min((now - start) / duration, 1);
                const eased = 1 - Math.pow(1 - p, 3);
                el.textContent = String(Math.round(target * eased));
                if (p < 1) {
                    requestAnimationFrame(tick);
                } else {
                    el.textContent = raw;
                }
            }
            requestAnimationFrame(tick);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initProgressBar();
        initAuthCardMotion();
        initScrollReveal();
        initModalMotion();
        initStatCountUp();
    });
})();
</script>
