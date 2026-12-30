<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use OGame\Models\Planet;
use OGame\Models\User;
use Throwable;

/**
 * Public landing page. Logged-in players (and the installed PWA, whose start URL is "/")
 * are sent straight to the game; guests get the universe explainer with a Play button.
 *
 * Author: Josh Neufield (Archon Tech)
 */
class HomeController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect()->route('overview.index');
        }

        return view('outgame.home', ['stats' => $this->stats()]);
    }

    /**
     * Cached headline numbers for the hero strip. Never allowed to break the page.
     *
     * @return array{commanders: int, planets: int, active: int}|null
     */
    private function stats(): array|null
    {
        try {
            return Cache::remember('landing.stats', 300, fn (): array => [
                'commanders' => User::count(),
                'planets' => Planet::count(),
                'active' => User::where('updated_at', '>=', now()->subDays(7))->count(),
            ]);
        } catch (Throwable) {
            return null;
        }
    }
}
