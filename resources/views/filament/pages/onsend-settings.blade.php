<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <x-filament::button type="submit">
            Save settings
        </x-filament::button>
    </form>

    <div class="mt-8 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
        <h3 class="text-sm font-bold text-emerald-900">Send a test WhatsApp message</h3>
        <p class="mt-1 text-xs text-emerald-800/80">
            Sends using the <strong>saved</strong> settings. Save any changes first.
            Enter the number with country code and no "+" (e.g. 60123456789).
        </p>

        <div class="mt-3 flex flex-wrap items-end gap-2">
            <div class="flex-1 min-w-[220px]">
                <label class="text-xs font-semibold text-emerald-900">Recipient number</label>
                <input
                    type="tel"
                    wire:model="testPhone"
                    placeholder="60123456789"
                    class="mt-1 w-full rounded-lg border border-emerald-300 bg-white px-3 py-2 text-sm text-gray-900 shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
                />
            </div>
            <x-filament::button color="success" wire:click="sendTest" wire:loading.attr="disabled" type="button">
                Send test
            </x-filament::button>
        </div>
    </div>
</x-filament-panels::page>
