<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class HelpSiteTest extends TestCase
{
    public function test_help_home_renders_the_guide_index_with_links_to_the_app(): void
    {
        $this->get('/help')
            ->assertOk()
            ->assertSee('<title>PitoVault Help — PitoVault</title>', escape: false)
            ->assertSee('href="'.route('help.show', ['page' => 'reporting']).'"', escape: false)
            ->assertSee('href="'.route('help.show', ['page' => 'sn']).'"', escape: false)
            ->assertSee('src="'.route('help.asset', ['path' => 'img/report-journey.svg']).'"', escape: false)
            ->assertDontSee('.md"', escape: false);
    }

    public function test_a_translated_guide_is_marked_with_its_language_and_links_back_to_english(): void
    {
        $this->get('/help/sn/reporting')
            ->assertOk()
            ->assertSee('<article lang="sn"', escape: false)
            ->assertSee('src="'.route('help.asset', ['path' => 'screenshots/report-step1.png']).'"', escape: false);

        $this->get('/help/sn')
            ->assertOk()
            ->assertSee('href="'.route('help.show').'"', escape: false);
    }

    public function test_every_link_between_guides_opens_a_page_with_the_linked_section(): void
    {
        $guides = collect(File::allFiles(base_path('docs')))
            ->filter(fn ($file): bool => $file->getExtension() === 'md')
            ->map(function ($file): string {
                $address = str_replace('\\', '/', substr($file->getRelativePathname(), 0, -3));

                return preg_replace('#(^|/)index$#', '', $address);
            });

        $base = route('help.show');
        $idsByUrl = [];

        foreach ($guides as $address) {
            $url = $address === '' ? $base : route('help.show', ['page' => $address]);
            $html = $this->get($url)->assertOk()->getContent();
            preg_match_all('/<article.*?<\/article>/s', $html, $article);

            preg_match_all('/\bhref="([^"]+)"/', $article[0][0], $links);

            foreach ($links[1] as $link) {
                $link = html_entity_decode($link);

                if (str_starts_with($link, '#')) {
                    $link = $url.$link;
                }

                if (! str_starts_with($link, $base)) {
                    continue;
                }

                [$target, $fragment] = array_pad(explode('#', $link, 2), 2, null);

                if (! isset($idsByUrl[$target])) {
                    $response = $this->get($target);
                    $this->assertSame(200, $response->getStatusCode(), "Broken link to {$link} in /help/{$address}");
                    preg_match_all('/\bid="([^"]+)"/', $response->getContent(), $ids);
                    $idsByUrl[$target] = $ids[1];
                }

                if ($fragment !== null) {
                    $this->assertContains($fragment, $idsByUrl[$target], "Missing section #{$fragment} for a link in /help/{$address}");
                }
            }
        }
    }

    public function test_images_are_served_with_a_restrictive_policy(): void
    {
        $response = $this->get(route('help.asset', ['path' => 'img/roles.svg']));

        $response->assertOk();
        $this->assertStringStartsWith('image/svg+xml', $response->headers->get('Content-Type'));
        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_unknown_guides_and_files_outside_the_guides_are_not_served(): void
    {
        $this->get('/help/no-such-guide')->assertNotFound();
        $this->get('/help/index')->assertNotFound();
        $this->get('/help/assets/img/missing.svg')->assertNotFound();
        $this->get('/help/assets/img/..%2F..%2F..%2F.env')->assertNotFound();
        $this->get('/help/assets/Gemfile')->assertNotFound();
    }

    public function test_help_links_go_to_github_pages_with_the_built_in_copy_as_a_backup(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="https://dmasikondo.github.io/pito-vault26/"', escape: false)
            ->assertSee('href="'.route('help.show').'" class="hover:text-white">Help (backup copy)</a>', escape: false);
    }

    public function test_no_backup_link_is_shown_when_help_links_already_go_to_the_built_in_copy(): void
    {
        config(['pitovault.docs_url' => '/help']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="/help"', escape: false)
            ->assertDontSee('backup copy');
    }
}
