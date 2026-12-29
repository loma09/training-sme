<x-filament-widgets::widget>
    <section class="dash-panel dash-progress" wire:poll.5s.visible x-data="{ details: false }" :data-mode="details ? 'detail' : 'grafik'">
        <div class="dash-panel-head">
            <h2>{{ $heading }}</h2>
            @if (count($rows))
                <div class="dash-switch" role="group" aria-label="Tampilan progres">
                    <button type="button" @click="details = false" :aria-pressed="!details" title="Grafik" aria-label="Grafik">
                        <x-heroicon-o-chart-bar aria-hidden="true" />
                    </button>
                    <button type="button" @click="details = true" :aria-pressed="details" title="Rincian angka" aria-label="Rincian angka">
                        <x-heroicon-o-table-cells aria-hidden="true" />
                    </button>
                </div>
            @endif
        </div>
        @if (count($rows))
            @php($maxTotal = max(1, max(array_column($rows, 'total'))))
            <ul class="dash-legend" aria-hidden="true">
                @foreach ($statuses as $key => $label)
                    <li class="is-{{ $key }}">{{ $label }}</li>
                @endforeach
            </ul>
            <ul class="dash-series">
                @foreach ($rows as $row)
                    <li class="dash-row">
                        <div class="dash-row-label">
                            <strong>{{ $row['label'] }}</strong>
                            <span>{{ $row['total'] }} penugasan</span>
                        </div>
                        <div class="dash-bar" aria-hidden="true" style="width: {{ $row['total'] / $maxTotal * 100 }}%">
                            @foreach ($statuses as $key => $label)
                                @if ($row[$key])
                                    <span class="is-{{ $key }}" style="flex-grow: {{ $row[$key] }}" title="{{ $label }}: {{ $row[$key] }}"></span>
                                @endif
                            @endforeach
                        </div>
                        <dl>
                            @foreach ($statuses as $key => $label)
                                <div class="is-{{ $key }}">
                                    <dt>{{ $label }}</dt>
                                    <dd>{{ $row[$key] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </li>
                @endforeach
            </ul>
        @else
            <div class="dash-clear">
                <x-heroicon-o-chart-bar aria-hidden="true" />
                <p>Belum ada peserta yang ditugaskan.</p>
            </div>
        @endif
    </section>
</x-filament-widgets::widget>
