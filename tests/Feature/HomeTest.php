<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Public landing page at "/".
 */
class HomeTest extends TestCase
{
    public function testGuestSeesLandingPage(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        foreach (['universe', 'play', 'fleet', 'features', 'help'] as $id) {
            $response->assertSee('id="' . $id . '"', false);
        }
        $response->assertSee(__('t_external.landing.hero.play'));
        $response->assertSee('href="' . route('login') . '#register"', false);
        $response->assertSee('<title>' . __('t_external.landing.seo_title') . '</title>', false);
        $response->assertDontSee('noindex', false);
    }

    public function testLandingCanonicalIsRoot(): void
    {
        $response = $this->get('/');

        $response->assertSee('<link rel="canonical" href="http://localhost/"/>', false);
    }

    public function testLoginKeepsItsOwnTitle(): void
    {
        $this->get('/login')->assertSee('<title>' . __('t_external.seo.title') . '</title>', false);
    }
}
