<?php

namespace OGame\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Http\Controllers\OGameController;
use OGame\Services\UniverseEventService;

class UniverseEventsController extends OGameController
{
    public function index(UniverseEventService $eventService): View
    {
        return view('ingame.admin.events', [
            'config' => $eventService->getConfig(),
            'active_summary' => $eventService->getActiveSummary(),
        ]);
    }

    public function update(Request $request, UniverseEventService $eventService): RedirectResponse
    {
        $enabled = $request->boolean('enabled');
        $title = (string)$request->input('title', '');
        $durationHours = max(0, (int)$request->input('duration_hours', 48));
        $expeditionMult = (float)$request->input('expedition_mult', 1.0);
        $debrisBonusPct = (int)$request->input('debris_bonus_pct', 0);
        $directiveMult = (float)$request->input('directive_mult', 1.0);
        $announceDiscord = $request->boolean('announce_discord');

        $announced = $eventService->saveEvent(
            $enabled,
            $title,
            $durationHours,
            $expeditionMult,
            $debrisBonusPct,
            $directiveMult,
            $announceDiscord,
        );

        $msg = $announced
            ? __('t_ingame.events.saved_and_announced')
            : __('t_ingame.events.saved');

        return redirect()->route('admin.events.index')->with('success', $msg);
    }

    public function stop(UniverseEventService $eventService): RedirectResponse
    {
        $eventService->stopEvent();

        return redirect()->route('admin.events.index')->with('success', __('t_ingame.events.stopped'));
    }
}
