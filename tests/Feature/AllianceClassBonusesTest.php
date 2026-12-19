<?php

namespace Tests\Feature;

use OGame\Enums\AllianceClass;
use OGame\Enums\CharacterClass;
use OGame\Factories\PlanetServiceFactory;
use OGame\GameMissions\ExpeditionMission;
use OGame\GameMissions\TransportMission;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Alliance;
use OGame\Models\AllianceMember;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\User;
use OGame\Services\AllianceClassService;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use Tests\IsolatedAccountTestCase;

/**
 * Verifies OGame-accurate passive gameplay bonuses for Traders, Warriors, and Researchers alliance classes.
 */
class AllianceClassBonusesTest extends IsolatedAccountTestCase
{
    private function requirePlayer(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);

        return $player;
    }

    private function putUserInAllianceWithClass(int $userId, AllianceClass|null $class): Alliance
    {
        $alliance = Alliance::create([
            'alliance_tag' => 'T' . random_int(100, 999),
            'alliance_name' => 'Bonus Test Alliance ' . random_int(100, 999),
            'founder_user_id' => $userId,
            'alliance_class' => $class?->value,
        ]);

        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $userId,
            'joined_at' => now(),
        ]);

        User::where('id', $userId)->update(['alliance_id' => $alliance->id]);
        $this->requirePlayer()->load($userId);

        return $alliance;
    }

    public function testTradersClassBoostsMineProductionEnergyStorageAndTransporterSpeed(): void
    {
        $this->planetSetObjectLevel('metal_mine', 10);
        $this->planetSetObjectLevel('solar_plant', 10);
        $this->planetSetObjectLevel('metal_store', 3);
        $this->planetService->updateResourceStorageStats();
        $this->planetService->reloadPlanet();

        $player = $this->requirePlayer();
        $baseMetalProd = $this->planetService->getObjectProduction('metal_mine')->metal->get();
        $baseEnergyProd = $this->planetService->getObjectProduction('solar_plant')->energy->get();
        $baseMetalStorage = $this->planetService->metalStorage()->get();
        $smallCargo = ObjectService::getUnitObjectByMachineName('small_cargo');
        $baseSmallCargoSpeed = $smallCargo->properties->speed->calculate($player)->totalValue;

        $this->putUserInAllianceWithClass($this->currentUserId, AllianceClass::TRADERS);

        $tradersMetalProd = $this->planetService->getObjectProduction('metal_mine')->metal->get();
        $tradersEnergyProd = $this->planetService->getObjectProduction('solar_plant')->energy->get();
        $tradersMetalStorage = $this->planetService->metalStorage()->get();
        $tradersSmallCargoSpeed = $smallCargo->properties->speed->calculate($player)->totalValue;

        $this->assertGreaterThan($baseMetalProd, $tradersMetalProd);
        $this->assertGreaterThan($baseEnergyProd, $tradersEnergyProd);
        $this->assertEquals((int)floor($baseMetalStorage * 1.10), $tradersMetalStorage);
        $this->assertGreaterThan($baseSmallCargoSpeed, $tradersSmallCargoSpeed);
        $this->assertEquals(
            $baseSmallCargoSpeed + intdiv($smallCargo->properties->speed->rawValue * 10, 100),
            $tradersSmallCargoSpeed
        );

        // Collector + Traders stacks additively (+100% + 10% = +110% cargo speed).
        $user = $player->getUser();
        $user->character_class = CharacterClass::COLLECTOR->value;
        $user->save();

        $stackedSpeed = $smallCargo->properties->speed->calculate($player)->totalValue;
        $this->assertGreaterThan($tradersSmallCargoSpeed, $stackedSpeed);
    }

    public function testWarriorsClassBoostsCombatStatsEspionageAndAllianceFlightSpeed(): void
    {
        $this->playerSetResearchLevel('weapon_technology', 5);
        $this->playerSetResearchLevel('shielding_technology', 5);
        $this->playerSetResearchLevel('armor_technology', 5);
        $this->playerSetResearchLevel('espionage_technology', 4);

        $player = $this->requirePlayer();
        $cruiser = ObjectService::getUnitObjectByMachineName('cruiser');
        $baseAttack = $cruiser->properties->attack->calculate($player)->totalValue;
        $baseShield = $cruiser->properties->shield->calculate($player)->totalValue;
        $baseHull = $cruiser->properties->structural_integrity->calculate($player)->totalValue;

        $alliance = $this->putUserInAllianceWithClass($this->currentUserId, AllianceClass::WARRIORS);

        $warriorsAttack = $cruiser->properties->attack->calculate($player)->totalValue;
        $warriorsShield = $cruiser->properties->shield->calculate($player)->totalValue;
        $warriorsHull = $cruiser->properties->structural_integrity->calculate($player)->totalValue;

        $this->assertGreaterThan($baseAttack, $warriorsAttack);
        $this->assertGreaterThan($baseShield, $warriorsShield);
        $this->assertGreaterThan($baseHull, $warriorsHull);

        $service = app(AllianceClassService::class);
        $this->assertEquals(1, $service->getAdditionalCombatResearchLevels($player->getUser()));
        $this->assertEquals(1, $service->getAdditionalEspionageResearchLevels($player->getUser()));

        // Verify Research page renders cleanly with bonus levels applied.
        $this->get('/research')->assertStatus(200);

        // Create a foreign player + planet to test +10% alliance-member flight speed.
        $allyUser = User::factory()->create();
        $origin = $this->planetService->getPlanetCoordinates();
        $targetPosition = $origin->position < 12 ? $origin->position + 2 : $origin->position - 2;
        $targetCoord = new Coordinate($origin->galaxy, $origin->system, $targetPosition);
        Planet::where('galaxy', $targetCoord->galaxy)
            ->where('system', $targetCoord->system)
            ->where('planet', $targetCoord->position)
            ->delete();

        $allyPlanetModel = new Planet();
        $allyPlanetModel->user_id = $allyUser->id;
        $allyPlanetModel->name = 'Ally Outpost';
        $allyPlanetModel->galaxy = $targetCoord->galaxy;
        $allyPlanetModel->system = $targetCoord->system;
        $allyPlanetModel->planet = $targetCoord->position;
        $allyPlanetModel->planet_type = 1;
        $allyPlanetModel->diameter = 12800;
        $allyPlanetModel->field_current = 0;
        $allyPlanetModel->field_max = 163;
        $allyPlanetModel->temp_min = 0;
        $allyPlanetModel->temp_max = 40;
        $allyPlanetModel->time_last_update = time();
        $allyPlanetModel->metal = 500;
        $allyPlanetModel->crystal = 500;
        $allyPlanetModel->deuterium = 0;
        $allyPlanetModel->destroyed = 0;
        $allyPlanetModel->save();

        $fleetMissionService = app(FleetMissionService::class);
        $transportMission = app(TransportMission::class);
        $units = new UnitCollection();
        $units->addUnit($cruiser, 5);

        $durationBeforeAlly = $fleetMissionService->calculateFleetMissionDuration(
            $this->planetService,
            $targetCoord,
            $units,
            $transportMission,
            10
        );

        // Put target into the same Warriors alliance.
        User::where('id', $allyUser->id)->update(['alliance_id' => $alliance->id]);
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $allyUser->id,
            'joined_at' => now(),
        ]);

        $durationWithAlly = $fleetMissionService->calculateFleetMissionDuration(
            $this->planetService,
            $targetCoord,
            $units,
            $transportMission,
            10
        );

        $this->assertLessThan($durationBeforeAlly, $durationWithAlly);
    }

    public function testResearchersClassBoostsExpeditionSpeedAndPlanetSizeBonus(): void
    {
        $fleetMissionService = app(FleetMissionService::class);
        $expeditionMission = app(ExpeditionMission::class);
        $largeCargo = ObjectService::getUnitObjectByMachineName('large_cargo');
        $units = new UnitCollection();
        $units->addUnit($largeCargo, 10);

        $origin = $this->planetService->getPlanetCoordinates();
        $expCoord = new Coordinate($origin->galaxy, $origin->system, 16);

        $baseDuration = $fleetMissionService->calculateFleetMissionDuration(
            $this->planetService,
            $expCoord,
            $units,
            $expeditionMission,
            10
        );

        $this->putUserInAllianceWithClass($this->currentUserId, AllianceClass::RESEARCHERS);

        $researchersDuration = $fleetMissionService->calculateFleetMissionDuration(
            $this->planetService,
            $expCoord,
            $units,
            $expeditionMission,
            10
        );

        $this->assertLessThan($baseDuration, $researchersDuration);

        $service = app(AllianceClassService::class);
        $this->assertEquals(0.05, $service->getPlanetSizeBonusRatio($this->requirePlayer()->getUser()));

        $planetFactory = app(PlanetServiceFactory::class);
        $this->assertNotNull($planetFactory);
    }
}
