<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Services\EspionageIntelService;
use OGame\Services\PlayerService;

class TargetIntelController extends OGameController
{
    public function index(Request $request, PlayerService $player, EspionageIntelService $intelService): View
    {
        $this->setBodyId('intel');

        $sort = (string)$request->query('sort', 'loot');
        $dirParam = $request->query('dir');
        $dir = is_string($dirParam) ? $dirParam : null;

        $board = $intelService->getTargetIntelBoard($player, $sort, $dir, [
            'search' => (string)$request->query('search', ''),
            'diplomacy' => (string)$request->query('diplomacy', 'all'),
            'activity' => (string)$request->query('activity', 'all'),
            'undefended_only' => $request->boolean('undefended_only'),
            'min_loot' => max(0, (int)$request->query('min_loot', 0)),
            'max_age_hours' => max(0, (int)$request->query('max_age_hours', 0)),
        ]);

        return view('ingame.intel.index', [
            'board' => $board,
        ]);
    }
}
