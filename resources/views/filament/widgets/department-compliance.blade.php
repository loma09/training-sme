<x-filament-widgets::widget>
    <section class="dash-panel dash-progress" wire:poll.5s.visible>
        <h2>{{ $heading }}</h2>
        @forelse ($rows as $row)
            <div class="dash-row">
                <div class="dash-row-label">
                    <strong>{{ $row['label'] }}</strong>
                    <span>{{ $row['total'] }} penugasan</span>
                </div>
                <div class="dash-bar" aria-hidden="true">
                    @foreach ($statuses as $key => $label)
                        @if ($row[$key])
                            <span class="is-{{ $key }}" style="flex-grow: {{ $row[$key] }}"></span>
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
            </div>
        @empty
            <p class="dash-clear">Belum ada peserta yang ditugaskan.</p>
        @endforelse
    </section>
</x-filament-widgets::widget>
