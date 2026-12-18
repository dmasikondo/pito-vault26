{{--
    <x-formatted-text :text="$message->body" class="text-sm" />

    Text written with <x-rich-text>, shown with its bold, italic, underline
    and lists. App\Support\RichText escapes everything it is given, so only
    those few tags can ever appear.
--}}
@props(['text'])

<div {{ $attributes->class('break-words [&_li]:mt-0.5 [&_ol]:list-decimal [&_ol]:ps-5 [&_ul]:list-disc [&_ul]:ps-5 [&>*+*]:mt-2') }} data-formatted-text>{{ \App\Support\RichText::toHtml((string) $text) }}</div>
