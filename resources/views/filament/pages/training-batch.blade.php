<x-filament-panels::page>
    <style>
        .batch-plan {
            --line:#dde6ef; --sub:#4b6078; --accent:#005fa8; --ok:#087555; --active:#eef7ff;
            display:grid;grid-template-columns:minmax(0,2fr) minmax(15rem,1fr);gap:1.5rem;align-items:start;overflow-wrap:anywhere
        }
        .dark .batch-plan {--line:#324055;--sub:#b2c3da;--accent:#80c5ff;--ok:#63dbaf;--active:#142c49}
        .batch-plan h2 {font-weight:650;font-size:1.125rem}
        .batch-plan p,.batch-plan dt,.batch-plan small {color:var(--sub);font-size:.875rem;line-height:1.55}
        .batch-plan .batch-top {display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem}
        .batch-plan .batch-track {height:.375rem;background:var(--line);border-radius:.5rem;margin:.875rem 0 1.25rem;overflow:hidden}
        .batch-plan .batch-track div {height:100%;background:var(--accent)}
        .batch-plan li+li,.batch-plan dl div+div {border-top:1px solid var(--line)}
        .batch-plan li a {display:grid;align-items:center;grid-template-columns:1.5rem minmax(0,1fr) 1rem;gap:.875rem;padding:1rem .65rem;border-radius:.65rem}
        .batch-plan li a:hover,.batch-plan li a[aria-current] {background:var(--active);color:var(--accent)}
        .batch-plan a:focus-visible {outline:2px solid var(--accent);outline-offset:2px}
        .batch-plan svg {width:100%;height:auto}
        .batch-plan .batch-ok {color:var(--ok)}
        .batch-plan .batch-open {color:var(--sub)}
        .batch-plan .batch-label {display:flex;flex-wrap:wrap;align-items:center;gap:.45rem;font-weight:600}
        .batch-plan .batch-label span {font-size:.75rem;color:var(--accent)}
        .batch-plan dl div {padding:.75rem 0}
        .batch-plan dd {font-weight:550;margin-top:.15rem}
        .batch-plan .batch-link {display:inline-block;margin-top:.875rem;color:var(--accent);font-weight:600;font-size:.875rem}
        @media(max-width:850px){.batch-plan {grid-template-columns:minmax(0,1fr);gap:1rem}.batch-plan li a {padding:.9rem .3rem;gap:.6rem}}
    </style>
    <div class="batch-plan">
        <x-filament::section>
            <div class="batch-top">
                <h2>{{ $batch->archived_at ? 'Arsip batch' : 'Persiapan training' }}</h2>
                @unless ($batch->archived_at)
                    <small>{{ $complete }} dari {{ count($steps) }} tahap siap</small>
                @endunless
            </div>
            @if ($batch->archived_at)
                <p>Batch disembunyikan dari peserta. Evaluasi tetap berjalan.</p>
            @else
                <div class="batch-track" aria-hidden="true"><div style="width:{{ round($complete * 100 / count($steps)) }}%"></div></div>
                @if ($next === false)
                    <p>Persiapan lengkap. Pantau kelulusan peserta di Lihat hasil.</p>
                @endif
            @endif
            <ol>
                @foreach ($steps as $index => $step)
                    @php($current = ! $batch->archived_at && $index === $next)
                    <li>
                        <a href="{{ $step['href'] }}" @if ($current) aria-current="step" @endif>
                            @if ($step['done'])
                                <x-filament::icon icon="heroicon-s-check-circle" class="batch-ok" />
                            @else
                                <x-filament::icon icon="heroicon-o-clock" class="batch-open" />
                            @endif
                            <div>
                                <div class="batch-label">
                                    {{ $step['title'] }}
                                    @if ($current)<span>Berikutnya</span>@endif
                                </div>
                                <p>{{ $step['hint'] }}</p>
                            </div>
                            <x-filament::icon icon="heroicon-m-chevron-right" />
                        </a>
                    </li>
                @endforeach
            </ol>
        </x-filament::section>
        <x-filament::section>
            <h2>Ringkasan batch</h2>
            <dl>
                <div><dt>{{ $batch->isUpcoming() ? 'Training dibuka' : 'Tanggal training' }}</dt><dd>{{ $batch->scheduled_on->translatedFormat('j F Y') }}</dd></div>
                <div><dt>Tenggat post-test</dt><dd>{{ $batch->post_test_due_on ? $batch->post_test_due_on->translatedFormat('j F Y').', 23.59 WIB' : 'Tanpa tenggat' }}</dd></div>
                <div><dt>{{ $isSme ? 'Peserta dampingan Anda' : 'Kelulusan peserta' }}</dt><dd>{{ $passed }} dari {{ $participants }} peserta lulus</dd></div>
                <div><dt>Nilai minimal lulus</dt><dd>{{ $batch->pass_score }} · {{ $batch->post_test_by_module ? 'Per modul' : 'Tes akhir' }}</dd></div>
                <div><dt>Sosialisasi</dt><dd>{{ $batch->requires_attendance ? 'Wajib hadir' : 'Tidak wajib' }}</dd></div>
                @foreach (['Kategori' => $batch->trainingCategory?->name, 'Trainer' => $batch->trainer, 'Lokasi' => $batch->location, 'Catatan' => $batch->description] as $label => $value)
                    @if (filled($value))
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endif
                @endforeach
            </dl>
            @if ($transition)<a class="batch-link" href="{{ $transition }}">Data transisi</a>@endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
