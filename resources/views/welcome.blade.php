@php
    use App\Enums\TrainingRole;

    $hasVite = file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'));

    $user = auth()->user();
    $homeUrl = route('login');
    $navActionLabel = 'Masuk';
    $heroActionLabel = 'Masuk ke Portal';
    $workspaceUrl = null;

    if ($user !== null) {
        $navActionLabel = 'Buka portal';

        if ($user->role === TrainingRole::SuperAdmin) {
            $homeUrl = route('filament.admin.pages.dashboard');
            $navActionLabel = 'Dasbor';
            $heroActionLabel = 'Buka Panel Admin';
        } elseif ($user->role === TrainingRole::Manager) {
            $homeUrl = route('member.team');
            $navActionLabel = 'Tim saya';
            $heroActionLabel = 'Lihat Daftar Tim';
        } else {
            $homeUrl = route('member.index');
            $navActionLabel = 'Training';
            $heroActionLabel = 'Buka Training Saya';

            if ($user->role?->canManageTraining()) {
                $workspaceUrl = url('/member/kelola');
            }
        }
    }

    $tickerItems = [
        'Portal pelatihan internal PT Otsuka Indonesia',
        'Masuk satu akun untuk seluruh peran',
        'Materi berversi dengan persetujuan HR',
        'Post-test otomatis dan siap dipasang di ponsel',
    ];
@endphp
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Training SME | PT Otsuka Indonesia</title>
    <meta name="description" content="Portal pelatihan internal SME PT Otsuka Indonesia untuk akses materi terverifikasi HR, kehadiran SME, dan post-test otomatis.">
    <meta name="theme-color" content="#0b5fd7">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=otsuka">
    <link rel="manifest" href="/member.webmanifest">
    <link rel="apple-touch-icon" href="/images/pwa/training-sme-180.png">
    @if ($hasVite)
        @vite(['resources/css/app.css'])
    @endif
    <script>
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            document.documentElement.classList.add('js-anim');
        }
    </script>
    <style>
        html {
            color-scheme: light;
            -webkit-tap-highlight-color: rgba(11, 95, 215, 0.14);
        }
        @media (pointer: fine) {
            html {
                overscroll-behavior: none;
            }
        }
        @keyframes ticker-scroll {
            from {
                transform: translate3d(0, 0, 0);
            }
            to {
                transform: translate3d(-50%, 0, 0);
            }
        }
        @keyframes hero-photo-in {
            from {
                opacity: 0.88;
                transform: scale(1.045);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }
        @keyframes hero-nav-in {
            from {
                opacity: 0;
                transform: translate3d(0, -14px, 0);
            }
            to {
                opacity: 1;
                transform: translate3d(0, 0, 0);
            }
        }
        @keyframes hero-rise {
            from {
                opacity: 0;
                transform: translate3d(0, 18px, 0);
            }
            to {
                opacity: 1;
                transform: translate3d(0, 0, 0);
            }
        }
        @keyframes hero-cta-in {
            from {
                opacity: 0;
                transform: translate3d(0, 14px, 0) scale(0.97);
            }
            to {
                opacity: 1;
                transform: translate3d(0, 0, 0) scale(1);
            }
        }
        .hero-photo-anim {
            animation: hero-photo-in 1150ms cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        .hero-nav-anim {
            animation: hero-nav-in 600ms cubic-bezier(0.22, 1, 0.36, 1) 60ms both;
        }
        .hero-title-anim {
            animation: hero-rise 680ms cubic-bezier(0.22, 1, 0.36, 1) 140ms both;
        }
        .hero-sub-anim {
            animation: hero-rise 680ms cubic-bezier(0.22, 1, 0.36, 1) 230ms both;
        }
        .hero-cta-anim {
            animation: hero-cta-in 620ms cubic-bezier(0.22, 1, 0.36, 1) 320ms both;
        }
        /* Scroll-triggered reveals (progressive enhancement via .js-anim) */
        .js-anim [data-reveal] {
            opacity: 0;
            transform: translate3d(0, 22px, 0);
            transition: opacity 720ms cubic-bezier(0.22, 1, 0.36, 1), transform 720ms cubic-bezier(0.22, 1, 0.36, 1);
            transition-delay: var(--reveal-delay, 0ms);
        }
        .js-anim [data-reveal].is-visible {
            opacity: 1;
            transform: translate3d(0, 0, 0);
        }
        .js-anim [data-reveal].is-revealed {
            transition: transform 280ms cubic-bezier(0.22, 1, 0.36, 1);
            transition-delay: 0ms;
        }
        @media (hover: hover) {
            .flow-card:hover {
                transform: translate3d(0, -5px, 0) !important;
            }
        }
        .js-anim .progress-fill-anim {
            transform-origin: left center;
            transform: scaleX(0.2);
            transition: transform 950ms cubic-bezier(0.22, 1, 0.36, 1) 220ms;
        }
        .js-anim .is-visible .progress-fill-anim {
            transform: scaleX(1);
        }
        /* Smooth dropdown panel */
        .pill-menu-panel {
            transform-origin: top left;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transform: translate3d(0, -8px, 0) scale(0.97);
            transition: opacity 180ms cubic-bezier(0.22, 1, 0.36, 1), transform 220ms cubic-bezier(0.22, 1, 0.36, 1), visibility 0ms linear 220ms;
        }
        .pill-menu-panel.is-open {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
            transform: translate3d(0, 0, 0) scale(1);
            transition: opacity 180ms cubic-bezier(0.22, 1, 0.36, 1), transform 240ms cubic-bezier(0.22, 1, 0.36, 1), visibility 0ms linear 0ms;
        }
        /* Hamburger to X micro-transition */
        .burger-line {
            transform-box: fill-box;
            transform-origin: center;
            transition: transform 220ms cubic-bezier(0.22, 1, 0.36, 1), opacity 160ms ease;
        }
        #pill-menu-btn[aria-expanded="true"] .burger-top {
            transform: translateY(5px) rotate(45deg);
        }
        #pill-menu-btn[aria-expanded="true"] .burger-mid {
            opacity: 0;
        }
        #pill-menu-btn[aria-expanded="true"] .burger-bot {
            transform: translateY(-5px) rotate(-45deg);
        }
        .ticker-track {
            display: flex;
            width: max-content;
            animation: ticker-scroll 38s linear infinite;
        }
        .ticker-shell:hover .ticker-track {
            animation-play-state: paused;
        }
        .hero-arc {
            position: absolute;
            left: 50%;
            bottom: 0;
            width: min(96%, 1380px);
            height: 112%;
            transform: translateX(-50%);
            border-radius: 9999px;
            border: 1px solid rgba(255, 255, 255, 0.24);
            pointer-events: none;
            mask-image: linear-gradient(to bottom, transparent 24%, black 52%, black 100%);
            -webkit-mask-image: linear-gradient(to bottom, transparent 24%, black 52%, black 100%);
        }
        @media (max-width: 639px) {
            .hero-arc {
                width: 118%;
                mask-image: linear-gradient(to bottom, transparent 42%, black 68%, black 100%);
                -webkit-mask-image: linear-gradient(to bottom, transparent 42%, black 68%, black 100%);
            }
        }
        .hero-text-scrim {
            background:
                radial-gradient(ellipse 68% 48% at 50% 82%, rgba(7, 24, 46, 0.58), transparent 72%),
                linear-gradient(to bottom, rgba(7, 24, 46, 0.04) 0%, rgba(7, 24, 46, 0.02) 44%, rgba(7, 24, 46, 0.58) 72%, rgba(7, 24, 46, 0.84) 100%);
        }
        @media (prefers-reduced-motion: reduce) {
            html {
                scroll-behavior: auto;
            }
            .hero-photo-anim,
            .hero-nav-anim,
            .hero-title-anim,
            .hero-sub-anim,
            .hero-cta-anim,
            .ticker-track {
                animation: none;
            }
            .js-anim [data-reveal],
            .js-anim .progress-fill-anim {
                opacity: 1;
                transform: none;
                transition: none;
            }
            .pill-menu-panel,
            .burger-line,
            .flow-card {
                transition: none;
            }
            .flow-card:hover {
                transform: none !important;
            }
            .ticker-track {
                width: 100%;
                justify-content: center;
            }
            .ticker-duplicate {
                display: none;
            }
        }
    </style>
</head>
<body class="min-h-dvh bg-white font-sans text-ink antialiased selection:bg-otsuka-vibrant/15 selection:text-ink flex flex-col">
    <a
        href="#utama"
        class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-full focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-ink focus:shadow-lg focus:ring-2 focus:ring-otsuka-vibrant"
    >
        Lewati ke isi utama
    </a>

    {{-- Top slim announcement bar --}}
    <div class="ticker-shell relative z-30 h-8 w-full overflow-hidden bg-otsuka-vibrant text-[12px] font-medium text-white/95">
        <div class="ticker-track flex h-full items-center">
            <div class="flex shrink-0 items-center gap-7 pr-7">
                @foreach ($tickerItems as $item)
                    <span class="whitespace-nowrap">{{ $item }}</span>
                    <span class="h-1 w-1 shrink-0 rounded-full bg-white/55" aria-hidden="true"></span>
                @endforeach
            </div>
            <div class="ticker-duplicate flex shrink-0 items-center gap-7 pr-7" aria-hidden="true">
                @foreach ($tickerItems as $item)
                    <span class="whitespace-nowrap">{{ $item }}</span>
                    <span class="h-1 w-1 shrink-0 rounded-full bg-white/55"></span>
                @endforeach
            </div>
        </div>
    </div>

    <main id="utama" tabindex="-1" class="flex-1 focus:outline-none">
        {{-- Full-bleed rounded-bottom hero with floating white pill navbar --}}
        <section class="relative mx-auto flex min-h-[620px] h-[min(calc(100dvh-130px),665px)] w-full flex-col overflow-hidden rounded-b-[28px] bg-[#16365c] sm:rounded-b-[38px]">
            <img
                src="{{ asset('images/landing-hero.jpg') }}"
                alt="Tiga karyawan PT Otsuka Indonesia berjalan bersama di area kampus kantor yang cerah"
                width="1344"
                height="756"
                fetchpriority="high"
                class="hero-photo-anim absolute inset-x-0 -top-20 h-[calc(100%+5rem)] w-full object-cover object-[50%_50%] sm:inset-0 sm:h-full sm:object-[50%_94%]"
            >
            <div class="hero-text-scrim pointer-events-none absolute inset-0" aria-hidden="true"></div>
            <div class="hero-arc" aria-hidden="true"></div>

            {{-- Floating centered pill navbar --}}
            <header class="hero-nav-anim relative z-20 mx-auto mt-4 w-[calc(100%-1.5rem)] max-w-[540px] sm:mt-6">
                <nav
                    aria-label="Navigasi utama"
                    class="flex items-center justify-between gap-2 rounded-full bg-white/95 py-1.5 pr-1.5 pl-2.5 shadow-[0_10px_30px_rgba(7,24,46,0.14)] ring-1 ring-slate-900/5 backdrop-blur-md sm:pl-3.5"
                >
                    <button
                        type="button"
                        id="pill-menu-btn"
                        aria-expanded="false"
                        aria-controls="pill-menu-panel"
                        class="inline-flex h-9 touch-manipulation items-center gap-2 rounded-full px-3 text-[13.5px] font-medium text-ink transition-colors duration-150 hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-otsuka-vibrant"
                    >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                            <line class="burger-line burger-top" x1="4" y1="7" x2="20" y2="7" />
                            <line class="burger-line burger-mid" x1="4" y1="12" x2="20" y2="12" />
                            <line class="burger-line burger-bot" x1="4" y1="17" x2="20" y2="17" />
                        </svg>
                        <span>Menu</span>
                    </button>

                    <a
                        href="{{ url('/') }}"
                        class="inline-flex min-w-0 items-center gap-2 rounded-full px-1.5 py-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-otsuka-vibrant"
                    >
                        <img
                            src="{{ asset('images/brand/otsuka.png') }}"
                            alt="Otsuka"
                            width="55"
                            height="24"
                            class="block h-5 w-auto shrink-0 sm:h-6"
                        >
                        <span class="hidden truncate pt-0.5 text-[14px] font-bold tracking-[-0.025em] text-ink sm:inline">Training SME</span>
                    </a>

                    <div class="flex items-center gap-1">
                        @if ($user === null)
                            <a
                                href="#alur"
                                class="hidden h-9 items-center rounded-full px-3 text-[13.5px] font-medium text-slate-600 transition-colors duration-150 hover:bg-slate-100 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-otsuka-vibrant sm:inline-flex"
                            >
                                Alur
                            </a>
                        @elseif ($workspaceUrl !== null)
                            <a
                                href="{{ $workspaceUrl }}"
                                class="hidden h-9 items-center rounded-full px-3 text-[13.5px] font-medium text-slate-600 transition-colors duration-150 hover:bg-slate-100 hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-otsuka-vibrant sm:inline-flex"
                            >
                                Kelola
                            </a>
                        @endif

                        <a
                            href="{{ $homeUrl }}"
                            class="inline-flex h-9 touch-manipulation items-center justify-center rounded-full bg-otsuka-vibrant px-4.5 text-[13.5px] font-medium text-white transition-colors duration-150 hover:bg-otsuka-vibrant-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-otsuka-vibrant sm:px-5"
                        >
                            {{ $navActionLabel }}
                        </a>
                    </div>
                </nav>

                {{-- Dropdown popover panel --}}
                <div
                    id="pill-menu-panel"
                    aria-hidden="true"
                    inert
                    class="pill-menu-panel absolute top-[calc(100%+10px)] left-0 w-full max-w-[260px] rounded-2xl bg-white p-2 shadow-[0_18px_40px_rgba(7,24,46,0.18)] ring-1 ring-slate-200/90"
                >
                    <a href="#alur" class="menu-close-link flex items-center justify-between rounded-xl px-3.5 py-2.5 text-sm font-medium text-ink transition-colors duration-150 hover:bg-slate-100">
                        <span>Alur pelatihan</span>
                        <span class="text-xs text-slate-400">3 tahap</span>
                    </a>
                    <a href="#peran" class="menu-close-link flex items-center justify-between rounded-xl px-3.5 py-2.5 text-sm font-medium text-ink transition-colors duration-150 hover:bg-slate-100">
                        <span>Peran &amp; akses</span>
                    </a>
                    <div class="my-1.5 h-px bg-slate-100" role="separator"></div>
                    @if ($user === null)
                        <a href="{{ route('member.recovery.request') }}" class="menu-close-link block rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-600 transition-colors duration-150 hover:bg-slate-100 hover:text-ink">
                            Lupa kata sandi?
                        </a>
                    @elseif ($workspaceUrl !== null)
                        <a href="{{ $workspaceUrl }}" class="menu-close-link block rounded-xl px-3.5 py-2.5 text-sm font-medium text-slate-600 transition-colors duration-150 hover:bg-slate-100 hover:text-ink">
                            Kelola Training
                        </a>
                    @endif
                </div>
            </header>

            {{-- Centered headline, copy, and white pill CTA --}}
            <div class="relative z-10 mx-auto mt-auto w-full max-w-[780px] px-6 pb-9 text-center sm:pb-11">
                <h1 class="hero-title-anim mx-auto max-w-[16ch] text-balance text-[clamp(2.1rem,4.7vw,3.85rem)] font-semibold leading-[1.06] tracking-[-0.035em] text-white [text-shadow:0_2px_22px_rgba(7,24,46,0.42)]">
                    Kembangkan keahlian yang menggerakkan tim.
                </h1>
                <p class="hero-sub-anim mx-auto mt-3.5 max-w-[50ch] text-pretty text-[14px] leading-[1.58] text-white/92 sm:text-[15.5px] [text-shadow:0_1px_12px_rgba(7,24,46,0.48)]">
                    Satu portal internal <span translate="no">PT&nbsp;Otsuka&nbsp;Indonesia</span> untuk akses materi terverifikasi HR, kehadiran SME, dan post-test otomatis.
                </p>
                <div class="hero-cta-anim mt-6 flex justify-center">
                    <a
                        href="{{ $homeUrl }}"
                        class="inline-flex h-11.5 touch-manipulation items-center justify-center rounded-full bg-white px-7 text-[14px] font-semibold text-ink shadow-[0_10px_28px_rgba(7,24,46,0.22)] transition-[background-color,transform] duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] hover:-translate-y-0.5 hover:bg-slate-50 active:translate-y-0 active:scale-[0.98] focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-white sm:h-12 sm:px-8 sm:text-[14.5px] motion-reduce:transition-none"
                    >
                        {{ $heroActionLabel }}
                    </a>
                </div>
            </div>
        </section>

        {{-- Centered roles strip (mirrors Knoova's airy partner strip with real internal roles) --}}
        <section data-reveal aria-label="Peran yang didukung" class="mx-auto w-full max-w-[1120px] px-6 py-12 text-center sm:py-16">
            <p class="text-[13px] font-medium text-slate-500">
                Terhubung untuk seluruh peran di <span translate="no">PT&nbsp;Otsuka&nbsp;Indonesia</span>
            </p>
            <div class="mt-7 flex flex-wrap items-center justify-center gap-x-8 gap-y-4 sm:gap-x-14">
                <span class="inline-flex items-center gap-2 text-[14.5px] font-semibold tracking-[-0.01em] text-slate-400">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    Super Admin
                </span>
                <span class="inline-flex items-center gap-2 text-[15.5px] font-semibold tracking-[-0.015em] text-slate-500">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h20"/><path d="M21 3v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V3"/><path d="m7 21 5-5 5 5"/></svg>
                    SME Pendamping
                </span>
                <span class="inline-flex items-center gap-2 text-[18px] font-bold tracking-[-0.025em] text-ink">
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                    Member
                </span>
                <span class="inline-flex items-center gap-2 text-[15.5px] font-semibold tracking-[-0.015em] text-slate-500">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/></svg>
                    HR Admin
                </span>
                <span class="inline-flex items-center gap-2 text-[14.5px] font-semibold tracking-[-0.01em] text-slate-400">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    Atasan
                </span>
            </div>
        </section>

        {{-- Centered 3-card showcase matching Knoova's clean card rhythm --}}
        <section id="alur" class="scroll-mt-10 mx-auto w-full max-w-[1160px] px-6 pt-8 pb-20 sm:px-10 sm:pt-12 sm:pb-24">
            <div data-reveal class="mx-auto max-w-[540px] text-center">
                <h2 class="text-balance text-[clamp(1.9rem,3.9vw,3rem)] font-semibold leading-[1.09] tracking-[-0.035em] text-ink">
                    Alur pelatihan dalam satu pintu
                </h2>
                <p class="mt-3.5 text-pretty text-[15px] leading-[1.6] text-slate-500">
                    Setiap tahap dari penjadwalan hingga audit terhubung rapi tanpa perlu berpindah aplikasi.
                </p>
            </div>

            <ol class="mt-12 grid grid-cols-1 gap-6 md:grid-cols-3">
                {{-- Card 1: Batch & Kehadiran --}}
                <li data-reveal style="--reveal-delay: 0ms" class="flow-card group flex flex-col rounded-[24px] bg-[#f4f6fa] p-6 ring-1 ring-slate-200/70 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]">
                    <div class="relative flex h-44 flex-col justify-between overflow-hidden rounded-[16px] bg-white p-4 ring-1 ring-slate-200/70" aria-hidden="true">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-ink">Batch Orientasi GMP</span>
                            <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700">Hadir</span>
                        </div>
                        <div class="space-y-2">
                            <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-[11.5px]">
                                <span class="text-slate-600">Jadwal ulang SME</span>
                                <span class="font-semibold tabular-nums text-ink">Maks. 2 kali</span>
                            </div>
                            <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-[11.5px]">
                                <span class="text-slate-600">Rekap kehadiran</span>
                                <span class="font-semibold text-otsuka-vibrant">Ekspor Excel</span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-6">
                        <span class="text-xs font-semibold tabular-nums text-otsuka-vibrant">Tahap 1</span>
                        <h3 class="mt-1.5 text-[18px] font-semibold tracking-[-0.02em] text-ink">Penjadwalan &amp; kehadiran SME</h3>
                        <p class="mt-2 text-sm leading-[1.6] text-slate-600 text-pretty">
                            HR menetapkan batch, SME pendamping, dan peserta. Kehadiran dicatat lengkap beserta riwayat jadwal ulang.
                        </p>
                    </div>
                </li>

                {{-- Card 2: Center featured card with tilted cobalt plate --}}
                <li data-reveal style="--reveal-delay: 90ms" class="flow-card group flex flex-col rounded-[24px] bg-[#f4f6fa] p-6 ring-1 ring-slate-200/70 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]">
                    <div class="relative flex h-44 items-center justify-center overflow-hidden rounded-[16px] bg-white p-5 ring-1 ring-slate-200/70" aria-hidden="true">
                        <div class="w-full max-w-[230px] -rotate-2 rounded-2xl bg-otsuka-vibrant p-4 text-white shadow-[0_14px_30px_-6px_rgba(11,95,215,0.42)] transition-transform duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:rotate-0 group-hover:scale-[1.03] motion-reduce:transition-none">
                            <div class="flex items-center justify-between text-[11px] text-white/80">
                                <span>Versi 2</span>
                                <span>PDF &amp; PPTX</span>
                            </div>
                            <p class="mt-2.5 text-[14px] font-semibold leading-snug">Modul Pengendalian Dokumen Kerja</p>
                            <div class="mt-3.5 inline-flex items-center gap-1.5 rounded-full bg-white/16 px-2.5 py-0.5 text-[11px] font-medium text-white">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>
                                Disetujui HR
                            </div>
                        </div>
                    </div>
                    <div class="mt-6">
                        <span class="text-xs font-semibold tabular-nums text-otsuka-vibrant">Tahap 2</span>
                        <h3 class="mt-1.5 text-[18px] font-semibold tracking-[-0.02em] text-ink">Materi berversi &amp; review HR</h3>
                        <p class="mt-2 text-sm leading-[1.6] text-slate-600 text-pretty">
                            Setelah tercatat hadir, SME mengunggah PDF atau PowerPoint per modul. Setiap revisi dan catatan HR tersimpan utuh.
                        </p>
                    </div>
                </li>

                {{-- Card 3: Belajar, Post-test & Audit --}}
                <li data-reveal style="--reveal-delay: 180ms" class="flow-card group flex flex-col rounded-[24px] bg-[#f4f6fa] p-6 ring-1 ring-slate-200/70 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]">
                    <div class="relative flex h-44 flex-col justify-between overflow-hidden rounded-[16px] bg-white p-4 ring-1 ring-slate-200/70" aria-hidden="true">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-ink">Post-test Modul 1</span>
                            <span class="text-xs font-semibold tabular-nums text-otsuka-vibrant">8 / 10</span>
                        </div>
                        <div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                                <div class="progress-fill-anim h-full w-4/5 rounded-full bg-otsuka-vibrant"></div>
                            </div>
                            <div class="mt-2.5 flex items-center justify-between text-[11px] text-slate-500">
                                <span>Nilai lulus 70</span>
                                <span class="tabular-nums">Maks. 3 percobaan</span>
                            </div>
                        </div>
                        <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-[11.5px]">
                            <span class="text-slate-600">Jejak perubahan</span>
                            <span class="font-semibold text-ink">Log audit aktif</span>
                        </div>
                    </div>
                    <div class="mt-6">
                        <span class="text-xs font-semibold tabular-nums text-otsuka-vibrant">Tahap 3</span>
                        <h3 class="mt-1.5 text-[18px] font-semibold tracking-[-0.02em] text-ink">Belajar, post-test &amp; audit</h3>
                        <p class="mt-2 text-sm leading-[1.6] text-slate-600 text-pretty">
                            Peserta membaca materi di portal, mengerjakan tes per modul atau akhir, dan semua perubahan terekam di log audit.
                        </p>
                    </div>
                </li>
            </ol>
        </section>

        {{-- Compact role-routing summary (reflects real 1-path login) --}}
        <section id="peran" class="scroll-mt-10 mx-auto w-full max-w-[1160px] px-6 pb-20 sm:px-10">
            <div data-reveal class="rounded-[28px] bg-[#f4f6fa] px-6 py-10 ring-1 ring-slate-200/70 sm:px-10 sm:py-12">
                <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div class="max-w-[50ch]">
                        <h2 class="text-balance text-[1.5rem] font-semibold tracking-[-0.03em] text-ink sm:text-[1.85rem]">
                            Satu login, langsung ke ruang kerja Anda
                        </h2>
                        <p class="mt-2 text-sm leading-[1.6] text-slate-600 sm:text-[15px]">
                            Masuk dengan email dan kata sandi karyawan. Sistem otomatis mengarahkan halaman sesuai peran dan dapat dipasang di ponsel sebagai aplikasi web.
                        </p>
                    </div>
                    <a
                        href="{{ $homeUrl }}"
                        class="inline-flex h-11 shrink-0 touch-manipulation items-center justify-center rounded-full bg-ink px-6 text-sm font-medium text-white transition-colors duration-150 hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ink"
                    >
                        {{ $heroActionLabel }}
                    </a>
                </div>

                <div class="mt-8 grid grid-cols-1 gap-6 border-t border-slate-200/90 pt-8 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <h3 class="text-sm font-semibold text-ink">Member</h3>
                        <p class="mt-1 text-[13.5px] leading-[1.55] text-slate-600">Buka Training Saya, baca modul disetujui, dan kerjakan post-test sebelum tenggat.</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-ink">HR Admin &amp; SME</h3>
                        <p class="mt-1 text-[13.5px] leading-[1.55] text-slate-600">Akses Kelola Training untuk batch, materi, soal PDF, kehadiran, dan data transisi.</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-ink">Atasan</h3>
                        <p class="mt-1 text-[13.5px] leading-[1.55] text-slate-600">Pantau daftar anggota tim beserta departemen dan jabatannya di satu halaman.</p>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-ink">Super Admin</h3>
                        <p class="mt-1 text-[13.5px] leading-[1.55] text-slate-600">Kelola direktori akun, impor karyawan Excel, backup data, dan log audit sistem.</p>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200/80 bg-white">
        <div class="mx-auto flex w-full max-w-[1160px] flex-col items-start justify-between gap-4 px-6 py-7 text-[13px] text-slate-500 sm:flex-row sm:items-center sm:px-10">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/brand/otsuka.png') }}" alt="Otsuka" width="55" height="24" class="block h-5 w-auto" loading="lazy">
                <span translate="no">PT&nbsp;Otsuka&nbsp;Indonesia</span>
            </div>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
                <a href="#alur" class="transition-colors duration-150 hover:text-ink">Alur pelatihan</a>
                <a href="#peran" class="transition-colors duration-150 hover:text-ink">Peran &amp; akses</a>
                @if ($user === null)
                    <a href="{{ route('member.recovery.request') }}" class="transition-colors duration-150 hover:text-ink">Lupa kata sandi?</a>
                @endif
                <a href="{{ $homeUrl }}" class="font-medium text-ink transition-colors duration-150 hover:text-otsuka-vibrant">{{ $navActionLabel }}</a>
            </div>
        </div>
    </footer>

    <script>
        (() => {
            const button = document.getElementById('pill-menu-btn');
            const panel = document.getElementById('pill-menu-panel');

            if (button && panel) {
                let isOpen = false;

                function setOpen(open) {
                    isOpen = open;
                    button.setAttribute('aria-expanded', open ? 'true' : 'false');
                    panel.classList.toggle('is-open', open);
                    panel.setAttribute('aria-hidden', open ? 'false' : 'true');
                    panel.inert = !open;
                }

                button.addEventListener('click', (event) => {
                    event.stopPropagation();
                    setOpen(!isOpen);
                });

                panel.querySelectorAll('.menu-close-link').forEach((link) => {
                    link.addEventListener('click', () => setOpen(false));
                });

                document.addEventListener('click', (event) => {
                    if (isOpen && !panel.contains(event.target) && !button.contains(event.target)) {
                        setOpen(false);
                    }
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && isOpen) {
                        setOpen(false);
                        button.focus();
                    }
                });
            }

            const reveals = document.querySelectorAll('[data-reveal]');
            if (reveals.length === 0) return;

            if (!document.documentElement.classList.contains('js-anim') || !('IntersectionObserver' in window)) {
                reveals.forEach((el) => el.classList.add('is-visible'));
                return;
            }

            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        const target = entry.target;
                        target.classList.add('is-visible');
                        target.addEventListener('transitionend', () => target.classList.add('is-revealed'), { once: true });
                        observer.unobserve(target);
                    }
                });
            }, { threshold: 0.14, rootMargin: '0px 0px -40px 0px' });

            reveals.forEach((el) => observer.observe(el));
        })();
    </script>
</body>
</html>
