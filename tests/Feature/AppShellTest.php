<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_link_the_web_app_manifest(): void
    {
        $this->withoutVite();
        $this->get(route('home'))->assertOk()->assertSee('manifest.webmanifest')->assertSee('apple-touch-icon');

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
    }

    public function test_error_pages_are_branded(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('Lost in the fog of war');

        $owner = User::factory()->create();
        $this->actingAs($owner)->post(route('games.store'), ['empire' => 'Rome', 'rivals' => 1, 'size' => 'normal', 'difficulty' => 'prince', 'trait' => 'none']);
        $this->actingAs(User::factory()->create())->get(route('games.show', Game::first()))->assertForbidden()->assertSee('Your envoys were turned away');

        foreach ([419, 429, 500, 503] as $code) {
            $this->assertStringContainsString((string) $code, view("errors.$code")->render());
        }
    }

    public function test_seo_and_security_basics(): void
    {
        $this->withoutVite();
        $this->get(route('home'))->assertOk()
            ->assertSee('<meta name="description"', false)
            ->assertSee('og:image', false)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy');
        $this->assertFileExists(public_path('og-image.png'));

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin')->assertSee('Sitemap: '.route('sitemap'));
        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->assertSee(route('guide'));

        $user = User::factory()->create();
        $this->actingAs($user)->post(route('games.store'), ['empire' => 'Rome', 'rivals' => 1, 'size' => 'normal', 'difficulty' => 'prince', 'trait' => 'none']);
        $this->actingAs($user)->get(route('games.show', Game::first()))->assertSee('<meta name="robots" content="noindex">', false);
    }
}
