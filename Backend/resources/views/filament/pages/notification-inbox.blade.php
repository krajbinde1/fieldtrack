<div class="space-y-4 max-w-2xl">
    <div class="flex flex-wrap gap-2">
        <x-filament::button
            size="sm"
            :color="$filter === 'all' ? 'primary' : 'gray'"
            wire:click="setFilter('all')"
        >
            All
        </x-filament::button>
        <x-filament::button
            size="sm"
            :color="$filter === 'unread' ? 'primary' : 'gray'"
            wire:click="setFilter('unread')"
        >
            Unread
        </x-filament::button>
    </div>

    <div class="ft-note-list">
        @forelse ($this->items() as $notification)
            <div wire:key="notification-{{ $notification->id }}" class="ft-note-wrap">
                <button
                    type="button"
                    class="ft-note {{ $notification->read_at ? '' : 'is-unread' }}"
                    wire:click="openNotification({{ $notification->id }})"
                >
                    <strong>{{ $notification->title }}</strong>
                    <span>{{ $notification->body }}</span>
                    <small>{{ $notification->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</small>
                </button>
                <div class="ft-note-actions">
                    @unless ($notification->read_at)
                        <x-filament::button size="xs" color="gray" wire:click.stop="markRead({{ $notification->id }})">
                            Mark read
                        </x-filament::button>
                    @endunless
                    <x-filament::button size="xs" color="danger" wire:click.stop="dismiss({{ $notification->id }})">
                        Clear
                    </x-filament::button>
                </div>
            </div>
        @empty
            <p class="ft-note-empty">No notifications yet.</p>
        @endforelse
    </div>
</div>

<style>
    .ft-note-list { display: flex; flex-direction: column; gap: 0.75rem; }
    .ft-note-wrap { display: flex; flex-direction: column; gap: 0.35rem; }
    .ft-note {
        text-align: left;
        border: 1px solid rgb(229 231 235);
        border-radius: 0.6rem;
        background: white;
        padding: 0.7rem 0.8rem;
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
        width: 100%;
    }
    .ft-note.is-unread { border-color: rgb(11 45 107); }
    .ft-note span, .ft-note small { color: rgb(71 85 105); white-space: pre-line; }
    .ft-note-empty { color: rgb(107 114 128); }
    .ft-note-actions { display: flex; flex-wrap: wrap; gap: 0.35rem; padding-left: 0.25rem; }
</style>