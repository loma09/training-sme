<x-filament-widgets::widget>
    <div class="tsme-command">
        <div class="tsme-command-head">
            <div class="tsme-command-copy">
                <h2 class="tsme-command-title">{{ $headline }}</h2>
                <p class="tsme-command-summary">{{ $summary }}</p>
            </div>
            <div class="tsme-command-actions">
                @foreach ($actions as $action)
                    <a
                        href="{{ $action['href'] }}"
                        class="tsme-cmd-btn {{ $action['primary'] ? 'is-primary' : 'is-secondary' }}"
                    >
                        {{ $action['label'] }}
                    </a>
                @endforeach
            </div>
        </div>

        <div class="tsme-metrics">
            @foreach ($metrics as $metric)
                <a href="{{ $metric['href'] }}" class="tsme-metric is-{{ $metric['tone'] }}">
                    <span class="tsme-metric-label">
                        <span class="tsme-metric-dot" aria-hidden="true"></span>
                        {{ $metric['label'] }}
                    </span>
                    <strong class="tsme-metric-value">{{ $metric['value'] }}</strong>
                    <span class="tsme-metric-detail">{{ $metric['detail'] }}</span>
                </a>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
