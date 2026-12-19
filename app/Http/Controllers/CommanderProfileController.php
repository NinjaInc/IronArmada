<?php

namespace OGame\Http\Controllers;

use Illuminate\View\View;
use OGame\Models\User;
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

    private function renderProfile(User $targetUser, PlayerService $viewer, CommanderProfileService $profileService): View
    {
        $this->setBodyId('profile');

        return view('ingame.profile.show', [
            'profile' => $profileService->buildProfile($targetUser),
            'is_own_profile' => $targetUser->id === $viewer->getId(),
        ]);
    }
}
