<x-filament-widgets::widget>
    <section class="dash-metrics" aria-label="{{ $headline }}">
        @php
            $icons = ['heroicon-o-calendar-days', 'heroicon-o-document-text', 'heroicon-o-clock', 'heroicon-o-academic-cap'];
        @endphp
        @foreach ($metrics as $metric)
            <a href="{{ $metric['href'] }}" class="dash-metric is-{{ $metric['tone'] }}">
                <span class="dash-metric-name">
                    <x-dynamic-component :component="$icons[$loop->index]" aria-hidden="true" />
                    <span>{{ $metric['label'] }}</span>
                    <x-heroicon-m-arrow-up-right aria-hidden="true" />
                </span>
                <strong>{{ $metric['value'] }}</strong>
                <small>{{ $metric['detail'] }}</small>
            </a>
        @endforeach
    </section>
</x-filament-widgets::widget>
