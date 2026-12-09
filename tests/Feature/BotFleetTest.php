<?php

namespace Tests\Feature;

use OGame\Factories\PlayerServiceFactory;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Services\BotFleetService;
use OGame\Services\BotService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for colonising, scouting, expedition and raiding bots.
 */
class BotFleetTest extends IsolatedAccountTestCase
{
    public function testFleetSettingsDefaults(): void
    {
        $fleetService = app(BotFleetService::class);

        $this->assertTrue($fleetService->coloniseEnabled());
        $this->assertTrue($fleetService->raidEnabled());
        $this->assertFalse($fleetService->raidPlayersEnabled(), 'Raiding real players must be opt-in.');
        $this->assertTrue($fleetService->espionageEnabled());
        $this->assertTrue($fleetService->expeditionEnabled());
    }

    public function testSettingsCanBeSwitchedOff(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('bots_raid_enabled', 0);
        $settings->set('bots_colonise_enabled', 0);
        $settings->set('bots_espionage_enabled', 0);
        $settings->set('bots_expedition_enabled', 0);

        $fleetService = app(BotFleetService::class);
        $this->assertFalse($fleetService->raidEnabled());
        $this->assertFalse($fleetService->coloniseEnabled());
        $this->assertFalse($fleetService->espionageEnabled());
        $this->assertFalse($fleetService->expeditionEnabled());
    }

    /**
     * A bot with a colony ship but no astrophysics headroom does not launch a colonisation mission.
     */
    public function testBotWithoutFreeColonySlotDoesNotColonise(): void
    {
        $bot = app(BotService::class)->createBot('balanced', 2);
        app(BotService::class)->takeTurn($bot);

        $this->assertSame(0, FleetMission::where('user_id', $bot->id)->where('mission_type', 7)->count());
        $this->assertTrue(Planet::where('user_id', $bot->id)->exists());
    }

    /**
     * A raider never attacks a stronger target and never attacks when no other bot exists.
     */
    public function testRaiderWithoutTargetsDoesNotAttack(): void
    {
        $bot = app(BotService::class)->createBot('raider', 3);
        app(BotService::class)->takeTurn($bot);

        $this->assertSame(0, FleetMission::where('user_id', $bot->id)->where('mission_type', 1)->count());
    }

    /**
     * A raider with probes scouts an unscouted weaker bot first (mission_type 6), and attacks
     * (mission_type 1) on a subsequent turn once fresh espionage intel exists.
     */
    public function testRaiderScoutsTargetWithProbesBeforeAttacking(): void
    {
        $raider = app(BotService::class)->createBot('raider', 3);
        $targetBot = app(BotService::class)->createBot('miner', 1);

        $raiderPlanet = Planet::where('user_id', $raider->id)->where('planet_type', 1)->firstOrFail();
        $targetPlanet = Planet::where('user_id', $targetBot->id)->where('planet_type', 1)->firstOrFail();

        // Ensure both bots are in the same galaxy and raider has probes, attack ships, and fuel.
        $targetPlanet->galaxy = $raiderPlanet->galaxy;
        $targetPlanet->save();

        $raiderPlanet->espionage_probe = 5;
        $raiderPlanet->cruiser = 20;
        $raiderPlanet->deuterium = 500000;
        $raiderPlanet->save();

        $raiderPlayer = app(PlayerServiceFactory::class)->make($raider->id, true);
        $raiderPlayer->setResearchLevel('computer_technology', 5);
        $raiderPlayer->setResearchLevel('combustion_drive', 5);
        $raiderPlayer->setResearchLevel('impulse_drive', 5);
        $raiderPlayer->setResearchLevel('espionage_technology', 3);

        // Turn 1 (forced): scouts target with espionage probes instead of attacking blind.
        app(BotService::class)->takeTurn($raider, true);
        $probeMission = FleetMission::where('user_id', $raider->id)->where('mission_type', 6)->first();
        $this->assertNotNull($probeMission);
        $this->assertSame(0, FleetMission::where('user_id', $raider->id)->where('mission_type', 1)->count());

        // Turn 2 (forced): fresh espionage exists, so the raider follows up on the scouted planet.
        app(BotService::class)->takeTurn($raider, true);
        $attackMission = FleetMission::where('user_id', $raider->id)->where('mission_type', 1)->first();
        $this->assertNotNull($attackMission);
        $this->assertSame($probeMission->planet_id_to, $attackMission->planet_id_to);
    }

    /**
     * A bot with Astrophysics >= 1 and ships sends a 1-hour expedition to position 16; without
     * Astrophysics it does not launch an expedition.
     */
    public function testBotRunsExpeditionWhenAstrophysicsIsUnlocked(): void
    {
        $bot = app(BotService::class)->createBot('balanced', 2);
        $planet = Planet::where('user_id', $bot->id)->where('planet_type', 1)->firstOrFail();
        $planet->small_cargo = 10;
        $planet->espionage_probe = 2;
        $planet->deuterium = 500000;
        $planet->save();

        // Disable colonising so the forced turn focuses on expeditions.
        app(SettingsService::class)->set('bots_colonise_enabled', 0);

        // Astrophysics 0: cannot run expeditions.
        app(BotService::class)->takeTurn($bot, true);
        $this->assertSame(0, FleetMission::where('user_id', $bot->id)->where('mission_type', 15)->count());

        // Unlock Astrophysics 1 + drives: launches a 1-hour expedition to position 16.
        $player = app(PlayerServiceFactory::class)->make($bot->id, true);
        $player->setResearchLevel('astrophysics', 1);
        $player->setResearchLevel('combustion_drive', 3);

        app(BotService::class)->takeTurn($bot, true);
        $expedition = FleetMission::where('user_id', $bot->id)->where('mission_type', 15)->first();
        $this->assertNotNull($expedition);
        $this->assertSame(16, $expedition->position_to);
        $this->assertGreaterThan(0, $expedition->small_cargo);
    }
}
