@extends('member.layout')

@section('title', 'Training Saya')

@section('content')
    <header class="page-header">
        <h1>Training Saya</h1>
        <p class="muted">Buka materi dan kerjakan post-test untuk training yang ditugaskan kepadamu.</p>
    </header>

    @forelse ($trainings as $batch)
        <article class="training-row">
            <div>
                <h2><a href="{{ route('member.materials', $batch) }}">{{ $batch->title }}</a></h2>
                @if ($batch->description)<p>{{ $batch->description }}</p>@endif
                <p class="muted">{{ $batch->scheduled_on->locale('id')->translatedFormat('j F Y') }} · {{ $batch->materials_count }} materi</p>
            </div>
            <a class="button secondary" href="{{ route('member.materials', $batch) }}">Buka training <span aria-hidden="true">→</span></a>
        </article>
    @empty
        <div class="notice">Belum ada training yang ditugaskan kepadamu.</div>
    @endforelse

    @if ($trainings->hasPages())
        <nav class="pager" aria-label="Halaman daftar training">
            @if ($trainings->previousPageUrl())<a href="{{ $trainings->previousPageUrl() }}">Sebelumnya</a>@endif
            <span>{{ $trainings->currentPage() }} / {{ $trainings->lastPage() }}</span>
            @if ($trainings->nextPageUrl())<a href="{{ $trainings->nextPageUrl() }}">Berikutnya</a>@endif
        </nav>
    @endif
@endsection
