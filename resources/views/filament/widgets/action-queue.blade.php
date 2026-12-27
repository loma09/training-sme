<x-filament-widgets::widget>
    <div class="tsme-queue">
        <div class="tsme-queue-head">
            <div>
                <h3 class="tsme-queue-title">{{ $heading }}</h3>
                <p class="tsme-queue-sub">{{ $subheading }}</p>
            </div>
            @if ($totalCount > 0)
                <span class="tsme-queue-count">{{ $totalCount }}</span>
            @endif
        </div>

        @if (empty($items))
            <div class="tsme-queue-empty">
                <p class="tsme-queue-empty-title">Semua antrean bersih</p>
                <p class="tsme-queue-empty-text">Tidak ada persetujuan materi, eskalasi, atau evaluasi mendesak saat ini.</p>
            </div>
        @else
            <ul class="tsme-queue-list">
                @foreach ($items as $item)
                    <li>
                        <a href="{{ $item['href'] }}" class="tsme-queue-item">
                            <div class="tsme-queue-body">
                                <span class="tsme-queue-item-title">{{ $item['title'] }}</span>
                                <span class="tsme-queue-item-meta">{{ $item['meta'] }}</span>
                            </div>
                            <span class="tsme-queue-badge is-{{ $item['tone'] }}">{{ $item['badge'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</x-filament-widgets::widget>
