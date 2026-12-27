<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Enums\HighscoreTypeEnum;
use OGame\Services\HighscoreService;
use OGame\Services\PlayerService;

class HighscoreController extends OGameController
{
    /**
     * Shows the highscore index page
     *
     * @param Request $request
     * @param PlayerService $player
     * @param HighscoreService $highscoreService
     * @return View
     */
    public function index(Request $request, PlayerService $player, HighscoreService $highscoreService): View
    {
        $this->setBodyId('highscore');

        return view('ingame.highscore.index')->with([
            'initialContent' => $this->ajax($request, $player, $highscoreService),
        ]);
    }

    /**
     * Returns highscore AJAX paging content.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param HighscoreService $highscoreService
     * @return View
     */
    public function ajax(Request $request, PlayerService $player, HighscoreService $highscoreService): View
    {
        // Check if we received category parameter, if so, use it to determine which highscore category to show.
        // 1 = players
        // 2 = alliances
        $category = $request->input('category', '1');
        if (!empty($category)) {
            $category = (int)$category;
        } else {
            $category = 0;
        }

        if ($category == 1) {
            return $this->ajaxPlayer($request, $player, $highscoreService);
        } else {
            return $this->ajaxAlliance($request, $player, $highscoreService);
        }
    }

    /**
     * Returns highscore AJAX paging content.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return View
     */
    public function ajaxPlayer(Request $request, PlayerService $player, HighscoreService $highscoreService): View
    {
        // Check if we received type parameter, if so, use it to determine which highscore type to show.
        // 0 = points
        // 1 = economy
        // 2 = research
        // 3 = military
        $type = $this->resolveHighscoreType($request)->value;

        $highscoreService->setHighscoreType($type);

        // Check if we're searching for a specific player's rank
        $searchRelId = $request->input('searchRelId', null);
        if ($searchRelId) {
            // Get the rank of the searched player
            $searchedPlayer = resolve(PlayerService::class, ['player_id' => (int)$searchRelId]);
            $searchedPlayerRank = $highscoreService->getHighscorePlayerRank($searchedPlayer);
            $page = max(1, (int)(floor($searchedPlayerRank / 100) + 1));
        } else {
            // Current player rank.
            $currentPlayerRank = $highscoreService->getHighscorePlayerRank($player);
            $currentPlayerPage = floor($currentPlayerRank / 100) + 1;

            // Check if we received a page number, if so, use it instead of the current player rank.
            $page = $request->input('page', null);
            if (!empty($page)) {
                $page = max(1, (int)$page);
            } else {
                // Initial page based on current player rank (round to the nearest 100 floored).
                $page = max(1, (int)$currentPlayerPage);
            }
        }

        // Current player rank (for highlighting purposes)
        $currentPlayerRank = $highscoreService->getHighscorePlayerRank($player);
        $currentPlayerPage = floor($currentPlayerRank / 100) + 1;

        // Get highscore players content view statically to insert into page.
        return view('ingame.highscore.players_points')->with([
            'highscorePlayers' => $highscoreService->getHighscorePlayers(pageOn: $page),
            'highscorePlayerAmount' => $highscoreService->getHighscorePlayerAmount(),
            'highscoreCurrentPlayerRank' => $currentPlayerRank,
            'highscoreCurrentPlayerPage' => $currentPlayerPage,
            'highscoreCurrentPage' => $page,
            'highscoreCurrentType' => $type,
            'player' => $player,
            'highscoreAdminVisible' => $highscoreService->isAdminVisibleInHighscore(),
            'currentPlayerIsAdmin' => $player->isAdmin(),
        ]);
    }

    /**
     * Returns highscore AJAX paging content.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param HighscoreService $highscoreService
     * @return View
     */
    public function ajaxAlliance(Request $request, PlayerService $player, HighscoreService $highscoreService): View
    {
        // Check if we received type parameter, if so, use it to determine which highscore type to show.
        // 0 = points
        // 1 = economy
        // 2 = research
        // 3 = military
        $type = $this->resolveHighscoreType($request)->value;

        $highscoreService->setHighscoreType($type);

        // Check if we're searching for a specific alliance's rank
        $searchRelId = $request->input('searchRelId', null);
        if ($searchRelId) {
            // Get the rank of the searched alliance
            $searchedAllianceRank = $highscoreService->getHighscoreAllianceRank((int)$searchRelId);
            $page = $searchedAllianceRank > 0 ? max(1, (int)(floor($searchedAllianceRank / 100) + 1)) : 1;
        } else {
            // Current player's alliance rank
            $currentAllianceRank = 0;
            $currentAlliancePage = 1;

            $userAllianceId = $player->getUser()->alliance_id;
            if ($userAllianceId) {
                $currentAllianceRank = $highscoreService->getHighscoreAllianceRank($userAllianceId);
                if ($currentAllianceRank > 0) {
                    $currentAlliancePage = (int)floor($currentAllianceRank / 100) + 1;
                }
            }

            // Check if we received a page number, if so, use it instead of the current alliance rank.
            $page = $request->input('page', null);
            if (!empty($page)) {
                $page = max(1, (int)$page);
            } else {
                // Initial page based on current alliance rank (round to the nearest 100 floored).
                $page = max(1, (int)$currentAlliancePage);
            }
        }

        // Current alliance rank (for highlighting purposes)
        $currentAllianceRank = 0;
        $currentAlliancePage = 1;

        $userAllianceId = $player->getUser()->alliance_id;
        if ($userAllianceId) {
            $currentAllianceRank = $highscoreService->getHighscoreAllianceRank($userAllianceId);
            if ($currentAllianceRank > 0) {
                $currentAlliancePage = (int)floor($currentAllianceRank / 100) + 1;
            }
        }

        // Get highscore alliances content view statically to insert into page.
        return view('ingame.highscore.alliance_points')->with([
            'highscoreAlliances' => $highscoreService->getHighscoreAlliances(pageOn: $page),
            'highscoreAllianceAmount' => $highscoreService->getHighscoreAllianceAmount(),
            'highscoreCurrentAllianceRank' => $currentAllianceRank,
            'highscoreCurrentAlliancePage' => $currentAlliancePage,
            'highscoreCurrentPage' => $page,
            'highscoreCurrentType' => $type,
            'currentUserAllianceId' => $userAllianceId,
            'player' => $player,
        ]);
    }

    /**
     * Resolve and validate the requested highscore type, falling back to general score for unsupported types.
     */
    private function resolveHighscoreType(Request $request): HighscoreTypeEnum
    {
        $rawType = $request->input('type', HighscoreTypeEnum::general->value);
        $type = is_numeric($rawType) ? (int)$rawType : HighscoreTypeEnum::general->value;

        return HighscoreTypeEnum::tryFrom($type) ?? HighscoreTypeEnum::general;
    }
}
