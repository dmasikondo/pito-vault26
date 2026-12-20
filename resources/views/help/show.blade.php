{{--
    One help guide from docs/, rendered by App\Support\HelpSite.
    $guide: array{title: string, html: string, lang: string}
    $isHome: whether this is the help site's front page.
--}}
<x-layouts::public :title="$guide['title']">
    <div class="mx-auto w-full max-w-3xl px-4 py-10 sm:px-6">
        @unless ($isHome)
            <nav aria-label="Help" class="mb-6 text-sm">
                <a href="{{ route('help.show') }}" class="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline dark:text-brand-300">
                    <flux:icon.arrow-left variant="micro" class="size-4" />
                    All help guides
                </a>
            </nav>
        @endunless

        <article lang="{{ $guide['lang'] }}" class="help-guide rounded-2xl border border-zinc-200 bg-white px-5 py-8 shadow-sm sm:px-10 dark:border-zinc-800 dark:bg-zinc-900">
            {!! $guide['html'] !!}
        </article>
    </div>
</x-layouts::public>
