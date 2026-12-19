<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Models\User;
use OGame\Services\AchievementService;
use OGame\Services\CommanderProfileService;
use OGame\Services\PlayerService;

class CommanderProfileController extends OGameController
{
    public function self(PlayerService $player, CommanderProfileService $profileService): View
    {
        return $this->renderProfile($player->getUser(), $player, $profileService);
    }

    public function show(int $userId, PlayerService $player, CommanderProfileService $profileService): View
    {
        $targetUser = User::findOrFail($userId);

        return $this->renderProfile($targetUser, $player, $profileService);
    }

    public function claimMedal(
        Request $request,
        PlayerService $player,
        CommanderProfileService $profileService,
        AchievementService $achievementService,
    ): RedirectResponse {
        $user = $player->getUser();
        $key = (string)$request->input('achievement_key', '');

        // Ensure newly earned milestones are synced before claiming.
        $profileService->buildProfile($user);

        try {
            $rewardDm = $achievementService->claimReward($user, $key);

            return redirect()
                ->route('profile.self')
                ->with('success', __('t_ingame.medals.msg_claimed', ['dm' => number_format($rewardDm)]));
        } catch (Exception $e) {
            return redirect()
                ->route('profile.self')
                ->with('error', $e->getMessage());
        }
    }

    public function claimAllMedals(
        PlayerService $player,
        CommanderProfileService $profileService,
        AchievementService $achievementService,
    ): RedirectResponse {
        $user = $player->getUser();

        // Ensure newly earned milestones are synced before claiming.
        $profileService->buildProfile($user);

        try {
            $result = $achievementService->claimAllRewards($user);

            return redirect()
                ->route('profile.self')
                ->with('success', __('t_ingame.medals.msg_claimed_all', [
                    'count' => $result['claimed_count'],
                    'dm' => number_format($result['total_dm']),
                ]));
        } catch (Exception $e) {
            return redirect()
                ->route('profile.self')
                ->with('error', $e->getMessage());
        }
    }

    private function renderProfile(User $targetUser, PlayerService $viewer, CommanderProfileService $profileService): View
    {
        $this->setBodyId('profile');

        return view('ingame.profile.show', [
            'profile' => $profileService->buildProfile($targetUser),
            'is_own_profile' => $targetUser->id === $viewer->getId(),
        ]);
    }
}
