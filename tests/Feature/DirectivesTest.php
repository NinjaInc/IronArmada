<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\FleetMission;
use OGame\Models\User;
use OGame\Services\DirectiveService;
use OGame\Services\UserPreferencesService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for the dark matter directives (daily and weekly objectives).
 */
class DirectivesTest extends IsolatedAccountTestCase
{
    public function testDirectivesPageLoads(): void
    {
        $response = $this->get('/directives');

        $response->assertStatus(200);
        $response->assertSee(__('t_ingame.directives.title'));
    }

    public function testNothingIsClaimableBeforeProgress(): void
    {
        $directiveService = app(DirectiveService::class);
        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);

        $directives = $directiveService->forPlayer($player);
        $this->assertCount(count(DirectiveService::DEFINITIONS), $directives);
        foreach ($directives as $directive) {
            $this->assertFalse($directive['complete']);
            $this->assertFalse($directive['claimed']);
        }

        $this->assertSame(0, $directiveService->claim($player, 'daily_build'));
        $this->assertSame(0, $directiveService->claim($player, 'does_not_exist'));
    }

    public function testCompletedDirectivePaysOnceOnly(): void
    {
        $directiveService = app(DirectiveService::class);
        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);

        // Open the period (takes the baseline), then raise a building level so "daily_build" completes.
        $directiveService->forPlayer($player);
        $this->planetSetObjectLevel('metal_mine', $this->planetService->getObjectLevel('metal_mine') + 3);

        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        $before = (int)User::findOrFail($this->currentUserId)->dark_matter;

        $awarded = $directiveService->claim($player, 'daily_build');
        $this->assertSame(DirectiveService::DEFINITIONS['daily_build']['reward'], $awarded);
        $this->assertSame($before + $awarded, (int)User::findOrFail($this->currentUserId)->dark_matter);

        $this->assertSame(0, $directiveService->claim($player, 'daily_build'), 'A directive pays once per period.');
    }

    /**
     * Completing and collecting all 5 daily directives unlocks the Daily Sweep bonus directive.
     */
    public function testDailySweepUnlocksAfterAllFiveDailyDirectivesAreCollected(): void
    {
        $directiveService = app(DirectiveService::class);
        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);
        $directiveService->forPlayer($player);

        // 1. Buildings +3
        $this->planetSetObjectLevel('metal_mine', $this->planetService->getObjectLevel('metal_mine') + 3);
        // 2. Research +1
        $this->playerSetResearchLevel('energy_technology', $player->getResearchLevel('energy_technology') + 1);
        // 3. Missions: 2 espionage (type 6) + 1 expedition (type 15) also satisfy daily_fleet (2+ missions)
        $now = (int)Date::now()->timestamp;
        foreach ([6, 6, 15, 8, 8, 8] as $missionType) {
            $mission = new FleetMission();
            $mission->user_id = $this->currentUserId;
            $mission->planet_id_from = $this->planetService->getPlanetId();
            $mission->type_from = 1;
            $mission->galaxy_from = 1;
            $mission->system_from = 1;
            $mission->position_from = 1;
            $mission->type_to = $missionType === 15 ? 1 : ($missionType === 8 ? 2 : 1);
            $mission->galaxy_to = 1;
            $mission->system_to = 1;
            $mission->position_to = $missionType === 15 ? 16 : 2;
            $mission->mission_type = $missionType;
            $mission->time_departure = $now;
            $mission->time_arrival = $now + 60;
            $mission->processed = 0;
            $mission->canceled = 0;
            $mission->save();
        }

        $player = resolve(PlayerServiceFactory::class)->make($this->currentUserId, true);

        // Weekly recycle directive (3 debris harvests) is also claimable now.
        $this->assertSame(DirectiveService::DEFINITIONS['weekly_recycle']['reward'], $directiveService->claim($player, 'weekly_recycle'));

        // Sweep is not claimable until all 5 daily directives have been collected.
        $this->assertSame(0, $directiveService->claim($player, 'daily_sweep'));

        foreach (['daily_build', 'daily_research', 'daily_fleet', 'daily_espionage', 'daily_expedition'] as $key) {
            $this->assertSame(DirectiveService::DEFINITIONS[$key]['reward'], $directiveService->claim($player, $key));
        }

        // Now Daily Sweep pays out once.
        $this->assertSame(DirectiveService::DEFINITIONS['daily_sweep']['reward'], $directiveService->claim($player, 'daily_sweep'));
        $this->assertSame(0, $directiveService->claim($player, 'daily_sweep'));
    }

    /**
     * Galaxy AJAX endpoint honors the player's showActivityMinutes option preference.
     */
    public function testGalaxyRespectsShowActivityMinutesOption(): void
    {
        $coord = $this->planetService->getPlanetCoordinates();

        $findSlot = static function (array $slots, int $position): array|null {
            foreach ($slots as $slot) {
                if (($slot['position'] ?? null) === $position) {
                    return $slot;
                }
            }

            return null;
        };

        // Default preference is enabled (1 -> showMinutes: true).
        $defaultResponse = $this->post('/ajax/galaxy', [
            'galaxy' => $coord->galaxy,
            'system' => $coord->system,
        ]);
        $defaultResponse->assertStatus(200);
        $defaultSlot = $findSlot((array)$defaultResponse->json('system.galaxyContent'), $coord->position);
        $this->assertNotNull($defaultSlot);
        $this->assertTrue($defaultSlot['planets'][0]['activity']['showMinutes']);

        // Disable "Detailed activity display" in player preferences -> showMinutes: false.
        $user = User::findOrFail($this->currentUserId);
        $prefs = UserPreferencesService::forUser($user);
        $prefs['showActivityMinutes'] = 0;
        $user->preferences = $prefs;
        $user->save();

        $disabledResponse = $this->post('/ajax/galaxy', [
            'galaxy' => $coord->galaxy,
            'system' => $coord->system,
        ]);
        $disabledResponse->assertStatus(200);
        $disabledSlot = $findSlot((array)$disabledResponse->json('system.galaxyContent'), $coord->position);
        $this->assertNotNull($disabledSlot);
        $this->assertFalse($disabledSlot['planets'][0]['activity']['showMinutes']);
    }
}
