<?php
// motion_head.php - Sistem Micro-Interaction, Favicon & Tema Terang/Gelap Poskestren Al-Bahjah Bogor
// Prinsip: Cepat (160–320ms), halus, aksesibel, bebas AI slop, dan nonaktif saat cetak.
if (defined('PK_MOTION_LOADED')) {
    return;
}
define('PK_MOTION_LOADED', true);
?>
<link rel="icon" type="image/png" href="assets/img/logo-albahjah-bogor.png">
<script id="pk-theme-early">
(function () {
    try {
        var saved = localStorage.getItem('pk_theme');
        var theme = (saved === 'dark' || saved === 'light') ? saved : 'light';
        document.documentElement.setAttribute('data-theme', theme);
        document.documentElement.style.colorScheme = theme;
    } catch (e) {
        document.documentElement.setAttribute('data-theme', 'light');
    }
})();
</script>
<style id="pk-motion-styles">
    html {
        scroll-behavior: smooth;
    }

    /* Lencana logo resmi Al-Bahjah tetap bersih di mode terang, gelap, maupun sidebar hijau */
    .pk-logo-badge {
        background-color: #ffffff !important;
        border: 1px solid #d8e6de;
        overflow: hidden;
        flex-shrink: 0;
    }
    .pk-logo-badge img {
        display: block;
        width: 100%;
        height: 100%;
        object-fit: contain;
    }

    /* Topbar & komponen header.php yang terintegrasi tema */
    .pk-topbar {
        background-color: #ffffff;
        border-bottom: 1px solid #d8e6de;
    }
    .pk-topbar-title {
        color: #0B3D2E;
    }
    .pk-topbar-desc {
        color: #64756D;
    }
    .pk-role-pill {
        border: 1px solid #d1ddd7;
        background-color: #f8faf9;
        color: #182923;
    }
    .pk-flash-success {
        background-color: #f0fdf4;
        border: 1px solid #d8e6de;
        color: #15803d;
    }
    .pk-flash-error {
        background-color: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
    }

    /* Tombol pengalih tema ringkas & non-dekoratif */
    .pk-theme-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        height: 32px;
        padding: 0 10px;
        border-radius: 8px;
        border: 1px solid #d1ddd7;
        background-color: #ffffff;
        color: #182923;
        font-size: 12px;
        font-weight: 600;
        line-height: 1;
        cursor: pointer;
        transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease;
        white-space: nowrap;
    }
    .pk-theme-btn:hover {
        background-color: #f0f4f2;
        border-color: #b7d3c4;
    }
    .pk-theme-btn svg {
        width: 14px;
        height: 14px;
        flex-shrink: 0;
    }
    .pk-theme-btn--on-dark {
        background-color: rgba(255, 255, 255, 0.1);
        border-color: rgba(255, 255, 255, 0.18);
        color: #ffffff;
    }
    .pk-theme-btn--on-dark:hover {
        background-color: rgba(255, 255, 255, 0.18);
        border-color: rgba(255, 255, 255, 0.28);
    }
    .pk-theme-btn--corner {
        position: fixed;
        top: 14px;
        right: 14px;
        z-index: 60;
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

    /* Transisi perpindahan halaman ala Slide PowerPoint (Push / Cross-Fade) */
    @view-transition {
        navigation: auto;
    }
    ::view-transition-old(root) {
        animation: pkSlideOutLeft 0.22s cubic-bezier(0.4, 0, 1, 1) both;
    }
    ::view-transition-new(root) {
        animation: pkSlideInRight 0.28s cubic-bezier(0.16, 1, 0.3, 1) both;
    }

    @keyframes pkSlideOutLeft {
        from { opacity: 1; transform: translateX(0); }
        to   { opacity: 0.25; transform: translateX(-18px); }
    }
    @keyframes pkSlideInRight {
        from { opacity: 0.2; transform: translateX(22px); }
        to   { opacity: 1; transform: translateX(0); }
    }

    /* Animasi masuk ringkas ala Slide Push / Fly-In PowerPoint */
    @keyframes pkFadeUp {
        from {
            opacity: 0;
            transform: translateY(14px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes pkSlideDown {
        from {
            opacity: 0;
            transform: translateY(-10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes pkModalPop {
        from {
            opacity: 0;
            transform: translateY(10px) scale(0.96);
        }
        to {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
    }

    @keyframes pkRowFade {
        from {
            opacity: 0;
            transform: translateX(-8px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }

    /* Wipe-in horizontal untuk grafik batang / progress bar */
    @keyframes pkBarWipe {
        from {
            transform: scaleX(0);
        }
        to {
            transform: scaleX(1);
        }
    }
    .pk-bar-wipe {
        transform-origin: left center;
        animation: pkBarWipe 0.55s cubic-bezier(0.16, 1, 0.3, 1) backwards;
    }

    /* Transisi halus saat bertukar tema Terang <-> Gelap */
    html.pk-theme-transition body,
    html.pk-theme-transition header,
    html.pk-theme-transition aside,
    html.pk-theme-transition section,
    html.pk-theme-transition .card,
    html.pk-theme-transition .card-custom,
    html.pk-theme-transition .card-panel,
    html.pk-theme-transition .pk-topbar,
    html.pk-theme-transition .pk-theme-btn {
        transition: background-color 0.22s ease, color 0.18s ease, border-color 0.22s ease !important;
    }

    /* Stagger halus untuk blok konten utama & halaman publik/auth */
    main > *:not(.fixed):not(.no-motion):not(.pk-scroll-wait),
    body > section:first-of-type .grid > div,
    .pk-auth-card {
        animation: pkFadeUp 0.28s cubic-bezier(0.22, 1, 0.36, 1) backwards;
    }
    main > *:not(.fixed):nth-child(1),
    body > section:first-of-type .grid > div:nth-child(1) { animation-delay: 0ms; }
    main > *:not(.fixed):nth-child(2),
    body > section:first-of-type .grid > div:nth-child(2) { animation-delay: 40ms; }
    main > *:not(.fixed):nth-child(3) { animation-delay: 80ms; }
    main > *:not(.fixed):nth-child(4) { animation-delay: 115ms; }
    main > *:not(.fixed):nth-child(5) { animation-delay: 145ms; }
    main > *:not(.fixed):nth-child(n+6) { animation-delay: 170ms; }

    /* Kartu KPI / grid ringkas masuk bertahap (maks 150ms agar tetap responsif) */
    .grid > .card:not(.pk-scroll-wait),
    .grid > .card-custom:not(.pk-scroll-wait),
    .grid > .card-panel:not(.pk-scroll-wait) {
        animation: pkFadeUp 0.26s cubic-bezier(0.22, 1, 0.36, 1) backwards;
    }
    .grid > .card:nth-child(1), .grid > .card-custom:nth-child(1), .grid > .card-panel:nth-child(1) { animation-delay: 0ms; }
    .grid > .card:nth-child(2), .grid > .card-custom:nth-child(2), .grid > .card-panel:nth-child(2) { animation-delay: 25ms; }
    .grid > .card:nth-child(3), .grid > .card-custom:nth-child(3), .grid > .card-panel:nth-child(3) { animation-delay: 50ms; }
    .grid > .card:nth-child(4), .grid > .card-custom:nth-child(4), .grid > .card-panel:nth-child(4) { animation-delay: 75ms; }
    .grid > .card:nth-child(5), .grid > .card-custom:nth-child(5), .grid > .card-panel:nth-child(5) { animation-delay: 100ms; }
    .grid > .card:nth-child(6), .grid > .card-custom:nth-child(6), .grid > .card-panel:nth-child(6) { animation-delay: 120ms; }
    .grid > .card:nth-child(n+7), .grid > .card-custom:nth-child(n+7), .grid > .card-panel:nth-child(n+7) { animation-delay: 140ms; }

    /* Banner notifikasi */
    .pk-flash-success,
    .pk-flash-error {
        animation: pkSlideDown 0.22s cubic-bezier(0.22, 1, 0.36, 1) backwards;
    }

    /* Baris tabel awal muncul halus */
    .pk-row-enter {
        animation: pkRowFade 0.20s cubic-bezier(0.22, 1, 0.36, 1) backwards;
    }

    /* Panel tab, drawer chat, atau detail lipat yang dibuka */
    .pk-reveal-anim {
        animation: pkFadeUp 0.20s cubic-bezier(0.22, 1, 0.36, 1) backwards;
    }

    /* Reveal saat scroll (efek muncul dari bawah ala Slide PowerPoint yang jelas & halus) */
    .pk-scroll-wait {
        opacity: 0;
        transform: translateY(42px) scale(0.97);
        transition: opacity 0.62s cubic-bezier(0.22, 1, 0.36, 1),
                    transform 0.62s cubic-bezier(0.22, 1, 0.36, 1);
        will-change: opacity, transform;
    }
    .pk-scroll-wait.is-visible {
        opacity: 1;
        transform: translateY(0) scale(1);
        will-change: auto;
    }

    /* Elevasi halus khusus kartu kecil/KPI atau kartu tautan (bukan tabel/form besar) */
    a.card,
    a.card-custom,
    a.card-panel,
    .grid > .card:not(:has(table)):not(:has(form)):not(:has(canvas)),
    .grid > .card-custom:not(:has(table)):not(:has(form)):not(:has(canvas)),
    .grid > .card-panel:not(:has(table)):not(:has(form)):not(:has(canvas)),
    .pk-hover-card {
        transition: transform 0.18s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.18s ease, border-color 0.18s ease, background-color 0.18s ease;
    }
    a.card:hover,
    a.card-custom:hover,
    a.card-panel:hover,
    .grid > .card:not(:has(table)):not(:has(form)):not(:has(canvas)):hover,
    .grid > .card-custom:not(:has(table)):not(:has(form)):not(:has(canvas)):hover,
    .grid > .card-panel:not(:has(table)):not(:has(form)):not(:has(canvas)):hover,
    .pk-hover-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px -10px rgba(11, 61, 46, 0.16);
        border-color: #b7d3c4;
    }

    /* Responsivitas & Transisi Tombol ala PowerPoint (Morph Lift + Wipe Sheen + Tactile Click + Ripple) */
    @keyframes pkRipple {
        from {
            transform: translate(-50%, -50%) scale(0);
            opacity: 0.42;
        }
        to {
            transform: translate(-50%, -50%) scale(1);
            opacity: 0;
        }
    }
    .pk-ripple-host {
        position: relative;
        overflow: hidden;
    }
    .pk-ripple {
        position: absolute;
        border-radius: 9999px;
        background: currentColor;
        pointer-events: none;
        animation: pkRipple 0.48s cubic-bezier(0.22, 1, 0.36, 1) forwards;
        z-index: 1;
    }

    .btn-green,
    .btn-green-sm,
    .btn-outline,
    .btn-primary,
    .filter-btn,
    .pk-theme-btn,
    button[type="submit"],
    a.btn-green,
    a.btn-green-sm,
    button[class*="bg-[#16845B]"],
    button[class*="bg-[#0B3D2E]"],
    button[class*="bg-[#D64545]"],
    button[class*="bg-emerald-6"],
    button[class*="bg-emerald-7"],
    button[class*="bg-red-6"],
    button[class*="bg-blue-6"],
    button[class*="bg-amber-5"],
    button[class*="bg-amber-6"],
    a[class*="bg-[#16845B]"],
    a[class*="bg-[#0B3D2E]"],
    a[class*="bg-[#D64545]"],
    a[class*="bg-emerald-6"],
    a[class*="bg-emerald-7"],
    a[class*="bg-red-6"],
    a[class*="bg-blue-6"] {
        position: relative;
        overflow: hidden;
    }

    .btn-green,
    .btn-green-sm,
    .btn-outline,
    .btn-primary,
    .filter-btn,
    .pk-theme-btn,
    button:not(:disabled):not(.no-motion),
    a.btn-green,
    a.btn-green-sm,
    a.rounded-lg[class*="bg-"]:not(.nav-link),
    a.rounded-md[class*="bg-"]:not(.nav-link),
    a.rounded-full[class*="bg-"]:not(.nav-link),
    a.rounded-xl[class*="bg-"]:not(.nav-link) {
        transition: background-color 0.2s cubic-bezier(0.16, 1, 0.3, 1),
                    border-color 0.2s cubic-bezier(0.16, 1, 0.3, 1),
                    color 0.2s ease,
                    box-shadow 0.24s cubic-bezier(0.16, 1, 0.3, 1),
                    transform 0.22s cubic-bezier(0.22, 1, 0.36, 1);
    }

    .btn-green::after,
    .btn-green-sm::after,
    .btn-primary::after,
    button[type="submit"]::after,
    button[class*="bg-[#16845B]"]::after,
    button[class*="bg-[#0B3D2E]"]::after,
    button[class*="bg-[#D64545]"]::after,
    button[class*="bg-emerald-6"]::after,
    button[class*="bg-emerald-7"]::after,
    button[class*="bg-red-6"]::after,
    button[class*="bg-blue-6"]::after,
    a[class*="bg-[#16845B]"]::after,
    a[class*="bg-[#0B3D2E]"]::after,
    a[class*="bg-[#D64545]"]::after,
    a[class*="bg-emerald-6"]::after,
    a[class*="bg-emerald-7"]::after,
    a[class*="bg-red-6"]::after,
    a[class*="bg-blue-6"]::after {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(105deg, transparent 28%, rgba(255, 255, 255, 0.32) 50%, transparent 72%);
        transform: translateX(-115%);
        transition: transform 0.5s cubic-bezier(0.16, 1, 0.3, 1);
        pointer-events: none;
    }

    .btn-green:hover::after,
    .btn-green-sm:hover::after,
    .btn-primary:hover::after,
    button[type="submit"]:hover::after,
    button[class*="bg-[#16845B]"]:hover::after,
    button[class*="bg-[#0B3D2E]"]:hover::after,
    button[class*="bg-[#D64545]"]:hover::after,
    button[class*="bg-emerald-6"]:hover::after,
    button[class*="bg-emerald-7"]:hover::after,
    button[class*="bg-red-6"]:hover::after,
    button[class*="bg-blue-6"]:hover::after,
    a[class*="bg-[#16845B]"]:hover::after,
    a[class*="bg-[#0B3D2E]"]:hover::after,
    a[class*="bg-[#D64545]"]:hover::after,
    a[class*="bg-emerald-6"]:hover::after,
    a[class*="bg-emerald-7"]:hover::after,
    a[class*="bg-red-6"]:hover::after,
    a[class*="bg-blue-6"]:hover::after {
        transform: translateX(115%);
    }

    .btn-green:hover,
    .btn-green-sm:hover,
    .btn-primary:hover,
    .btn-outline:hover,
    .filter-btn:hover,
    .pk-theme-btn:hover,
    button:not(:disabled):not(.no-motion):hover,
    a.rounded-lg[class*="bg-"]:not(.nav-link):hover,
    a.rounded-md[class*="bg-"]:not(.nav-link):hover,
    a.rounded-full[class*="bg-"]:not(.nav-link):hover,
    a.rounded-xl[class*="bg-"]:not(.nav-link):hover {
        transform: translateY(-2.5px) scale(1.015);
        box-shadow: 0 8px 18px -8px rgba(11, 61, 46, 0.30);
    }

    .btn-green:active,
    .btn-green-sm:active,
    .btn-outline:active,
    .btn-primary:active,
    .filter-btn:active,
    .pk-theme-btn:active,
    button:not(:disabled):not(.no-motion):active,
    a.rounded-lg[class*="bg-"]:not(.nav-link):active,
    a.rounded-md[class*="bg-"]:not(.nav-link):active,
    a.rounded-full[class*="bg-"]:not(.nav-link):active,
    a.rounded-xl[class*="bg-"]:not(.nav-link):active {
        transform: scale(0.94) translateY(0);
        box-shadow: 0 2px 6px -4px rgba(11, 61, 46, 0.25);
        transition-duration: 0.09s;
    }

    /* Transisi tautan sidebar yang rapi */
    .nav-link {
        transition: background-color 0.2s cubic-bezier(0.16, 1, 0.3, 1), color 0.18s ease, transform 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .nav-link:not(.active):hover {
        transform: translateX(4px);
    }
    .nav-link:active {
        transform: scale(0.97) translateX(2px);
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

    /* =====================================================================
       TEMA GELAP (DARK MODE) TERPUSAT — PALET TENANG & KONTRAST MEDIS TINGGI
       ===================================================================== */
    @media screen {
        html[data-theme="dark"] {
            --pk-bg: #0c1311;
            --pk-surface: #131d19;
            --pk-surface-alt: #182520;
            --pk-surface-hover: #1e2e28;
            --pk-border: #263932;
            --pk-border-subtle: #1f3029;
            --pk-text: #e6efea;
            --pk-text-heading: #f2f8f5;
            --pk-text-muted: #93a89e;
            --pk-accent: #34d399;
        }

        html[data-theme="dark"] body {
            background-color: var(--pk-bg) !important;
            color: var(--pk-text) !important;
        }

        /* Latar kanvas & area sekunder */
        html[data-theme="dark"] .bg-app-bg,
        html[data-theme="dark"] .bg-\[\#F5F8F6\],
        html[data-theme="dark"] .bg-\[\#f0f4f2\],
        html[data-theme="dark"] .bg-\[\#eef2f0\],
        html[data-theme="dark"] .bg-\[\#f8faf9\],
        html[data-theme="dark"] .bg-slate-50,
        html[data-theme="dark"] .bg-gray-50 {
            background-color: var(--pk-surface-alt) !important;
        }
        html[data-theme="dark"] body.bg-app-bg,
        html[data-theme="dark"] body.bg-\[\#F5F8F6\],
        html[data-theme="dark"] .main-content {
            background-color: var(--pk-bg) !important;
        }

        /* Permukaan kartu, header, modal, dan wadah utama */
        html[data-theme="dark"] .bg-white:not(.formal-sheet):not(.pk-logo-badge),
        html[data-theme="dark"] .bg-card-bg:not(.formal-sheet),
        html[data-theme="dark"] .card:not(.formal-sheet),
        html[data-theme="dark"] .card-custom:not(.formal-sheet),
        html[data-theme="dark"] .card-panel:not(.formal-sheet),
        html[data-theme="dark"] .pk-topbar {
            background-color: var(--pk-surface) !important;
            border-color: var(--pk-border) !important;
        }

        html[data-theme="dark"] .bg-slate-100:not(.formal-sheet *),
        html[data-theme="dark"] .bg-gray-100:not(.formal-sheet *),
        html[data-theme="dark"] .bg-slate-200:not(.formal-sheet *),
        html[data-theme="dark"] .bg-gray-200:not(.formal-sheet *) {
            background-color: var(--pk-surface-hover) !important;
        }

        /* Sidebar & Footer gelap yang menyatu rapi */
        html[data-theme="dark"] #app-sidebar,
        html[data-theme="dark"] aside.bg-deep-green,
        html[data-theme="dark"] footer.bg-deep-green {
            background-color: #092920 !important;
            border-color: var(--pk-border) !important;
        }

        /* Topbar & Role Pill header.php */
        html[data-theme="dark"] .pk-topbar-title {
            color: var(--pk-text-heading) !important;
        }
        html[data-theme="dark"] .pk-topbar-desc {
            color: var(--pk-text-muted) !important;
        }
        html[data-theme="dark"] .pk-role-pill {
            background-color: var(--pk-surface-alt) !important;
            border-color: var(--pk-border) !important;
            color: var(--pk-text) !important;
        }
        html[data-theme="dark"] .pk-logo-badge {
            border-color: #2e4a3f !important;
        }
        html[data-theme="dark"] .pk-theme-btn:not(.pk-theme-btn--on-dark) {
            background-color: var(--pk-surface-alt) !important;
            border-color: var(--pk-border) !important;
            color: var(--pk-text) !important;
        }
        html[data-theme="dark"] .pk-theme-btn:not(.pk-theme-btn--on-dark):hover {
            background-color: var(--pk-surface-hover) !important;
            border-color: #355447 !important;
        }

        /* Garis batas & pemisah tabel/kartu */
        html[data-theme="dark"] .border-\[\#DCE7E0\]:not(.formal-sheet *),
        html[data-theme="dark"] .border-\[\#d8e6de\]:not(.formal-sheet *),
        html[data-theme="dark"] .border-\[\#d1ddd7\]:not(.formal-sheet *),
        html[data-theme="dark"] .border-border-color:not(.formal-sheet *),
        html[data-theme="dark"] .border-gray-100:not(.formal-sheet *),
        html[data-theme="dark"] .border-gray-200:not(.formal-sheet *),
        html[data-theme="dark"] .border-slate-200:not(.formal-sheet *),
        html[data-theme="dark"] .border-slate-300:not(.formal-sheet *),
        html[data-theme="dark"] .divide-border-color > :not([hidden]) ~ :not([hidden]),
        html[data-theme="dark"] .divide-gray-100 > :not([hidden]) ~ :not([hidden]),
        html[data-theme="dark"] .divide-slate-200 > :not([hidden]) ~ :not([hidden]) {
            border-color: var(--pk-border) !important;
        }

        /* Warna Teks Utama & Judul (tidak menimpa wadah solid berwarna gelap) */
        html[data-theme="dark"] .text-\[\#0B3D2E\]:not(.bg-\[\#0B3D2E\]):not(.bg-deep-green):not(.formal-sheet *),
        html[data-theme="dark"] .text-deep-green:not(.bg-\[\#0B3D2E\]):not(.bg-deep-green):not(.formal-sheet *),
        html[data-theme="dark"] .text-\[\#182923\]:not(.formal-sheet *),
        html[data-theme="dark"] .text-text-main:not(.formal-sheet *),
        html[data-theme="dark"] .text-\[\#111827\]:not(.formal-sheet *),
        html[data-theme="dark"] .text-gray-800:not(.formal-sheet *),
        html[data-theme="dark"] .text-gray-900:not(.formal-sheet *),
        html[data-theme="dark"] .text-slate-800:not(.formal-sheet *),
        html[data-theme="dark"] .text-slate-900:not(.formal-sheet *),
        html[data-theme="dark"] .text-slate-950:not(.formal-sheet *),
        html[data-theme="dark"] .text-gray-700:not(.formal-sheet *),
        html[data-theme="dark"] .text-slate-700:not(.formal-sheet *),
        html[data-theme="dark"] .text-black:not(.formal-sheet *) {
            color: var(--pk-text-heading) !important;
        }

        /* Warna Teks Sekunder */
        html[data-theme="dark"] .text-\[\#64756D\]:not(.formal-sheet *),
        html[data-theme="dark"] .text-text-muted:not(.formal-sheet *),
        html[data-theme="dark"] .text-gray-500:not(.formal-sheet *),
        html[data-theme="dark"] .text-gray-600:not(.formal-sheet *),
        html[data-theme="dark"] .text-slate-500:not(.formal-sheet *),
        html[data-theme="dark"] .text-slate-600:not(.formal-sheet *),
        html[data-theme="dark"] .text-\[\#4B5563\]:not(.formal-sheet *),
        html[data-theme="dark"] .text-\[\#374151\]:not(.formal-sheet *),
        html[data-theme="dark"] .text-gray-400:not(.formal-sheet *),
        html[data-theme="dark"] .text-slate-400:not(.formal-sheet *) {
            color: var(--pk-text-muted) !important;
        }

        /* Warna Teks Aksen Hijau Poskestren */
        html[data-theme="dark"] .text-\[\#16845B\]:not(.formal-sheet *),
        html[data-theme="dark"] .text-primary-green:not(.formal-sheet *),
        html[data-theme="dark"] .text-emerald-600:not(.formal-sheet *),
        html[data-theme="dark"] .text-emerald-700:not(.formal-sheet *),
        html[data-theme="dark"] .text-green-600:not(.formal-sheet *) {
            color: var(--pk-accent) !important;
        }

        /* Badge & Callout Klinis — tetap terbaca jelas & mempertahankan kode warna P1/P2/P3 */
        html[data-theme="dark"] .bg-emerald-50:not(.formal-sheet *),
        html[data-theme="dark"] .bg-emerald-100:not(.formal-sheet *),
        html[data-theme="dark"] .bg-green-50:not(.formal-sheet *),
        html[data-theme="dark"] .bg-green-100:not(.formal-sheet *),
        html[data-theme="dark"] .bg-light-green:not(.formal-sheet *),
        html[data-theme="dark"] .pk-flash-success {
            background-color: rgba(16, 185, 129, 0.14) !important;
        }
        html[data-theme="dark"] .border-emerald-200:not(.formal-sheet *),
        html[data-theme="dark"] .border-emerald-300:not(.formal-sheet *),
        html[data-theme="dark"] .border-green-200:not(.formal-sheet *) {
            border-color: rgba(52, 211, 153, 0.30) !important;
        }
        html[data-theme="dark"] .text-emerald-800:not(.formal-sheet *),
        html[data-theme="dark"] .text-emerald-900:not(.formal-sheet *),
        html[data-theme="dark"] .text-emerald-950:not(.formal-sheet *),
        html[data-theme="dark"] .text-green-800:not(.formal-sheet *),
        html[data-theme="dark"] .pk-flash-success {
            color: #6ee7b7 !important;
        }

        html[data-theme="dark"] .bg-red-50:not(.formal-sheet *),
        html[data-theme="dark"] .bg-red-100:not(.formal-sheet *),
        html[data-theme="dark"] .pk-flash-error {
            background-color: rgba(220, 38, 38, 0.16) !important;
        }
        html[data-theme="dark"] .border-red-100:not(.formal-sheet *),
        html[data-theme="dark"] .border-red-200:not(.formal-sheet *),
        html[data-theme="dark"] .border-red-300:not(.formal-sheet *) {
            border-color: rgba(248, 113, 113, 0.32) !important;
        }
        html[data-theme="dark"] .text-red-600:not(.formal-sheet *),
        html[data-theme="dark"] .text-red-700:not(.formal-sheet *),
        html[data-theme="dark"] .text-red-800:not(.formal-sheet *),
        html[data-theme="dark"] .text-red-900:not(.formal-sheet *),
        html[data-theme="dark"] .text-\[\#991B1B\]:not(.formal-sheet *),
        html[data-theme="dark"] .text-\[\#D64545\]:not(.formal-sheet *),
        html[data-theme="dark"] .text-emergency-red:not(.bg-emergency-red):not(.formal-sheet *),
        html[data-theme="dark"] .pk-flash-error {
            color: #fca5a5 !important;
        }

        html[data-theme="dark"] .bg-amber-50:not(.formal-sheet *),
        html[data-theme="dark"] .bg-amber-100:not(.formal-sheet *),
        html[data-theme="dark"] .bg-yellow-50:not(.formal-sheet *),
        html[data-theme="dark"] .bg-yellow-100:not(.formal-sheet *),
        html[data-theme="dark"] .bg-orange-50:not(.formal-sheet *) {
            background-color: rgba(245, 158, 11, 0.15) !important;
        }
        html[data-theme="dark"] .border-amber-100:not(.formal-sheet *),
        html[data-theme="dark"] .border-amber-200:not(.formal-sheet *),
        html[data-theme="dark"] .border-amber-300:not(.formal-sheet *),
        html[data-theme="dark"] .border-yellow-200:not(.formal-sheet *),
        html[data-theme="dark"] .border-orange-300:not(.formal-sheet *) {
            border-color: rgba(251, 191, 36, 0.30) !important;
        }
        html[data-theme="dark"] .text-amber-600:not(.formal-sheet *),
        html[data-theme="dark"] .text-amber-700:not(.formal-sheet *),
        html[data-theme="dark"] .text-amber-800:not(.formal-sheet *),
        html[data-theme="dark"] .text-amber-900:not(.formal-sheet *),
        html[data-theme="dark"] .text-yellow-800:not(.formal-sheet *),
        html[data-theme="dark"] .text-orange-600:not(.formal-sheet *),
        html[data-theme="dark"] .text-orange-700:not(.formal-sheet *) {
            color: #fcd34d !important;
        }

        html[data-theme="dark"] .bg-blue-50:not(.formal-sheet *),
        html[data-theme="dark"] .bg-blue-100:not(.formal-sheet *) {
            background-color: rgba(59, 130, 246, 0.15) !important;
        }
        html[data-theme="dark"] .border-blue-100:not(.formal-sheet *),
        html[data-theme="dark"] .border-blue-200:not(.formal-sheet *),
        html[data-theme="dark"] .border-blue-300:not(.formal-sheet *) {
            border-color: rgba(96, 165, 250, 0.30) !important;
        }
        html[data-theme="dark"] .text-blue-600:not(.formal-sheet *),
        html[data-theme="dark"] .text-blue-700:not(.formal-sheet *),
        html[data-theme="dark"] .text-blue-800:not(.formal-sheet *),
        html[data-theme="dark"] .text-blue-900:not(.formal-sheet *) {
            color: #93c5fd !important;
        }

        html[data-theme="dark"] .bg-purple-50:not(.formal-sheet *),
        html[data-theme="dark"] .bg-purple-100:not(.formal-sheet *) {
            background-color: rgba(168, 85, 247, 0.15) !important;
        }
        html[data-theme="dark"] .border-purple-200:not(.formal-sheet *) {
            border-color: rgba(192, 132, 252, 0.30) !important;
        }
        html[data-theme="dark"] .text-purple-600:not(.formal-sheet *),
        html[data-theme="dark"] .text-purple-700:not(.formal-sheet *),
        html[data-theme="dark"] .text-purple-800:not(.formal-sheet *),
        html[data-theme="dark"] .text-purple-900:not(.formal-sheet *) {
            color: #d8b4fe !important;
        }

        /* Form Inputs, Select & Textarea */
        html[data-theme="dark"] input:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="hidden"]),
        html[data-theme="dark"] select,
        html[data-theme="dark"] textarea,
        html[data-theme="dark"] .input-field,
        html[data-theme="dark"] .form-input {
            background-color: var(--pk-surface-alt) !important;
            border-color: #2c4138 !important;
            color: var(--pk-text) !important;
        }
        html[data-theme="dark"] input:focus:not([type="checkbox"]):not([type="radio"]):not([type="submit"]):not([type="button"]),
        html[data-theme="dark"] select:focus,
        html[data-theme="dark"] textarea:focus,
        html[data-theme="dark"] .input-field:focus,
        html[data-theme="dark"] .form-input:focus {
            background-color: var(--pk-surface) !important;
            border-color: var(--pk-accent) !important;
        }
        html[data-theme="dark"] input::placeholder,
        html[data-theme="dark"] textarea::placeholder {
            color: #71887e !important;
        }
        html[data-theme="dark"] option {
            background-color: var(--pk-surface);
            color: var(--pk-text);
        }

        /* Tabel & Tombol Outline */
        html[data-theme="dark"] .tbl thead th,
        html[data-theme="dark"] table:not(.formal-sheet table) thead th {
            background-color: var(--pk-surface-alt) !important;
            color: var(--pk-text-muted) !important;
            border-color: var(--pk-border) !important;
        }
        html[data-theme="dark"] .tbl tbody td,
        html[data-theme="dark"] table:not(.formal-sheet table) tbody td {
            border-color: var(--pk-border-subtle) !important;
        }
        html[data-theme="dark"] .tbl tbody tr:hover td,
        html[data-theme="dark"] table:not(.formal-sheet table) tbody tr:hover td,
        html[data-theme="dark"] .hover\:bg-app-bg:hover,
        html[data-theme="dark"] .hover\:bg-slate-50:hover,
        html[data-theme="dark"] .hover\:bg-slate-100:hover,
        html[data-theme="dark"] .hover\:bg-gray-50:hover,
        html[data-theme="dark"] .hover\:bg-gray-100:hover {
            background-color: var(--pk-surface-hover) !important;
        }
        html[data-theme="dark"] .btn-outline {
            background-color: var(--pk-surface-alt) !important;
            border-color: var(--pk-border) !important;
            color: var(--pk-text) !important;
        }
        html[data-theme="dark"] .btn-outline:hover {
            background-color: var(--pk-surface-hover) !important;
            border-color: #355447 !important;
        }

        /* Hover elevasi kartu di mode gelap */
        html[data-theme="dark"] a.card:hover,
        html[data-theme="dark"] a.card-custom:hover,
        html[data-theme="dark"] a.card-panel:hover,
        html[data-theme="dark"] .grid > .card:not(:has(table)):not(:has(form)):not(:has(canvas)):hover,
        html[data-theme="dark"] .grid > .card-custom:not(:has(table)):not(:has(form)):not(:has(canvas)):hover,
        html[data-theme="dark"] .grid > .card-panel:not(:has(table)):not(:has(form)):not(:has(canvas)):hover,
        html[data-theme="dark"] .pk-hover-card:hover {
            box-shadow: 0 10px 24px -12px rgba(0, 0, 0, 0.55);
            border-color: #355447 !important;
        }

        /* Fallback gaya inline putih/abu pada halaman lama/auth */
        html[data-theme="dark"] [style*="background:#fff"]:not(.formal-sheet):not(.pk-logo-badge),
        html[data-theme="dark"] [style*="background: #fff"]:not(.formal-sheet):not(.pk-logo-badge),
        html[data-theme="dark"] [style*="background-color: #fff"]:not(.formal-sheet):not(.pk-logo-badge) {
            background-color: var(--pk-surface) !important;
        }
        html[data-theme="dark"] [style*="background:#f8faf9"]:not(.formal-sheet *),
        html[data-theme="dark"] [style*="background:#fafcfb"]:not(.formal-sheet *),
        html[data-theme="dark"] [style*="background:#f0f4f2"]:not(.formal-sheet *) {
            background-color: var(--pk-surface-alt) !important;
        }
        html[data-theme="dark"] [style*="color:#0B3D2E"]:not(.formal-sheet *),
        html[data-theme="dark"] [style*="color:#182923"]:not(.formal-sheet *) {
            color: var(--pk-text-heading) !important;
        }
        html[data-theme="dark"] [style*="color:#64756D"]:not(.formal-sheet *) {
            color: var(--pk-text-muted) !important;
        }

        /* Pratinjau dokumen cetak (.formal-sheet) selalu kertas putih agar sesuai hasil cetak */
        html[data-theme="dark"] .formal-sheet {
            background-color: #ffffff !important;
            color: #111827 !important;
        }

        /* Scrollbar mode gelap */
        html[data-theme="dark"] .custom-scrollbar::-webkit-scrollbar-track {
            background: var(--pk-surface);
        }
        html[data-theme="dark"] .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #2f463d;
        }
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
        #pk-nav-progress,
        .pk-theme-btn,
        [data-pk-theme-toggle] {
            display: none !important;
        }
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
    const SUN_SVG = '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32l1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32l1.41-1.41"/></svg>';
    const MOON_SVG = '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1111.21 3a7 7 0 009.79 9.79z"/></svg>';

    function getTheme() {
        return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    }

    function syncThemeButtons(theme) {
        const isDark = theme === 'dark';
        const buttons = document.querySelectorAll('[data-pk-theme-toggle]');
        buttons.forEach(function (btn) {
            const compact = btn.hasAttribute('data-pk-theme-compact');
            btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            btn.setAttribute('title', isDark ? 'Beralih ke Tema Terang' : 'Beralih ke Tema Gelap');
            btn.setAttribute('aria-label', isDark ? 'Beralih ke Tema Terang' : 'Beralih ke Tema Gelap');
            btn.innerHTML = (isDark ? SUN_SVG : MOON_SVG) + (compact ? '' : '<span>' + (isDark ? 'Terang' : 'Gelap') + '</span>');
        });
    }

    function applyTheme(theme) {
        const next = theme === 'dark' ? 'dark' : 'light';
        if (!prefersReduced) {
            document.documentElement.classList.add('pk-theme-transition');
            clearTimeout(window.__pkThemeTimer);
            window.__pkThemeTimer = setTimeout(function () {
                document.documentElement.classList.remove('pk-theme-transition');
            }, 240);
        }
        document.documentElement.setAttribute('data-theme', next);
        document.documentElement.style.colorScheme = next;
        try {
            localStorage.setItem('pk_theme', next);
        } catch (e) {}
        syncThemeButtons(next);
        try {
            window.dispatchEvent(new CustomEvent('pk-theme-change', { detail: { theme: next } }));
        } catch (e) {}
    }

    window.pkGetTheme = getTheme;
    window.pkSetTheme = applyTheme;
    window.pkSyncTheme = function () {
        syncThemeButtons(getTheme());
    };
    window.pkToggleTheme = function () {
        applyTheme(getTheme() === 'dark' ? 'light' : 'dark');
    };

    function initThemeControls() {
        if (document.body && !document.querySelector('[data-pk-theme-toggle]')) {
            const cornerBtn = document.createElement('button');
            cornerBtn.type = 'button';
            cornerBtn.className = 'pk-theme-btn pk-theme-btn--corner no-print';
            cornerBtn.setAttribute('data-pk-theme-toggle', '1');
            cornerBtn.setAttribute('onclick', 'window.pkToggleTheme()');
            document.body.appendChild(cornerBtn);
        }
        syncThemeButtons(getTheme());
    }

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

        const selector = [
            'body > section:not(:first-of-type)',
            'body > footer',
            'main > section',
            'main > article',
            'main > div.card',
            'main > div.card-custom',
            'main > div.card-panel',
            'main > div.bg-white',
            'main > div[id]',
            'main .card',
            'main .card-custom',
            'main .card-panel',
            'main > div.grid > div',
            'main > section > div.grid > div',
            '[data-pk-reveal]'
        ].join(', ');

        const rawTargets = Array.prototype.slice.call(document.querySelectorAll(selector));
        if (!rawTargets.length) return;

        const viewH = window.innerHeight || document.documentElement.clientHeight;
        const selected = [];
        const selectedSet = new Set();

        rawTargets.forEach(function (el) {
            if (selectedSet.has(el)) return;
            if (el.closest('.formal-sheet') || el.closest('table') || el.closest('header') || el.closest('nav')) return;
            if (el.closest('[id*="modal" i]') || el.id === 'chat-box' || el.id === 'wali-chat-box') return;
            if (el.classList.contains('fixed') || el.classList.contains('sticky') || el.classList.contains('hidden') || el.classList.contains('no-motion')) return;

            const style = window.getComputedStyle(el);
            if (style.position === 'fixed' || style.position === 'sticky' || style.display === 'none') return;

            // Hindari double-animate: lewati jika ancestor sudah masuk daftar animasi
            let parent = el.parentElement;
            while (parent) {
                if (selectedSet.has(parent)) return;
                parent = parent.parentElement;
            }

            const rect = el.getBoundingClientRect();
            if (rect.height < 20) return;

            // Hanya animasikan elemen yang berada di bawah batas layar awal
            if (rect.top > viewH - 20) {
                selected.push(el);
                selectedSet.add(el);
            }
        });

        if (!selected.length) return;

        selected.forEach(function (el) {
            el.classList.add('pk-scroll-wait');
        });

        function revealElement(el, delayMs) {
            if (el.classList.contains('is-visible')) return;
            el.style.transitionDelay = delayMs > 0 ? delayMs + 'ms' : '';
            el.classList.add('is-visible');
        }

        function hideBelowElement(el) {
            if (!el.classList.contains('is-visible')) return;
            el.style.transitionDelay = '';
            el.classList.remove('is-visible');
        }

        const observer = new IntersectionObserver(function (entries) {
            let staggerIdx = 0;
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    const delay = Math.min(staggerIdx * 80, 280);
                    staggerIdx++;
                    revealElement(entry.target, delay);
                } else if (entry.boundingClientRect.top > (window.innerHeight || document.documentElement.clientHeight)) {
                    // Reset saat elemen keluar ke bawah layar agar animasi muncul lagi ketika di-scroll turun
                    hideBelowElement(entry.target);
                }
            });
        }, { threshold: 0.05, rootMargin: '0px 0px -60px 0px' });

        selected.forEach(function (el) {
            observer.observe(el);
        });

        // Pengaman untuk scroll cepat, lompatan anchor, atau sampai paling bawah halaman
        let scrollTicking = false;
        function checkRemainingOnScroll() {
            scrollTicking = false;
            const curViewH = window.innerHeight || document.documentElement.clientHeight;
            const atBottom = (window.scrollY + curViewH) >= (document.documentElement.scrollHeight - 40);
            let idx = 0;
            selected.forEach(function (el) {
                const rect = el.getBoundingClientRect();
                if (atBottom || (rect.top <= curViewH - 45 && rect.bottom > 0)) {
                    if (!el.classList.contains('is-visible')) {
                        revealElement(el, Math.min(idx * 65, 240));
                        idx++;
                    }
                } else if (rect.top > curViewH + 20) {
                    hideBelowElement(el);
                }
            });
        }
        window.addEventListener('scroll', function () {
            if (!scrollTicking) {
                scrollTicking = true;
                requestAnimationFrame(checkRemainingOnScroll);
            }
        }, { passive: true });
    }

    function initTableRowMotion() {
        if (prefersReduced) return;
        const tables = document.querySelectorAll('table:not(.formal-sheet table)');
        tables.forEach(function (table) {
            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(function (tr, idx) {
                if (idx >= 8 || tr.classList.contains('hidden')) return;
                tr.style.animationDelay = (idx * 16) + 'ms';
                tr.classList.add('pk-row-enter');
            });
        });
    }

    function initModalMotion() {
        if (prefersReduced || !('MutationObserver' in window) || !document.body) return;
        const modals = document.querySelectorAll('[id*="modal" i]');
        modals.forEach(function (modal) {
            let wasHidden = modal.classList.contains('hidden');
            const obs = new MutationObserver(function () {
                const isHidden = modal.classList.contains('hidden');
                if (wasHidden && !isHidden) {
                    const panel = modal.firstElementChild;
                    if (panel && panel !== modal) {
                        panel.classList.remove('pk-modal-anim');
                        void panel.offsetWidth;
                        panel.classList.add('pk-modal-anim');
                    }
                }
                wasHidden = isHidden;
            });
            obs.observe(modal, { attributes: true, attributeFilter: ['class'] });
        });

        const revealTargets = document.querySelectorAll('#chat-box, #wali-chat-box, #mobile-menu, [id^="mobile-nav"], [id^="tab-"], [id^="panel-"], [id^="detail_"], #form_rujukan_wrap');
        revealTargets.forEach(function (el) {
            let wasHidden = el.classList.contains('hidden');
            const obs = new MutationObserver(function () {
                const isHidden = el.classList.contains('hidden');
                // Hanya jalankan animasi saat transisi hidden -> tampil (cegah infinite loop MutationObserver)
                if (wasHidden && !isHidden) {
                    obs.disconnect();
                    el.classList.remove('pk-reveal-anim');
                    void el.offsetWidth;
                    el.classList.add('pk-reveal-anim');
                    obs.observe(el, { attributes: true, attributeFilter: ['class'] });
                }
                wasHidden = isHidden;
            });
            obs.observe(el, { attributes: true, attributeFilter: ['class'] });
        });
    }

    function initStatCountUp() {
        if (prefersReduced) return;
        const candidates = document.querySelectorAll('.card .text-2xl, .card-custom .text-2xl, .card-panel .text-2xl, .card .text-xl, .card-panel .text-xl');
        candidates.forEach(function (el) {
            if (el.closest('.formal-sheet') || el.closest('table')) return;
            const raw = (el.textContent || '').trim();
            if (!/^\d{1,4}$/.test(raw)) return;
            const target = parseInt(raw, 10);
            if (isNaN(target) || target < 2 || target > 9999) return;

            const duration = 340;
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

    function initButtonRipple() {
        if (prefersReduced || !document.body) return;
        document.addEventListener('pointerdown', function (e) {
            const btn = e.target.closest('button:not(:disabled), .btn-green, .btn-green-sm, .btn-primary, .btn-outline, .filter-btn, a.rounded-lg[class*="bg-"]:not(.nav-link), a.rounded-md[class*="bg-"]:not(.nav-link), a.rounded-full[class*="bg-"]:not(.nav-link)');
            if (!btn || btn.classList.contains('no-motion') || btn.closest('.formal-sheet')) return;

            const rect = btn.getBoundingClientRect();
            if (rect.width < 28 || rect.height < 20) return;

            const size = Math.max(rect.width, rect.height) * 2.1;
            const ripple = document.createElement('span');
            ripple.className = 'pk-ripple';
            ripple.style.width = size + 'px';
            ripple.style.height = size + 'px';
            ripple.style.left = (e.clientX - rect.left) + 'px';
            ripple.style.top = (e.clientY - rect.top) + 'px';

            const pos = window.getComputedStyle(btn).position;
            const addedHost = pos === 'static';
            if (addedHost) btn.classList.add('pk-ripple-host');

            btn.appendChild(ripple);
            const cleanup = function () {
                if (ripple.parentNode) ripple.parentNode.removeChild(ripple);
                if (addedHost && !btn.querySelector('.pk-ripple')) {
                    btn.classList.remove('pk-ripple-host');
                }
            };
            ripple.addEventListener('animationend', cleanup, { once: true });
            setTimeout(cleanup, 520);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initThemeControls();
        initProgressBar();
        initAuthCardMotion();
        initScrollReveal();
        initTableRowMotion();
        initModalMotion();
        initStatCountUp();
        initButtonRipple();
    });
})();
</script>
