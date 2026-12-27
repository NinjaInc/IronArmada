<?php

namespace Tests\Feature\FleetDispatch;

use Illuminate\Support\Facades\DB;
use Tests\FleetDispatchTestCase;

/**
 * Test that the fleet dispatch page embeds floored planet resources into JS.
 * This covers the #1131 send-all bug: getRounded() rounds up, so JS is told
 * more metal/crystal/deuterium than exists and max-cargo send fails.
 */
class FleetDispatchPageResourcesTest extends FleetDispatchTestCase
{
    protected int $missionType = 3;
    protected string $missionName = 'Transport';

    /**
     * No extra buildings or ships are required to render the fleet page.
     */
    protected function basicSetup(): void
    {
    }

    /**
     * Fractional planet resources must be floored into fleet JS, not rounded up.
     *
     * getRounded() would turn 4999.58 / 4999.59 / 9990.7 into 5000 / 5000 / 9991.
     */
    public function testFleetPageEmbedsFlooredPlanetResources(): void
    {
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update([
            'metal' => 4999.58,
            'crystal' => 4999.59,
            'deuterium' => 9990.7,
        ]);
        $this->planetService->reloadPlanet();

        $response = $this->get('/fleet');
        $response->assertStatus(200);

        $response->assertSee('var metalOnPlanet = 4999;', false);
        $response->assertSee('var crystalOnPlanet = 4999;', false);
        $response->assertSee('var deuteriumOnPlanet = 9990;', false);

        $response->assertDontSee('var metalOnPlanet = 5000;', false);
        $response->assertDontSee('var crystalOnPlanet = 5000;', false);
        $response->assertDontSee('var deuteriumOnPlanet = 9991;', false);
    }

    /**
     * Step 3 renders the Cargo & Plunder Auto-Balance Helper bar alongside ?metal=&crystal=&deuterium=&speed= pre-fill.
     */
    public function testFleetPageRendersCargoAndPlunderAutoBalanceHelper(): void
    {
        DB::table('planets')->where('id', $this->planetService->getPlanetId())->update([
            'metal' => 150000,
            'crystal' => 80000,
            'deuterium' => 40000,
        ]);
        $this->planetService->reloadPlanet();

        $response = $this->get(route('fleet.index', [
            'mission' => 3,
            'metal' => 50000,
            'crystal' => 20000,
            'deuterium' => 5000,
            'speed' => 70,
        ]));
        $response->assertStatus(200);

        // Cargo & Plunder Auto-Balance Helper container, meter, buttons, and live readouts
        $response->assertSee('id="iaCargoHelperBar"', false);
        $response->assertSee('id="iaCargoUtilMeterFill"', false);
        $response->assertSee('id="iaCargoUtilPct"', false);
        $response->assertSee('id="iaCargoUtilDetail"', false);
        $response->assertSee('id="iaCargoFreePill"', false);
        $response->assertSee('id="iaCargoOptimalMixBtn"', false);
        $response->assertSee('id="iaCargoFillRemainingBtn"', false);
        $response->assertSee('id="iaCargoClearBtn"', false);
        $response->assertSee('id="iaCargoFuelReserve"', false);
        $response->assertSee('id="iaCargoPlunderHint"', false);

        // Localized labels & loca JS entries
        $response->assertSee(__('t_ingame.fleet.cargo_util_label'));
        $response->assertSee(__('t_ingame.fleet.btn_load_optimal_mix'));
        $response->assertSee(__('t_ingame.fleet.btn_fill_remaining'));
        $response->assertSee(__('t_ingame.fleet.btn_clear_cargo'));
        $response->assertSee('"LOCA_FLEET_CARGO_FREE":', false);
        $response->assertSee('"LOCA_FLEET_CARGO_FUEL_RESERVED":', false);
        $response->assertSee('"LOCA_FLEET_CARGO_FUEL_WARNING":', false);
        $response->assertSee('"LOCA_FLEET_CARGO_PLUNDER_READY":', false);
        $response->assertSee('"LOCA_FLEET_CARGO_PLUNDER_REDUCED":', false);

        // Complements ?metal=&crystal=&deuterium=&speed= pre-fill cleanly
        $response->assertSee('var cargoMetal = 50000;', false);
        $response->assertSee('var cargoCrystal = 20000;', false);
        $response->assertSee('var cargoDeuterium = 5000;', false);
        $response->assertSee('var fleetSpeedValue = 7;', false);
    }
}
