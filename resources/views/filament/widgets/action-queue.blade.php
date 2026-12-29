<x-filament-widgets::widget>
    <section class="dash-panel dash-queue">
        <div class="dash-panel-head">
            <h2>{{ $heading }}</h2>
            @php($displayCount = $upcoming->isNotEmpty() ? $upcoming->count() : count($items))
            @if ($displayCount)
                <span class="dash-count" title="Jumlah yang ditampilkan">{{ $displayCount }}</span>
            @endif
        </div>
        @if ($upcoming->isNotEmpty())
            <ul>
                @foreach ($upcoming as $batch)
                    <li>
                        <a href="{{ \App\Filament\Resources\TrainingBatchResource::getUrl('view', ['record' => $batch]) }}" class="dash-task">
                            <time datetime="{{ $batch->scheduled_on->toDateString() }}">
                                {{ $batch->scheduled_on->locale('id')->translatedFormat('l, j F Y') }}
                            </time>
                            <strong>{{ $batch->title }}</strong>
                            @if (filled($batch->location))
                                <small>{{ $batch->location }}</small>
                            @endif
                            <x-heroicon-m-chevron-right aria-hidden="true" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @elseif (empty($items))
            <div class="dash-clear">
                <x-heroicon-o-check-circle aria-hidden="true" />
                <p>Tidak ada tindakan tertunda.</p>
            </div>
        @else
            <ul>
                @foreach ($items as $item)
                    <li>
                        <a href="{{ $item['href'] }}" class="dash-task is-{{ $item['tone'] }}">
                            <span>{{ $item['badge'] }}</span>
                            <strong>{{ $item['title'] }}</strong>
                            <small>{{ $item['meta'] }}</small>
                            <x-heroicon-m-chevron-right aria-hidden="true" />
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-filament-widgets::widget>
