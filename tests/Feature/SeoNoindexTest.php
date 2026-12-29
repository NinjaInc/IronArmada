<?php

namespace Tests\Feature;

use Tests\IsolatedAccountTestCase;

/**
 * Logged-in game pages must never be indexed.
 */
class SeoNoindexTest extends IsolatedAccountTestCase
{
    public function testInGamePagesAreNoindex(): void
    {
        $response = $this->get('/overview');

        $response->assertOk();
        $response->assertSee('<meta name="robots" content="noindex,nofollow"/>', false);
        $response->assertDontSee('content="index,follow"', false);
    }
}
