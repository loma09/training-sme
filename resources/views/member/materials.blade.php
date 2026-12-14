@extends('member.layout')

@section('title', $batch->title)

@if ($material)
    @push('head')
        @vite('resources/js/member-viewer.js')
    @endpush
@endif

@section('content')
    <a class="back" href="{{ route('member.index') }}">← Training Saya</a>
    <header class="course-header">
        <h1>{{ $batch->title }}</h1>
        @if ($batch->description)<p class="muted">{{ $batch->description }}</p>@endif
    </header>

    @include('member.course-nav', ['testing' => false])

    @if ($material)
        <div class="lesson-layout">
            <section aria-labelledby="lesson-title" class="lesson">
                <div class="lesson-heading">
                    <h2 id="lesson-title">{{ $material->title }}</h2>
                    <span class="file-type">{{ $material->source_path ? 'PowerPoint' : 'PDF' }}</span>
                </div>
                <div class="reader" data-reader="{{ route('member.pdf', [$batch, $material->id]) }}">
                    <div class="reader-stage">
                        <p data-message role="status">Memuat materi…</p>
                        <canvas data-page hidden aria-label="Halaman materi"></canvas>
                    </div>
                    <div class="reader-tools" hidden>
                        <div class="reader-controls">
                            <button type="button" data-prev aria-label="Halaman sebelumnya">←</button>
                            <output data-count aria-live="polite"></output>
                            <button type="button" data-next aria-label="Halaman berikutnya">→</button>
                        </div>
                        <div class="reader-controls">
                            <button type="button" data-zoom aria-pressed="false">Perbesar</button>
                            <button type="button" data-full aria-pressed="false">Layar penuh</button>
                        </div>
                    </div>
                </div>
                <div class="file-links">
                    <a href="{{ route('member.pdf', [$batch, $material->id]) }}" target="_blank" rel="noopener">Buka PDF di tab baru</a>
                    @if ($material->source_path)
                        <a href="{{ route('member.original', [$batch, $material->id]) }}">Unduh PowerPoint</a>
                    @endif
                </div>
            </section>
            <aside class="lesson-outline" aria-labelledby="outline-title">
                <h2 id="outline-title">Daftar materi <span class="outline-count">{{ $materials->count() }}</span></h2>
                <ol>
                    @foreach ($materials as $item)
                        <li>
                            <a @if ($item->id === $material->id) aria-current="page" @endif href="{{ route('member.materials', ['batch' => $batch, 'materi' => $item->id]) }}">
                                <span class="order">{{ $loop->iteration }}</span>
                                <span>{{ $item->title }}</span>
                            </a>
                        </li>
                    @endforeach
                </ol>
                @if ($hasTest)
                    <a class="button" href="{{ route('member.test', $batch) }}">
                        {{ $latestAttempt ? 'Lihat post-test' : 'Buka post-test' }} <span aria-hidden="true">→</span>
                    </a>
                @endif
            </aside>
        </div>
    @else
        <div class="notice">Materi training belum tersedia.</div>
        @if ($hasTest)<p><a class="button" href="{{ route('member.test', $batch) }}">Buka post-test</a></p>@endif
    @endif
@endsection
