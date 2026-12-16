@props([
    'staff',
    'selected' => null,
    'reportDepartmentId' => null,
])

{{--
    Searchable choice of case handler. Sets the page's "assigneeId" property.
    The list opens in place instead of floating, because the case sidebar
    scrolls and would cut a floating list off.
--}}
@php
    $details = fn (App\Models\User $user): string => collect([
        $user->roleLabels(),
        $user->department?->name,
        $reportDepartmentId !== null && $user->department_id === $reportDepartmentId ? __('same department') : null,
    ])->filter()->join(' · ');
@endphp

<div
    {{ $attributes->class('flex flex-col gap-2') }}
    data-assignee-picker
    x-data="{
        open: false,
        query: '',
        activeId: null,
        normalise(text) {
            return text.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        },
        matches(option) {
            const text = this.normalise(option.dataset.search);

            return this.normalise(this.query).split(/\s+/).every((word) => text.includes(word));
        },
        visibleOptions() {
            return [...this.$refs.options.querySelectorAll('[role=option]')].filter((option) => this.matches(option));
        },
        show() {
            this.query = '';
            this.activeId = this.$refs.options.querySelector('[aria-selected=true]')?.id ?? null;
            this.open = true;
            this.$nextTick(() => requestAnimationFrame(() => this.$refs.search.focus()));
        },
        close() {
            this.open = false;
            this.$nextTick(() => this.$refs.trigger.focus());
        },
        move(step) {
            const options = this.visibleOptions();

            if (options.length === 0) {
                return;
            }

            const current = options.findIndex((option) => option.id === this.activeId);
            const next = current === -1
                ? (step > 0 ? 0 : options.length - 1)
                : (current + step + options.length) % options.length;

            this.activeId = options[next].id;
            options[next].scrollIntoView({ block: 'nearest' });
        },
        chooseActive() {
            const option = this.visibleOptions().find((option) => option.id === this.activeId);

            if (option) {
                this.choose(option);
            }
        },
        choose(option) {
            $wire.$set('assigneeId', option.dataset.value);
            this.close();
        },
    }"
    x-on:click.outside="open = false"
>
    <flux:label id="assignee-label">{{ __('Assigned to') }}</flux:label>

    <button
        type="button"
        x-ref="trigger"
        x-on:click="open ? close() : show()"
        x-bind:aria-expanded="open"
        aria-haspopup="listbox"
        aria-labelledby="assignee-label assignee-current"
        wire:loading.class="opacity-60"
        wire:target="assigneeId"
        class="flex w-full items-center justify-between gap-2 rounded-lg border border-zinc-200 border-b-zinc-300/80 bg-white px-3 py-2 text-start text-sm shadow-xs dark:border-white/10 dark:bg-white/10"
    >
        <span id="assignee-current" class="min-w-0">
            @if ($selected)
                <span class="block break-words text-zinc-800 dark:text-zinc-200">{{ $selected->full_name }}@if ($selected->is(auth()->user())) {{ __('(me)') }}@endif</span>
                <span class="block break-all text-xs text-zinc-500 dark:text-zinc-400">{{ $selected->email }}</span>
            @else
                <span class="text-zinc-500 dark:text-zinc-400">{{ __('Unassigned') }}</span>
            @endif
        </span>
        <flux:icon.chevron-up-down variant="mini" class="shrink-0 text-zinc-400" />
    </button>

    <div x-show="open" x-cloak x-on:keydown.escape.prevent.stop="close()" class="flex flex-col gap-2 rounded-lg border border-zinc-200 p-2 dark:border-white/10">
        <flux:input
            x-ref="search"
            x-model="query"
            x-on:input="activeId = null; $nextTick(() => move(1))"
            x-on:keydown.down.prevent="move(1)"
            x-on:keydown.up.prevent="move(-1)"
            x-on:keydown.enter.prevent="chooseActive()"
            x-bind:aria-activedescendant="activeId"
            role="combobox"
            aria-expanded="true"
            aria-autocomplete="list"
            aria-controls="assignee-options"
            :aria-label="__('Search staff')"
            :placeholder="__('Search by name or email')"
            icon="magnifying-glass"
            size="sm"
            autocomplete="off"
        />

        <ul id="assignee-options" x-ref="options" role="listbox" aria-labelledby="assignee-label" class="max-h-64 overflow-y-auto overscroll-contain text-sm">
            <li
                id="assignee-option-none"
                wire:key="assignee-none"
                role="option"
                aria-selected="{{ $selected ? 'false' : 'true' }}"
                data-value=""
                data-search="{{ __('Unassigned') }}"
                x-show="matches($el)"
                x-on:click="choose($el)"
                x-bind:class="activeId === $el.id && 'bg-zinc-100 dark:bg-white/10'"
                class="cursor-pointer rounded-md px-2 py-1.5 hover:bg-zinc-100 aria-selected:font-medium dark:hover:bg-white/10"
            >{{ __('Unassigned') }}</li>
            @foreach ($staff as $member)
                <li
                    id="assignee-option-{{ $member->id }}"
                    wire:key="assignee-{{ $member->id }}"
                    role="option"
                    aria-selected="{{ $selected?->is($member) ? 'true' : 'false' }}"
                    data-value="{{ $member->id }}"
                    data-search="{{ $member->full_name }} {{ $member->email }} {{ $details($member) }}"
                    x-show="matches($el)"
                    x-on:click="choose($el)"
                    x-bind:class="activeId === $el.id && 'bg-zinc-100 dark:bg-white/10'"
                    class="cursor-pointer rounded-md px-2 py-1.5 hover:bg-zinc-100 aria-selected:font-medium dark:hover:bg-white/10"
                >
                    <span class="block break-words text-zinc-800 dark:text-zinc-200">{{ $member->full_name }}@if ($member->is(auth()->user())) {{ __('(me)') }}@endif</span>
                    <span class="block break-all text-xs font-normal text-zinc-600 dark:text-zinc-300">{{ $member->email }}</span>
                    <span class="block text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ $details($member) }}</span>
                </li>
            @endforeach
        </ul>

        <p x-show="open && visibleOptions().length === 0" role="status" class="px-2 pb-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Nobody matches your search.') }}</p>
    </div>

    <flux:error name="assigneeId" />
</div>
