@extends('member.layout')

@section('title', 'Post-test')

@section('content')
    <a class="back" href="{{ route('member.materials', $batch) }}">← Kembali ke materi</a>
    @include('member.course-nav', ['testing' => true, 'hasTest' => true])
    <div class="test-column">
        <header class="course-header">
            <h1>Post-test</h1>
            <p class="muted">{{ $batch->title }} · Nilai lulus {{ \App\Models\TrainingAttempt::PASS_SCORE }}</p>
        </header>
        @if ($latest)
            <section class="result" aria-labelledby="result-title">
                <div class="result-line">
                    <h2 id="result-title">
                        @if ($passed) Lulus
                        @elseif ($remaining > 0) Belum lulus
                        @else Perlu tindak lanjut
                        @endif
                    </h2>
                    <p class="result-score" aria-label="Nilai terakhir {{ $latest->score }} dari 100">{{ $latest->score }}<span>/100</span></p>
                </div>
                @if (!$passed && $remaining > 0)
                    <p>Sisa percobaan: {{ $remaining }}. Kamu bisa langsung mengerjakan ulang.</p>
                @elseif (!$passed)
                    <p>Jatah tes ulang sudah habis. Hubungi HR untuk tindak lanjut.</p>
                @endif
                <details>
                    <summary>Riwayat percobaan</summary>
                    <ul>
                        @foreach ($attempts as $attempt)
                            <li>Percobaan {{ $attempt->number }} · {{ $attempt->score }}/100</li>
                        @endforeach
                    </ul>
                </details>
            </section>
        @endif

        @if ($questions->isNotEmpty())
            <form method="post" action="{{ route('member.submit', $batch) }}" class="test-form">
                @csrf
                <div class="test-guidance"><p>Percobaan <strong>{{ $attempts->count() + 1 }} dari {{ \App\Models\TrainingAttempt::ATTEMPT_LIMIT }}</strong></p><p class="muted">Pilih satu jawaban per soal.</p></div>
                @if ($errors->any())
                    <p class="error" role="alert">{{ $errors->first() }}</p>
                @endif
                @foreach ($questions as $question)
                    <fieldset>
                        <legend>{{ $loop->iteration }}. {{ $question->prompt }}</legend>
                        @foreach ($question->choices as $index => $choice)
                            <label class="option">
                                <input type="radio" name="answers[{{ $question->id }}]" value="{{ $index }}" @checked(old('answers.'.$question->id) !== null && (int) old('answers.'.$question->id) === $index) required>
                                <span>{{ $choice }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
                <button type="submit" class="button">Kirim jawaban</button>
            </form>
        @elseif (!$latest)
            <p class="notice">Post-test belum tersedia.</p>
        @endif
    </div>
@endsection
