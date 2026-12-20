{{--
    Brand background for every non-error page: a soft coloured glow at the top
    and a very faint dot grid that fades out before the content. Texture only,
    no shapes, so it never competes with headings or forms. Decorative only.
    Place inside a `relative isolate` container.
--}}
<div aria-hidden="true" {{ $attributes->class('pointer-events-none absolute inset-x-0 top-0 -z-10 h-[40rem] overflow-hidden print:hidden') }}>
    <div class="absolute -left-32 -top-32 size-[28rem] rounded-full bg-brand-200/50 blur-3xl dark:bg-brand-800/25"></div>
    <div class="absolute -right-24 top-40 size-[22rem] rounded-full bg-gold-200/60 blur-3xl dark:bg-gold-700/10"></div>

    <svg class="absolute inset-x-0 top-0 h-[32rem] w-full text-brand-300/40 [mask-image:linear-gradient(to_bottom,black,transparent)] dark:text-brand-700/30" xmlns="http://www.w3.org/2000/svg">
        <defs>
            <pattern id="brand-dot-grid" width="24" height="24" patternUnits="userSpaceOnUse">
                <circle cx="12" cy="12" r="1.25" fill="currentColor" />
            </pattern>
        </defs>
        <rect width="100%" height="100%" fill="url(#brand-dot-grid)" />
    </svg>
</div>
