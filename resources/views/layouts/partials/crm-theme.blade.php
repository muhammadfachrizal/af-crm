{{--
    Tema "CRM modern" + perapihan responsive.
    Sengaja berupa CSS/JS langsung (bukan bagian build Tailwind) supaya langsung berlaku tanpa `npm run build`.
    Warna dasar #28282b. Mode gelap mengikuti pengaturan yang ada (tombol tema / preferensi sistem).
--}}
<style id="crm-theme">
    /* ===================== TOKEN WARNA (daisyUI) ===================== */
    :root:not([data-theme]),
    [data-theme="light"] {
        --color-base-100: #ffffff;
        --color-base-200: #f4f5f7;
        --color-base-300: #e3e5ea;
        --color-base-content: #1f2024;
        --color-primary: #28282b;
        --color-primary-content: #ffffff;
        --color-secondary: #0f766e;
        --color-secondary-content: #ffffff;
        --color-accent: #6366f1;
        --color-accent-content: #ffffff;
        --color-neutral: #28282b;
        --color-neutral-content: #f4f4f5;
        --color-info: #2563eb;
        --color-success: #16a34a;
        --color-warning: #f59e0b;
        --color-error: #dc2626;
        --radius-box: 0.85rem;
        --radius-field: 0.6rem;
        --radius-selector: 0.5rem;
    }

    [data-theme="dark"] {
        --color-base-100: #28282b;
        --color-base-200: #1d1d20;
        --color-base-300: #3a3a3f;
        --color-base-content: #ececf0;
        --color-primary: #0d9488;           /* di mode gelap primary = teal agar tombol tetap terlihat */
        --color-primary-content: #ffffff;
        --color-secondary: #2dd4bf;
        --color-secondary-content: #0b1f1d;
        --color-accent: #818cf8;
        --color-accent-content: #0f1030;
        --color-neutral: #3a3a3f;
        --color-neutral-content: #ececf0;
        --color-info: #60a5fa;
        --color-success: #4ade80;
        --color-warning: #fbbf24;
        --color-error: #f87171;
        --radius-box: 0.85rem;
        --radius-field: 0.6rem;
        --radius-selector: 0.5rem;
    }

    @media (prefers-color-scheme: dark) {
        :root:not([data-theme]) {
            --color-base-100: #28282b;
            --color-base-200: #1d1d20;
            --color-base-300: #3a3a3f;
            --color-base-content: #ececf0;
            --color-primary: #0d9488;
            --color-primary-content: #ffffff;
            --color-secondary: #2dd4bf;
            --color-secondary-content: #0b1f1d;
            --color-neutral: #3a3a3f;
            --color-neutral-content: #ececf0;
        }
    }

    /* ===================== TAMPILAN UMUM ===================== */
    body { background: var(--color-base-200); overflow-x: clip; }

    .card {
        border: 1px solid var(--color-base-300);
        box-shadow: 0 1px 2px rgb(16 24 40 / .04), 0 1px 3px rgb(16 24 40 / .05);
    }

    .btn { text-transform: none; font-weight: 500; letter-spacing: 0; }
    .btn-primary:not(:disabled):hover { filter: brightness(1.25); }
    [data-theme="dark"] .btn-primary:not(:disabled):hover { filter: brightness(1.1); }

    .input, .select, .textarea, .btn, .badge { border-radius: var(--radius-field); }
    .badge { border-radius: var(--radius-selector); font-weight: 500; }

    .table thead th,
    .table thead td {
        font-size: .7rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: color-mix(in srgb, var(--color-base-content) 55%, transparent);
        background: transparent;
    }
    .table tbody tr:hover { background: color-mix(in srgb, var(--color-base-content) 4%, transparent); }

    /* Bilah atas */
    .navbar, nav.sticky { border-bottom: 1px solid var(--color-base-300); }

    /* ===================== SIDEBAR GELAP (#28282b) ===================== */
    .crm-sidebar {
        background: #28282b !important;
        color: #d9d9de;
        --color-base-content: #d9d9de;
        --color-base-100: #28282b;
        --color-base-200: #28282b;
        --color-base-300: #3a3a3f;
    }
    .crm-sidebar .menu :where(a, summary, button) { color: #d9d9de; border-radius: .6rem; }
    .crm-sidebar .menu :where(a, summary, button):hover { background: rgb(255 255 255 / .07); color: #fff; }
    .crm-sidebar .menu :where(.menu-active, a.active, .active > a, [aria-current="page"]) {
        background: rgb(15 118 110 / .35) !important;
        color: #fff !important;
        box-shadow: inset 3px 0 0 #0f766e;
    }
    .crm-sidebar .menu-title { color: #8e8e96; }
    .crm-sidebar input, .crm-sidebar .input {
        background: rgb(255 255 255 / .07);
        border-color: transparent;
        color: #fff;
    }
    .crm-sidebar hr, .crm-sidebar .divider { border-color: rgb(255 255 255 / .1); }
    .crm-sidebar a, .crm-sidebar svg { color: inherit; }

    /* ===================== RESPONSIVE ===================== */
    .crm-content, .crm-content > * { min-width: 0; }
    .crm-content .input, .crm-content .select, .crm-content .textarea { max-width: 100%; }
    .modal-box { max-width: min(100vw - 1.5rem, 64rem); }

    @media (max-width: 767px) {
        /* Tombol & target sentuh yang nyaman */
        .crm-content .btn { min-height: 2.5rem; }
        .crm-content .btn-sm { min-height: 2.25rem; }

        /* Header halaman: pencarian & tombol tidak saling menghimpit */
        .crm-content > div:first-child { gap: .5rem; }
        .crm-content > div:first-child .input { width: 100%; }

        /* Grid tetap rapi di layar kecil (kecuali kalender 7 kolom / grid 12 kolom yang punya col-span sendiri) */
        .crm-content [class*="grid-cols-"]:not([class*=":grid-cols-"]):not(.grid-cols-1):not(.grid-cols-2):not(.grid-cols-7):not(.grid-cols-12) {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .crm-content [class*="col-span-"]:not([class*=":col-span-"]) { grid-column: 1 / -1; }

        /* Tabel mentah (tanpa pembungkus scroll) dan tabel yang tidak diubah jadi kartu: scroll horizontal */
        .crm-content table:not(.crm-cards) { display: block; max-width: 100%; overflow-x: auto; }

        /* Tabel -> kartu per baris. Label kolom diisi otomatis oleh skrip di bawah. */
        table.crm-cards { display: block; width: 100%; }
        table.crm-cards thead { display: none; }
        table.crm-cards tbody { display: flex; flex-direction: column; gap: .75rem; }
        table.crm-cards tr {
            display: flex;
            flex-direction: column;
            border: 1px solid var(--color-base-300);
            border-radius: .9rem;
            padding: .4rem .85rem;
            background: var(--color-base-100);
        }
        table.crm-cards td {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1rem;
            padding: .45rem 0;
            border: 0;
            text-align: right;
            white-space: normal !important;
            min-width: 0;
            overflow-wrap: anywhere;
        }
        table.crm-cards td[data-label]::before {
            content: attr(data-label);
            flex: 0 0 38%;
            max-width: 42%;
            text-align: left;
            font-size: .7rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .04em;
            opacity: .6;
            padding-top: .15rem;
        }
        table.crm-cards td:empty { display: none; }
        table.crm-cards td.crm-actions {
            flex-wrap: wrap;
            justify-content: flex-start;
            gap: .4rem;
            border-top: 1px dashed var(--color-base-300);
            margin-top: .3rem;
            padding-top: .65rem;
        }
        table.crm-cards td.crm-actions > * { flex: 0 0 auto; }
    }
</style>

<script id="crm-theme-js">
    /* Memberi atribut data-label pada sel tabel (diambil dari header) agar bisa tampil sebagai kartu di layar kecil. */
    (function () {
        if (window.__crmCards) return;
        window.__crmCards = true;

        var MAX_COLUMNS = 10; // tabel lebih lebar dari ini (mis. matriks) tetap scroll horizontal

        function convert(table) {
            var headRow = table.querySelector('thead tr');
            if (!headRow || table.classList.contains('crm-no-cards')) return;

            var ths = headRow.children;
            if (!ths.length || ths.length > MAX_COLUMNS) return;

            var labels = [];
            for (var i = 0; i < ths.length; i++) {
                labels.push((ths[i].innerText || ths[i].textContent || '').replace(/\s+/g, ' ').trim());
            }

            table.classList.add('crm-cards');

            var rows = table.querySelectorAll('tbody > tr');
            for (var r = 0; r < rows.length; r++) {
                var cells = rows[r].children;
                if (cells.length !== labels.length) continue; // baris dengan colspan: biarkan

                for (var c = 0; c < cells.length; c++) {
                    var cell = cells[c];
                    if (cell.tagName !== 'TD') continue;

                    if (labels[c]) {
                        if (cell.getAttribute('data-label') !== labels[c]) cell.setAttribute('data-label', labels[c]);
                    } else if (c === cells.length - 1) {
                        cell.classList.add('crm-actions'); // kolom aksi (header kosong, kolom terakhir)
                    }
                }
            }
        }

        function run() {
            var tables = document.querySelectorAll('.crm-content table, main table, .drawer-content table');
            for (var i = 0; i < tables.length; i++) convert(tables[i]);
        }

        var queued = false;
        function schedule() {
            if (queued) return;
            queued = true;
            requestAnimationFrame(function () { queued = false; run(); });
        }

        document.addEventListener('DOMContentLoaded', run);
        document.addEventListener('livewire:navigated', run);
        new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
        run();
    })();
</script>
<style>
    /* Cadangan bila CSS paket belum di-build ulang; :where() kalah dari kelas Tailwind asli. */
    @layer utilities {
        :where(.w-5) { width: 1.25rem; } :where(.h-5) { height: 1.25rem; }
        :where(.w-7) { width: 1.75rem; } :where(.h-7) { height: 1.75rem; }
        :where(.w-10) { width: 2.5rem; } :where(.h-10) { height: 2.5rem; }
        :where(.w-11) { width: 2.75rem; } :where(.h-11) { height: 2.75rem; }
        :where(.w-12) { width: 3.0rem; } :where(.h-12) { height: 3.0rem; }
        :where(.w-14) { width: 3.5rem; } :where(.h-14) { height: 3.5rem; }
        :where(.w-16) { width: 4.0rem; } :where(.h-16) { height: 4.0rem; }
    }
    .crm-greet { display: flex; flex-direction: column; line-height: 1.2; text-align: right; margin-right: .5rem; }
    @media (max-width: 900px) { .crm-greet { display: none; } }
    .crm-content { padding-bottom: 2rem; }
</style>
