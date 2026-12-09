<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\DebrisField;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Services\BotFleetService;
use OGame\Services\BotService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Tests for colonising, scouting, expedition, recycling, fleetsaving and raiding bots.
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
        $this->assertTrue($fleetService->recycleEnabled());
        $this->assertTrue($fleetService->fleetsaveEnabled());
    }

    public function testSettingsCanBeSwitchedOff(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('bots_raid_enabled', 0);
        $settings->set('bots_colonise_enabled', 0);
        $settings->set('bots_espionage_enabled', 0);
        $settings->set('bots_expedition_enabled', 0);
        $settings->set('bots_recycle_enabled', 0);
        $settings->set('bots_fleetsave_enabled', 0);

        $fleetService = app(BotFleetService::class);
        $this->assertFalse($fleetService->raidEnabled());
        $this->assertFalse($fleetService->coloniseEnabled());
        $this->assertFalse($fleetService->espionageEnabled());
        $this->assertFalse($fleetService->expeditionEnabled());
        $this->assertFalse($fleetService->recycleEnabled());
        $this->assertFalse($fleetService->fleetsaveEnabled());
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

    /**
     * A bot with Recyclers harvests a nearby debris field (mission_type 8, target type DebrisField).
     */
    public function testBotHarvestsNearbyDebrisFieldWithRecyclers(): void
    {
        $bot = app(BotService::class)->createBot('balanced', 2);
        $planet = Planet::where('user_id', $bot->id)->where('planet_type', 1)->firstOrFail();
        $planet->recycler = 5;
        $planet->deuterium = 500000;
        $planet->save();

        $player = app(PlayerServiceFactory::class)->make($bot->id, true);
        $player->setResearchLevel('combustion_drive', 6);
        $player->setResearchLevel('computer_technology', 3);

        // Create a nearby 35,000-resource debris field (needs 2 recyclers at 20,000 capacity each).
        DebrisField::create([
            'galaxy' => $planet->galaxy,
            'system' => $planet->system,
            'planet' => $planet->planet,
            'metal' => 25000,
            'crystal' => 10000,
            'deuterium' => 0,
        ]);

        app(SettingsService::class)->set('bots_colonise_enabled', 0);

        app(BotService::class)->takeTurn($bot);

        $recycle = FleetMission::where('user_id', $bot->id)->where('mission_type', 8)->first();
        $this->assertNotNull($recycle);
        $this->assertSame(2, $recycle->type_to); // PlanetType::DebrisField
        $this->assertSame(2, $recycle->recycler);
        $this->assertSame($planet->galaxy, $recycle->galaxy_to);
        $this->assertSame($planet->system, $recycle->system_to);
        $this->assertSame($planet->planet, $recycle->position_to);
    }

    /**
     * Hard bots fleetsave movable ships via Deployment when an attack is arriving within 30 minutes,
     * while Easy/Normal bots stay raidable and do not fleetsave.
     */
    public function testHardBotFleetsavesWhenAttackedWhileNormalBotDoesNot(): void
    {
        $attacker = app(BotService::class)->createBot('raider', 3);
        $hardBot = app(BotService::class)->createBot('balanced', 3);
        $normalBot = app(BotService::class)->createBot('balanced', 2);

        $hardPlanets = Planet::where('user_id', $hardBot->id)->where('planet_type', 1)->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(2, $hardPlanets->count());
        $hardHome = $hardPlanets->get(0);
        $hardColony = $hardPlanets->get(1);
        $this->assertInstanceOf(Planet::class, $hardHome);
        $this->assertInstanceOf(Planet::class, $hardColony);

        $hardHome->cruiser = 10;
        $hardHome->large_cargo = 5;
        $hardHome->metal = 50000;
        $hardHome->crystal = 25000;
        $hardHome->deuterium = 500000;
        $hardHome->save();

        $hardPlayer = app(PlayerServiceFactory::class)->make($hardBot->id, true);
        $hardPlayer->setResearchLevel('combustion_drive', 6);
        $hardPlayer->setResearchLevel('impulse_drive', 6);
        $hardPlayer->setResearchLevel('computer_technology', 3);

        $normalHome = Planet::where('user_id', $normalBot->id)->where('planet_type', 1)->orderBy('id')->firstOrFail();
        $normalHome->cruiser = 10;
        $normalHome->deuterium = 500000;
        $normalHome->save();

        $normalPlayer = app(PlayerServiceFactory::class)->make($normalBot->id, true);
        $normalPlayer->setResearchLevel('combustion_drive', 6);
        $normalPlayer->setResearchLevel('impulse_drive', 6);
        $normalPlayer->setResearchLevel('computer_technology', 3);

        $now = (int)Date::now()->timestamp;
        $attackerHome = Planet::where('user_id', $attacker->id)->where('planet_type', 1)->firstOrFail();

        // Schedule incoming attacks arriving in 10 minutes on both bots.
        foreach ([$hardHome, $normalHome] as $targetPlanet) {
            $incoming = new FleetMission();
            $incoming->user_id = $attacker->id;
            $incoming->planet_id_from = $attackerHome->id;
            $incoming->type_from = 1;
            $incoming->galaxy_from = $attackerHome->galaxy;
            $incoming->system_from = $attackerHome->system;
            $incoming->position_from = $attackerHome->planet;
            $incoming->planet_id_to = $targetPlanet->id;
            $incoming->type_to = 1;
            $incoming->galaxy_to = $targetPlanet->galaxy;
            $incoming->system_to = $targetPlanet->system;
            $incoming->position_to = $targetPlanet->planet;
            $incoming->mission_type = 1;
            $incoming->time_departure = $now - 60;
            $incoming->time_arrival = $now + 600;
            $incoming->processed = 0;
            $incoming->canceled = 0;
            $incoming->light_fighter = 50;
            $incoming->save();
        }

        app(BotService::class)->takeTurn($hardBot);
        app(BotService::class)->takeTurn($normalBot);

        // Hard bot deployed its ships to its second planet.
        $fleetsave = FleetMission::where('user_id', $hardBot->id)->where('mission_type', 4)->first();
        $this->assertNotNull($fleetsave);
        $this->assertSame($hardColony->id, $fleetsave->planet_id_to);
        $this->assertSame(10, $fleetsave->cruiser);
        $this->assertSame(5, $fleetsave->large_cargo);

        // Normal bot did NOT fleetsave.
        $this->assertSame(0, FleetMission::where('user_id', $normalBot->id)->where('mission_type', 4)->count());
    }
}
