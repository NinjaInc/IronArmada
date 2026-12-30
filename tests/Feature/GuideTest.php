<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Public game guide at /guide.
 */
class GuideTest extends TestCase
{
    public function testGuideListsGameObjects(): void
    {
        $response = $this->get('/guide');

        $response->assertStatus(200);
        foreach (['buildings', 'research', 'ships', 'defence'] as $id) {
            $response->assertSee('id="' . $id . '"', false);
        }
        $response->assertSee(__('t_resources.metal_mine.title'));
        $response->assertSee(__('t_resources.light_fighter.title'));
        $response->assertSee(__('t_resources.rocket_launcher.title'));
        $response->assertSee('<title>' . __('t_external.guide.seo_title') . '</title>', false);
        $response->assertSee('<link rel="canonical" href="http://localhost/guide"/>', false);
    }

    public function testGuideIsInSitemapAndRobots(): void
    {
        $this->get('/robots.txt')->assertSee('Allow: /guide$', false);
        $this->get('/sitemap.xml')->assertSee('/guide</loc>', false);
    }
}
