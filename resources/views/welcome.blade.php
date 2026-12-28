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
        'Belajar sesuai urutan modul',
        'Materi berstandar industri dan komprehensif',
        'Post-test untuk tiap modul dan siap dipasang di ponsel',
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
            .js-anim [data-reveal] {
                opacity: 1;
                transform: none;
                transition: none;
            }
            .pill-menu-panel,
            .burger-line {
                transition: none;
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
                src="{{ asset('images/landing-hero-otsuka-factory.jpg') }}"
                alt="Tiga orang berjalan di depan unit produksi PT Otsuka Indonesia"
                width="1672"
                height="941"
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
                    </a>

                    <div class="flex items-center gap-1">
                        @if ($workspaceUrl !== null)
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
                    <a href="#faq" class="menu-close-link flex items-center justify-between rounded-xl px-3.5 py-2.5 text-sm font-medium text-ink transition-colors duration-150 hover:bg-slate-100">
                        <span>FAQ</span>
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
                <h1 class="hero-title-anim mx-auto whitespace-nowrap text-[clamp(1rem,5.7vw,3.15rem)] font-semibold leading-[1.06] tracking-[-0.035em] text-white [text-shadow:0_2px_22px_rgba(7,24,46,0.42)]">
                    Platform Pelatihan Karyawan
                </h1>
                <p class="hero-sub-anim mx-auto mt-3.5 max-w-[50ch] text-pretty text-[14px] leading-[1.58] text-white/92 sm:text-[15.5px] [text-shadow:0_1px_12px_rgba(7,24,46,0.48)]">
                    Akses pelatihan yang ditugaskan, pelajari materi, dan kerjakan post-test per modul.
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

        <section id="alur" aria-labelledby="alur-title" class="scroll-mt-10 mx-auto w-full max-w-[1160px] px-6 py-16 sm:px-10 sm:py-24">
            <div data-reveal class="mx-auto max-w-[540px] text-center">
                <h2 id="alur-title" class="text-balance text-[clamp(1.9rem,3.9vw,3rem)] font-semibold leading-[1.09] tracking-[-0.035em] text-ink">
                    Alur pelatihan
                </h2>
                <p class="mt-3.5 text-pretty text-[15px] leading-[1.6] text-slate-600">
                    Mulai dari Training Saya dan selesaikan modul sesuai urutan.
                </p>
            </div>

            <ol class="mt-10 grid grid-cols-1 gap-5 lg:grid-cols-3">
                <li data-reveal class="rounded-3xl border border-slate-200 bg-[#f4f6fa] p-4 sm:p-5">
                    <div class="min-h-42 overflow-hidden rounded-xl border border-[#dce5f0] bg-white p-3 text-[#102035]" aria-hidden="true">
                        <p class="text-sm font-semibold">Training Saya</p>
                        <div class="mt-3 rounded-lg border border-[#dce5f0] px-3 py-2.5 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="font-semibold">Pengendalian Dokumen</p>
                                <span class="rounded-full bg-[#f3f7fb] px-2 py-1 text-[11px] font-medium text-slate-600">Belum tes</span>
                            </div>
                            <p class="mt-2 text-[11px] text-slate-600">2 modul tersedia</p>
                            <p class="mt-3 border-t border-[#dce5f0] pt-2 font-semibold text-[#005797]">Buka materi</p>
                        </div>
                    </div>
                    <h3 class="mt-5 text-lg font-semibold tracking-[-0.02em] text-ink">1. Buka training</h3>
                    <p class="mt-2 text-pretty text-sm leading-relaxed text-slate-600">
                        Masuk ke Training Saya, pilih pelatihan yang ditugaskan, lalu klik Buka materi.
                    </p>
                </li>

                <li data-reveal style="--reveal-delay: 90ms" class="rounded-3xl border border-slate-200 bg-[#f4f6fa] p-4 sm:p-5">
                    <div class="min-h-42 overflow-hidden rounded-xl border border-[#dce5f0] bg-white text-[#102035]" aria-hidden="true">
                        <div class="bg-[#101728] p-3">
                            <div class="rounded-lg bg-white px-3 py-2.5 text-xs">
                                <p class="font-semibold">Panduan Pengendalian Dokumen</p>
                                <p class="mt-2 text-[11px] text-slate-600">Cara mengenali versi dokumen kerja.</p>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-100">
                                <span>Sebelumnya</span>
                                <span class="tabular-nums">3 / 3</span>
                                <span>Berikutnya</span>
                            </div>
                        </div>
                        <div class="p-3">
                            <p class="rounded-md bg-[#005797] px-2 py-1.5 text-center text-[11px] font-semibold text-white">Tandai selesai dibaca</p>
                        </div>
                    </div>
                    <h3 class="mt-5 text-lg font-semibold tracking-[-0.02em] text-ink">2. Baca materi modul</h3>
                    <p class="mt-2 text-pretty text-sm leading-relaxed text-slate-600">
                        Mulai dari modul pertama. Buka semua halaman di setiap materi, lalu klik Tandai selesai dibaca.
                    </p>
                </li>

                <li data-reveal style="--reveal-delay: 180ms" class="rounded-3xl border border-slate-200 bg-[#f4f6fa] p-4 sm:p-5">
                    <div class="min-h-42 overflow-hidden rounded-xl border border-[#dce5f0] bg-white text-[#102035]" aria-hidden="true">
                        <p class="border-b border-[#dce5f0] px-3 py-2.5 text-sm font-semibold">Modul training</p>
                        <p class="border-b border-[#dce5f0] bg-[#f3f7fb] px-3 py-2 text-xs font-semibold text-[#005797]">− Modul 1</p>
                        <div class="border-l-2 border-[#005797] bg-[#eaf3fe] px-3 py-2 text-[11px]">
                            <p class="font-semibold text-[#005797]">Pengendalian dokumen</p>
                            <p class="mt-0.5 text-slate-600">Selesai dibaca</p>
                        </div>
                        <div class="px-3 py-2">
                            <p class="rounded-md bg-[#005797] px-2 py-1.5 text-center text-[11px] font-semibold text-white">Mulai post-test modul</p>
                        </div>
                        <div class="flex items-center justify-between gap-2 border-t border-[#dce5f0] px-3 py-2 text-[11px]">
                            <p class="font-semibold">+ Modul 2</p>
                            <span class="font-medium text-slate-600">Terkunci</span>
                        </div>
                    </div>
                    <h3 class="mt-5 text-lg font-semibold tracking-[-0.02em] text-ink">3. Kerjakan post-test</h3>
                    <p class="mt-2 text-pretty text-sm leading-relaxed text-slate-600">
                        Selesaikan bacaan dan ikuti sosialisasi jika diwajibkan. Lulus post-test untuk membuka modul berikutnya.
                    </p>
                </li>
            </ol>
        </section>

        <section id="faq" aria-labelledby="faq-title" class="scroll-mt-10 mx-auto w-full max-w-[1160px] px-6 pb-16 sm:px-10 sm:pb-24">
            <div data-reveal class="grid gap-6 rounded-[28px] border border-slate-200 bg-[#f4f6fa] px-5 py-8 sm:px-8 md:grid-cols-[1fr_2fr] md:gap-10">
                <div>
                    <h2 id="faq-title" class="text-3xl font-semibold tracking-[-0.03em] text-ink">FAQ</h2>
                    <p class="mt-2 text-sm text-slate-600">Pertanyaan umum seputar portal pelatihan.</p>
                </div>
                <div class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white">
                    @foreach ([
                        'Bagaimana cara masuk ke portal?' => 'Klik Masuk, lalu gunakan email dan kata sandi akun karyawan Anda.',
                        'Bagaimana kalau saya lupa kata sandi?' => 'Gunakan Lupa kata sandi? dan masukkan email yang terdaftar. Ikuti tautan pemulihan yang dikirim ke email Anda.',
                        'Kapan saya bisa mulai pelatihan?' => 'Buka Training Saya untuk melihat penugasan dan tanggal mulai. Materi dapat dibuka setelah jadwal mulai dan materi disetujui HR.',
                        'Mengapa post-test atau modul berikutnya terkunci?' => 'Baca semua materi dan tandai selesai. Jika sosialisasi diwajibkan, pastikan kehadiran Anda sudah tercatat. Lulus post-test modul saat ini untuk membuka modul berikutnya.',
                        'Bagaimana cara mengikuti tes ulang?' => 'Jika sosialisasi diwajibkan, ikuti sesi ulang dengan SME dan catat kehadiran sebelum mencoba lagi. Hubungi HR jika kesempatan tes habis atau tenggat sudah lewat.',
                    ] as $question => $answer)
                        <details class="group">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-4 py-4 text-sm font-semibold text-ink hover:bg-slate-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-otsuka-vibrant [&::-webkit-details-marker]:hidden">
                                {{ $question }}
                                <span aria-hidden="true" class="shrink-0 text-base leading-none text-otsuka-vibrant">
                                    <span class="group-open:hidden">+</span>
                                    <span class="hidden group-open:inline">−</span>
                                </span>
                            </summary>
                            <p class="px-4 pb-4 text-sm leading-relaxed text-slate-600">{{ $answer }}</p>
                        </details>
                    @endforeach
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
            <p>All rights reserved.</p>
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

        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/member-sw.js', { scope: '/' }).catch(() => {});
        }
    </script>
</body>
</html>
