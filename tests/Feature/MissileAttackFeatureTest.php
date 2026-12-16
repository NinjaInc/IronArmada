<?php

namespace Tests\Feature;

use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Services\SettingsService;
use Route;
use Tests\IsolatedAccountTestCase;

/**
 * Feature tests for missile attack functionality.
 */
class MissileAttackFeatureTest extends IsolatedAccountTestCase
{
    public function testMissileAttackRouteExists(): void
    {
        // Verify the route is registered
        $this->assertTrue(Route::has('galaxy.missile-attack'));
    }

    public function testMissileAttackOverlayRouteExists(): void
    {
        // Verify the overlay route is registered
        $this->assertTrue(Route::has('galaxy.missile-attack.overlay'));
    }

    public function testDestroyRocketsRouteExists(): void
    {
        // Verify the destroy rockets route is registered
        $this->assertTrue(Route::has('facilities.destroy-rockets'));
    }

    public function testValidationNoMissiles(): void
    {
        // Try to launch without missiles
        $response = $this->post(route('galaxy.missile-attack'), [
            'galaxy' => 1,
            'system' => 102,
            'position' => 5,
            'type' => 1,
            'missile_count' => 5,
            'target_priority' => 0,
        ]);

        $response->assertStatus(400);
        $response->assertJson(['success' => false]);
    }

    /**
     * Interplanetary missile flight duration scales with fleet_speed_war rather than hardcoded 1x.
     */
    public function testMissileFlightTimeRespectsWarFleetSpeed(): void
    {
        $foreignPlanet = $this->createForeignPlanet();
        $originCoords = $this->planetService->getPlanetCoordinates();

        // Place target 5 systems away in the same galaxy so distance = 5 -> (30 + 60*5) = 330s at 1x, 110s at 3x.
        $targetSystem = $originCoords->system <= 490 ? $originCoords->system + 5 : $originCoords->system - 5;
        $targetModel = Planet::findOrFail($foreignPlanet->getPlanetId());
        $targetModel->galaxy = $originCoords->galaxy;
        $targetModel->system = $targetSystem;
        $targetModel->save();

        // Give attacker impulse drive 5 (range 24 systems), missile silo 4, and 5 IPMs.
        $this->playerSetResearchLevel('impulse_drive', 5);
        $this->planetSetObjectLevel('missile_silo', 4);
        $this->planetAddUnit('interplanetary_missile', 5);

        resolve(SettingsService::class)->set('fleet_speed_war', 3);

        $overlayResponse = $this->get(route('galaxy.missile-attack.overlay', [
            'galaxy' => $targetModel->galaxy,
            'system' => $targetModel->system,
            'position' => $targetModel->planet,
            'type' => 1,
        ]));
        $overlayResponse->assertStatus(200);
        $overlayResponse->assertViewHas('flight_duration', 110);

        $launchResponse = $this->post(route('galaxy.missile-attack'), [
            'galaxy' => $targetModel->galaxy,
            'system' => $targetModel->system,
            'position' => $targetModel->planet,
            'type' => 1,
            'missile_count' => 2,
            'target_priority' => 0,
        ]);
        $launchResponse->assertStatus(200);
        $launchResponse->assertJson(['success' => true]);

        $mission = FleetMission::where('user_id', $this->currentUserId)
            ->where('mission_type', 10)
            ->latest('id')
            ->first();
        $this->assertNotNull($mission);
        $this->assertSame(110, $mission->time_arrival - $mission->time_departure);
    }
}
