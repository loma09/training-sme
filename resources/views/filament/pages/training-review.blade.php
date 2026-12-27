<div>
    @if ($this->review)
        @php($data = $this->data)
        <x-filament::section>
            <x-slot name="heading">{{ $data['title'] }}</x-slot>
            <x-slot name="description">{{ $this->review['category'] ?? 'Tanpa kategori' }}</x-slot>
            <div style="display:grid;gap:1rem;overflow-wrap:anywhere">
                <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));gap:1rem">
                    @foreach ([
                        'Tanggal training' => $this->review['date'],
                        'Tenggat post-test' => $this->review['deadline'],
                        'Nilai minimal lulus' => $data['pass_score'],
                        'Sosialisasi' => $data['requires_attendance'] ? 'Wajib hadir' : 'Tidak wajib',
                        'Trainer' => $data['trainer'] ?: 'Belum ditentukan',
                        'Lokasi' => $data['location'] ?: 'Belum ditentukan',
                    ] as $label => $value)
                        <div><dt style="font-size:.875rem;opacity:.8">{{ $label }}</dt><dd><strong>{{ $value }}</strong></dd></div>
                    @endforeach
                </dl>
                @if (filled($data['description']))<p>{{ $data['description'] }}</p>@endif
                <strong>Peserta dan pendamping ({{ count($data['assignments']) }})</strong>
                <ul style="max-height:15rem;overflow:auto">
                    @foreach ($data['assignments'] as $row)
                        <li>{{ $this->review['names'][$row['member_id']] ?? 'Pilih peserta' }} @if ($team = $this->review['teams'][$row['member_id']] ?? null) ({{ $team }}) @endif · {{ $this->review['names'][$row['sme_id']] ?? 'Pilih SME' }}</li>
                    @endforeach
                </ul>
                <p>Setelah batch dibuat, HR mencatat kehadiran SME sesuai jadwal. SME yang hadir dapat menyiapkan modul, materi, dan soal.</p>
            </div>
        </x-filament::section>
    @endif
</div>
