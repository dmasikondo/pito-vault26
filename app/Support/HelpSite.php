<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;

/**
 * Serves the help guides in docs/ from the app itself.
 *
 * The same Markdown files also build the GitHub Pages site, but some mobile
 * networks block GitHub Pages, so the app renders them too. Links between
 * guides ("reporting.md#messages") and to images ("assets/img/…") are
 * rewritten to the app's help routes, and headings get the same ids that
 * Jekyll gives them so links to sections keep working.
 */
class HelpSite
{
    /**
     * Folders holding a translation of the guides, keyed by folder name, with their language code.
     *
     * @var array<string, string>
     */
    public const TRANSLATIONS = [
        'sn' => 'sn',
        'nd' => 'nd',
        'fr' => 'fr',
        'pt' => 'pt',
        'es' => 'es',
    ];

    /**
     * The app's own copy of the guides, linked beside the main help link for
     * networks that block it, or null when the main link already goes there.
     */
    public static function backupUrl(): ?string
    {
        $backup = route('help.show');

        return rtrim(url((string) config('pitovault.docs_url')), '/') === rtrim($backup, '/') ? null : $backup;
    }

    /**
     * The guide at the given address, or null when there is none.
     *
     * The address is the file's path without ".md": "" is docs/index.md,
     * "reporting" is docs/reporting.md and "sn" is docs/sn/index.md.
     *
     * @return array{title: string, html: string, lang: string}|null
     */
    public function page(string $address): ?array
    {
        $path = $this->markdownPath($address);

        if ($path === null) {
            return null;
        }

        $markdown = File::get($path);
        $title = preg_match('/\A---\R.*?^title:\s*(.+?)\s*$.*?\R---\R/sm', $markdown, $match) === 1 ? trim($match[1], '"\'') : null;
        $markdown = preg_replace('/\A---\R.*?\R---\R/s', '', $markdown) ?? $markdown;

        $title ??= preg_match('/^#\s+(.+)$/m', $markdown, $match) === 1 ? trim($match[1]) : 'Help';

        $relativePath = Str::after(str_replace('\\', '/', $path), str_replace('\\', '/', base_path('docs')).'/');
        $folder = str_contains($relativePath, '/') ? Str::beforeLast($relativePath, '/') : '';

        return [
            'title' => $title,
            'html' => $this->rewriteLinks($this->render($markdown), $folder),
            'lang' => self::TRANSLATIONS[$folder] ?? 'en',
        ];
    }

    /**
     * The file behind an image address such as "img/roles.svg", or null when there is none.
     */
    public function assetPath(string $path): ?string
    {
        if (preg_match('#\A(img|screenshots)/[A-Za-z0-9_-]+\.(png|svg)\z#', $path) !== 1) {
            return null;
        }

        $file = base_path('docs/assets/'.$path);

        return File::isFile($file) ? $file : null;
    }

    /**
     * The Markdown file for an address, only ever inside docs/.
     */
    private function markdownPath(string $address): ?string
    {
        $address = trim($address, '/');

        if ($address !== '' && preg_match('#\A[a-z0-9-]+(/[a-z0-9-]+)?\z#', $address) !== 1) {
            return null;
        }

        $candidates = $address === ''
            ? ['index.md']
            : (basename($address) === 'index' ? [] : [$address.'.md', $address.'/index.md']);

        foreach ($candidates as $candidate) {
            $file = base_path('docs/'.$candidate);

            if (File::isFile($file)) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Markdown to HTML, with GitHub-style tables and Jekyll-style heading ids.
     * Ids set in the guide ("## Étape 1 {#step-1-choose-a-category}") are kept.
     */
    private function render(string $markdown): string
    {
        return (string) Str::markdown($markdown, [
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'apply_id_to_heading' => true,
                'id_prefix' => '',
                'fragment_prefix' => '',
                'insert' => 'none',
            ],
        ], [new AttributesExtension, new HeadingPermalinkExtension]);
    }

    /**
     * Point relative links at the app's help routes.
     */
    private function rewriteLinks(string $html, string $folder): string
    {
        return preg_replace_callback(
            '/\b(href|src)="([^"]*)"/',
            fn (array $match): string => $match[1].'="'.e($this->resolveUrl(html_entity_decode($match[2]), $folder)).'"',
            $html,
        ) ?? $html;
    }

    /**
     * The app address for a link found in a guide in the given folder.
     */
    private function resolveUrl(string $url, string $folder): string
    {
        if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, '/') || preg_match('#\A[a-z][a-z0-9+.-]*:#i', $url) === 1) {
            return $url;
        }

        $fragment = str_contains($url, '#') ? '#'.Str::after($url, '#') : '';
        $target = $this->normalisePath(($folder === '' ? '' : $folder.'/').Str::before($url, '#'));

        if (str_starts_with($target, 'assets/')) {
            return route('help.asset', ['path' => Str::after($target, 'assets/')]);
        }

        if (str_ends_with($target, '.md')) {
            $address = Str::beforeLast($target, '.md');
            $address = $address === 'index' ? '' : preg_replace('#/index\z#', '', $address);

            return route('help.show', ['page' => $address === '' ? null : $address]).$fragment;
        }

        return $url;
    }

    /**
     * Resolve "." and ".." segments in a relative path.
     */
    private function normalisePath(string $path): string
    {
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }
}
