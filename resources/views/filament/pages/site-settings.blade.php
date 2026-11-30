<x-filament-panels::page>
    {{-- معاينة الشعار كما يظهر في رأس الموقع (بعد الحفظ) --}}
    <div class="rounded-xl bg-white p-4 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <x-site-logo :tagline="true" />
    </div>

    <x-filament-panels::form wire:submit="save">
        {{ $this->form }}

        <x-filament-panels::form.actions :actions="$this->getFormActions()" />
    </x-filament-panels::form>
</x-filament-panels::page>
