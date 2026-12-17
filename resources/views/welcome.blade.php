<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Training SME — Otsuka</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=otsuka">
    <link rel="manifest" href="/member.webmanifest">
    <link rel="apple-touch-icon" href="/images/pwa/training-sme-180.png">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css'])
    @endif
    <style>
        :root {
            --ink: #0b1b2e;
            --sub: #4e627a;
            --canvas: #f5f8fc;
            --card: #ffffff;
            --line: #e1e9f3;
            --brand: #00579b;
            --brand-bright: #0c74c9;
            --brand-deep: #072243;
            --tint: #edf5ff;
            font-family: 'DM Sans Variable', 'DM Sans', 'Instrument Sans', system-ui, -apple-system, sans-serif;
            color: var(--ink);
            background: var(--canvas);
            line-height: 1.5;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            display: flex;
            flex-direction: column;
            background:
                radial-gradient(ellipse 65% 45% at 12% 0%, rgba(12, 116, 201, 0.11), transparent 65%),
                radial-gradient(ellipse 50% 45% at 92% 15%, rgba(0, 87, 155, 0.08), transparent 60%),
                var(--canvas);
        }
        a { color: inherit; text-decoration: none; }
        .topbar {
            position: sticky;
            top: 0;
            z-index: 20;
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            background: rgba(255, 255, 255, 0.82);
            border-bottom: 1px solid rgba(225, 233, 243, 0.9);
        }
        .topbar-inner, .hero {
            width: min(100% - 2.5rem, 1180px);
            margin-inline: auto;
        }
        .topbar-inner {
            min-height: 68px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 14px;
            font-weight: 700;
            font-size: 0.98rem;
            letter-spacing: -0.02em;
        }
        .brand img { display: block; width: 78px; height: auto; }
        .brand-divider {
            padding-left: 14px;
            border-left: 1px solid var(--line);
            color: var(--ink);
        }
        .nav-actions { display: flex; align-items: center; gap: 0.65rem; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 42px;
            padding: 0.55rem 1.1rem;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 600;
            border: 1px solid transparent;
            transition: background-color 160ms ease, border-color 160ms ease, transform 160ms ease, box-shadow 160ms ease;
        }
        .btn-ghost {
            color: var(--sub);
            border-color: var(--line);
            background: rgba(255, 255, 255, 0.75);
        }
        .btn-ghost:hover { color: var(--brand); border-color: #bfd3ea; background: #fff; }
        .btn-primary {
            background: var(--brand);
            color: #fff;
            box-shadow: 0 1px 2px rgba(7, 34, 67, 0.12), 0 6px 16px -4px rgba(0, 87, 155, 0.32);
        }
        .btn-primary:hover { background: var(--brand-deep); transform: translateY(-1px); }
        .hero {
            flex: 1;
            display: grid;
            grid-template-columns: minmax(0, 1.08fr) minmax(0, 0.92fr);
            align-items: center;
            gap: clamp(2rem, 5vw, 4.5rem);
            padding: clamp(2.5rem, 6vh, 4.5rem) 0;
        }
        .hero-copy h1 {
            margin: 0;
            font-size: clamp(2.1rem, 4.4vw, 3.35rem);
            line-height: 1.08;
            letter-spacing: -0.04em;
            color: var(--ink);
            text-wrap: balance;
        }
        .hero-lead {
            margin: 1.15rem 0 2rem;
            font-size: clamp(1rem, 1.5vw, 1.12rem);
            color: var(--sub);
            max-width: 52ch;
            line-height: 1.6;
        }
        .portal-cards {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1rem;
        }
        .portal-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 1rem;
            padding: 1.35rem;
            border-radius: 16px;
            background: var(--card);
            border: 1px solid var(--line);
            box-shadow: 0 1px 2px rgba(11, 27, 46, 0.04), 0 12px 28px -12px rgba(11, 27, 46, 0.09);
            transition: border-color 180ms ease, transform 180ms ease, box-shadow 180ms ease;
        }
        .portal-card:hover {
            border-color: #9dc2e8;
            transform: translateY(-2px);
            box-shadow: 0 14px 32px -10px rgba(0, 87, 155, 0.16);
        }
        .portal-card.featured {
            background: linear-gradient(145deg, var(--brand) 0%, var(--brand-deep) 100%);
            border-color: transparent;
            color: #fff;
        }
        .portal-card.featured p { color: rgba(226, 240, 255, 0.86); }
        .portal-icon {
            width: 40px;
            height: 40px;
            border-radius: 11px;
            display: grid;
            place-items: center;
            background: var(--tint);
            color: var(--brand);
        }
        .portal-card.featured .portal-icon {
            background: rgba(255, 255, 255, 0.14);
            color: #fff;
        }
        .portal-card h2 {
            margin: 0.75rem 0 0.35rem;
            font-size: 1.08rem;
            font-weight: 700;
            letter-spacing: -0.02em;
        }
        .portal-card p {
            margin: 0;
            font-size: 0.88rem;
            color: var(--sub);
            line-height: 1.5;
        }
        .portal-link {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.88rem;
            font-weight: 700;
            color: var(--brand);
        }
        .portal-card.featured .portal-link { color: #fff; }
        .showcase {
            position: relative;
            border-radius: 22px;
            padding: 1.75rem;
            background: var(--card);
            border: 1px solid var(--line);
            box-shadow: 0 24px 56px -18px rgba(7, 34, 67, 0.14), 0 2px 6px rgba(7, 34, 67, 0.04);
        }
        .showcase-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding-bottom: 1.1rem;
            border-bottom: 1px solid var(--line);
            margin-bottom: 1.2rem;
        }
        .showcase-head h3 {
            margin: 0;
            font-size: 0.98rem;
            font-weight: 700;
            letter-spacing: -0.015em;
        }
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.65rem;
            border-radius: 999px;
            background: #e6f6ef;
            color: #0f6b56;
            font-size: 0.78rem;
            font-weight: 600;
        }
        .pill::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #10b981;
        }
        .flow-list {
            display: grid;
            gap: 0.9rem;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        .flow-item {
            display: grid;
            grid-template-columns: 36px minmax(0, 1fr);
            gap: 0.9rem;
            align-items: start;
            padding: 0.95rem 1rem;
            border-radius: 14px;
            background: var(--canvas);
            border: 1px solid #e7eef6;
        }
        .flow-num {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: grid;
            place-items: center;
            background: #fff;
            border: 1px solid var(--line);
            color: var(--brand);
            font-weight: 700;
            font-size: 0.88rem;
            font-variant-numeric: tabular-nums;
        }
        .flow-item strong {
            display: block;
            font-size: 0.93rem;
            color: var(--ink);
            margin-bottom: 0.15rem;
        }
        .flow-item span {
            display: block;
            font-size: 0.84rem;
            color: var(--sub);
        }
        .footer {
            width: min(100% - 2.5rem, 1180px);
            margin-inline: auto;
            padding: 1.25rem 0 2rem;
            border-top: 1px solid var(--line);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            font-size: 0.84rem;
            color: var(--sub);
        }
        @media (max-width: 900px) {
            .hero { grid-template-columns: 1fr; padding-top: 2rem; }
        }
        @media (max-width: 600px) {
            .topbar-inner, .hero, .footer { width: calc(100% - 2rem); }
            .portal-cards { grid-template-columns: 1fr; }
            .nav-actions .btn-ghost { display: none; }
            .footer { flex-direction: column; align-items: flex-start; }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a href="{{ url('/') }}" class="brand">
                <img src="{{ asset('images/brand/otsuka.png') }}" alt="Otsuka" width="78" height="34">
                <span class="brand-divider">Training SME</span>
            </a>
            <nav class="nav-actions" aria-label="Akses portal">
                <a href="{{ route('login') }}" class="btn btn-primary">Masuk</a>
            </nav>
        </div>
    </header>

    <main class="hero">
        <section class="hero-copy">
            <h1>Platform pelatihan SME yang terstruktur dari materi hingga evaluasi.</h1>
            <p class="hero-lead">
                Kelola batch pelatihan, kehadiran SME, persetujuan materi berversi, serta akses modul belajar dan post-test peserta dalam satu sistem internal yang teraudit.
            </p>

            <div class="portal-cards">
                <a href="{{ route('login') }}" class="portal-card featured">
                    <div>
                        <div class="portal-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                        </div>
                        <h2>Portal Member</h2>
                        <p>Baca materi pelatihan yang disetujui HR dan kerjakan post-test langsung dari perangkat Anda.</p>
                    </div>
                    <span class="portal-link">Buka portal member</span>
                </a>

                <a href="{{ route('login') }}" class="portal-card">
                    <div>
                        <div class="portal-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>
                        </div>
                        <h2>Kelola Training</h2>
                        <p>Atur batch training, catat kehadiran SME, unggah dan tinjau materi, serta pantau hasil dan audit.</p>
                    </div>
                    <span class="portal-link">Masuk ke Training SME</span>
                </a>
            </div>
        </section>

        <aside class="showcase" aria-label="Alur pelatihan SME">
            <div class="showcase-head">
                <h3>Alur kerja terintegrasi</h3>
                <span class="pill">Fase 1 aktif</span>
            </div>
            <ol class="flow-list">
                <li class="flow-item">
                    <span class="flow-num">1</span>
                    <div>
                        <strong>Penjadwalan &amp; kehadiran SME</strong>
                        <span>HR menetapkan batch, SME pendamping, peserta, dan mencatat kehadiran lengkap dengan riwayat jadwal ulang.</span>
                    </div>
                </li>
                <li class="flow-item">
                    <span class="flow-num">2</span>
                    <div>
                        <strong>Materi berversi &amp; persetujuan HR</strong>
                        <span>SME mengunggah PDF atau PowerPoint setelah hadir. Setiap revisi tersimpan rapi sebelum disetujui HR.</span>
                    </div>
                </li>
                <li class="flow-item">
                    <span class="flow-num">3</span>
                    <div>
                        <strong>Belajar mandiri, post-test &amp; audit</strong>
                        <span>Peserta membaca materi terproteksi, mengerjakan post-test terukur, dan seluruh perubahan terekam di log audit.</span>
                    </div>
                </li>
            </ol>
        </aside>
    </main>

    <footer class="footer">
        <span>Otsuka · Sistem Manajemen Training SME</span>
        <span>Akses internal karyawan &amp; tim HR</span>
    </footer>
</body>
</html>
