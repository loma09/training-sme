<x-filament-widgets::widget>
    <section class="dash-metrics" aria-label="{{ $headline }}">
        @foreach ($metrics as $metric)
            <a href="{{ $metric['href'] }}" class="dash-metric is-{{ $metric['tone'] }}">
                <span>{{ $metric['label'] }}</span>
                <strong>{{ $metric['value'] }}</strong>
                <small>{{ $metric['detail'] }}</small>
            </a>
        @endforeach
    </section>
</x-filament-widgets::widget>
