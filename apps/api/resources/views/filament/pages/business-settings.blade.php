<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        @can('platform.manage_settings')
            <div class="flex justify-end">
                <x-filament::button type="submit" icon="heroicon-o-check">
                    Save All Settings
                </x-filament::button>
            </div>
        @else
            <p class="text-sm text-gray-500 dark:text-gray-400">
                You have view-only access to business settings.
            </p>
        @endcan
    </form>

    <x-filament::section heading="Recent settings changes" description="Latest 20 saved changes. Full before/after snapshots are retained in the audit table.">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="text-gray-500 dark:text-gray-400">
                    <tr>
                        <th class="py-2 pr-4">Section</th>
                        <th class="py-2 pr-4">Changed by</th>
                        <th class="py-2">When</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($this->auditHistory() as $change)
                    <tr class="border-t border-gray-200 dark:border-gray-700">
                        <td class="py-2 pr-4 capitalize">{{ $change->section }}</td>
                        <td class="py-2 pr-4">{{ $change->actor?->name ?? 'Deleted user' }}</td>
                        <td class="py-2">{{ $change->created_at?->format('d M Y, H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="py-3 text-gray-500">No changes recorded yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
