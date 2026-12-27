<x-filament-panels::layout>
    @viteReactRefresh
    @vite('resources/js/member/app.jsx')
    <div class="portal-panel" wire:ignore>
        @inertia
    </div>
</x-filament-panels::layout>
