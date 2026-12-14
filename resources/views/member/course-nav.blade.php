<nav class="course-tabs" aria-label="Isi training">
    <a href="{{ route('member.materials', $batch) }}" @if (!$testing) aria-current="page" @endif>Materi</a>
    @if ($hasTest)
        <a href="{{ route('member.test', $batch) }}" @if ($testing) aria-current="page" @endif>Post-test</a>
    @endif
</nav>
