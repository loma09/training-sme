@extends('member.layout')

@section('title', 'Training Saya')

@if ($featuredMaterial)
    @push('head')
        @vite('resources/js/member-viewer.js')
    @endpush
@endif

@section('content')
    <header class="page-header">
        <h1>Training Saya</h1>
        <p class="muted">{{ $trainings->total() }} training ditugaskan</p>
    </header>

    <div class="course-grid">
        <section class="course-list @unless($featured) course-list-wide @endunless" aria-labelledby="training-list">
            <h2 id="training-list">Daftar training</h2>
            @forelse ($trainings as $batch)
                <a class="training-row" href="{{ route('member.materials', $batch) }}">
                    <div>
                        <h3>{{ $batch->title }}</h3>
                        <p class="muted">
                            {{ $batch->scheduled_on->locale('id')->translatedFormat('j F Y') }}
                            <span aria-hidden="true">·</span>
                            {{ $batch->materials_count ? $batch->materials_count.' materi' : 'Materi belum tersedia' }}
                        </p>
                    </div>
                    <span class="row-arrow" aria-hidden="true">→</span>
                </a>
            @empty
                <p class="notice">Belum ada training yang ditugaskan kepadamu.</p>
            @endforelse

            @if ($trainings->hasPages())
                <nav class="pager" aria-label="Halaman daftar training">
                    @if ($trainings->previousPageUrl())<a href="{{ $trainings->previousPageUrl() }}">Sebelumnya</a>@endif
                    <span>{{ $trainings->currentPage() }} / {{ $trainings->lastPage() }}</span>
                    @if ($trainings->nextPageUrl())<a href="{{ $trainings->nextPageUrl() }}">Berikutnya</a>@endif
                </nav>
            @endif
        </section>

        @if ($featured && $featuredMaterial)
            <section class="course-preview" aria-labelledby="course-preview-title">
                <h2 id="course-preview-title">Materi siap dibuka</h2>
                <a class="cover-link" href="{{ route('member.materials', ['batch' => $featured, 'materi' => $featuredMaterial->id]) }}">
                    <div class="course-cover" data-course-cover="{{ route('member.pdf', [$featured, $featuredMaterial->id]) }}">
                        <canvas aria-hidden="true" hidden></canvas>
                        <span data-cover-fallback>{{ $featuredMaterial->title }}</span>
                    </div>
                    <span class="cover-caption">{{ $featured->title }}</span>
                    <span class="muted">{{ $featuredMaterial->title }}</span>
                </a>
                <a class="button" href="{{ route('member.materials', $featured) }}">Buka training <span aria-hidden="true">→</span></a>
            </section>
        @endif
    </div>
@endsection
