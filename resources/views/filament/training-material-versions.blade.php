<div class="space-y-3">
    @forelse ($versions as $version)
        <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 dark:border-gray-700 dark:bg-gray-800/60">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="space-y-0.5">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-bold text-gray-950 dark:text-white">Versi {{ $version->version }}</span>
                        <span class="inline-flex items-center rounded-full bg-gray-200/80 px-2.5 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                            {{ $statuses[$version->status] }}
                        </span>
                    </div>
                    <p class="text-sm text-gray-700 dark:text-gray-300">{{ $version->title }}</p>
                </div>

                <a
                    href="{{ route('admin.materials.preview', [$batch, $material->id, 'versi' => $version->version]) }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold text-gray-800 shadow-xs transition hover:border-primary-400 hover:bg-primary-50 hover:text-primary-700 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100 dark:hover:border-primary-500"
                >
                    Pratinjau PDF
                </a>
            </div>

            @if ($version->review_note)
                <p class="mt-2.5 border-t border-gray-200 pt-2 text-xs text-gray-600 dark:border-gray-700 dark:text-gray-300">
                    <strong class="font-semibold">Catatan HR:</strong> {{ $version->review_note }}
                </p>
            @endif
        </div>
    @empty
        <p class="rounded-xl border border-dashed border-gray-300 p-4 text-center text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">
            Belum ada versi sebelumnya.
        </p>
    @endforelse
</div>
