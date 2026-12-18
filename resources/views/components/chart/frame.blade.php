{{--
    <x-chart.frame :title="__('Cases by category')" :table="['columns' => [...], 'rows' => [[...], ...]]" :empty="$rows === []">
        …the chart…
    </x-chart.frame>

    The shared shell for every chart: a titled <figure>, an empty state, an
    optional legend slot, and the same numbers as a table under "Show data"
    (for screen readers, exact values and printing).
--}}
@props([
    'title',
    'description' => null,
    'table' => ['columns' => [], 'rows' => []],
    'empty' => false,
    'emptyMessage' => null,
])

<figure {{ $attributes->class('viz flex min-w-0 flex-col gap-3 print:break-inside-avoid') }}>
    <figcaption>
        <span class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $title }}</span>
        @if ($description)
            <span class="block text-xs text-zinc-500">{{ $description }}</span>
        @endif
    </figcaption>

    @if ($empty)
        <div class="flex min-h-24 items-center justify-center rounded-lg border border-dashed border-zinc-200 px-4 py-6 text-center text-sm text-zinc-500 dark:border-zinc-700">
            {{ $emptyMessage ?? __('Nothing to show for this period.') }}
        </div>
    @else
        {{ $slot }}

        @isset($legend)
            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $legend }}</div>
        @endisset

        @if ($table['rows'] !== [])
            <details class="group/data text-xs">
                <summary class="inline-flex cursor-pointer items-center gap-1 rounded-md px-1.5 py-1 text-zinc-600 select-none hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-brand-600 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100">
                    <flux:icon.table-cells variant="micro" class="size-3.5" aria-hidden="true" />
                    <span class="group-open/data:hidden">{{ __('Show data') }}</span>
                    <span class="hidden group-open/data:inline">{{ __('Hide data') }}</span>
                </summary>
                <div class="mt-2 max-h-80 overflow-auto rounded-lg border border-zinc-200 print:max-h-none dark:border-zinc-700">
                    <table class="w-full text-start text-xs tabular-nums">
                        <caption class="sr-only">{{ $title }}</caption>
                        <thead class="sticky top-0 bg-zinc-50 dark:bg-zinc-800">
                            <tr class="border-b border-zinc-200 dark:border-zinc-700">
                                @foreach ($table['columns'] as $column)
                                    <th scope="col" @class(['px-3 py-1.5 font-medium text-zinc-600 dark:text-zinc-400', 'text-start' => $loop->first, 'text-end' => ! $loop->first])>{{ $column }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($table['rows'] as $row)
                                <tr class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                                    @foreach ($row as $cell)
                                        @if ($loop->first)
                                            <th scope="row" class="px-3 py-1 text-start font-normal text-zinc-700 dark:text-zinc-300">{{ $cell }}</th>
                                        @else
                                            <td class="px-3 py-1 text-end text-zinc-900 dark:text-zinc-100">{{ $cell }}</td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        @if (! empty($table['totals']))
                            <tfoot class="border-t border-zinc-200 bg-zinc-50 font-medium dark:border-zinc-700 dark:bg-zinc-800/60">
                                <tr>
                                    @foreach ($table['totals'] as $cell)
                                        @if ($loop->first)
                                            <th scope="row" class="px-3 py-1.5 text-start">{{ $cell }}</th>
                                        @else
                                            <td class="px-3 py-1.5 text-end">{{ $cell }}</td>
                                        @endif
                                    @endforeach
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </details>
        @endif
    @endif
</figure>
