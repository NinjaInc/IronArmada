<?php

namespace Tests\Feature\FleetDispatch;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Models\FleetUnion;
use OGame\Models\FleetUnionInvite;
use OGame\Models\User;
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

    /**
     * Step 3 renders the live Return-Time & Recall Preview panel right beside the speed slider
     * with UTC clock readouts, server UTC epoch sync, localized JS strings, and ?speed= integration.
     */
    public function testFleetPageRendersReturnTimeAndRecallPreviewPanel(): void
    {
        $response = $this->get(route('fleet.index', [
            'mission' => 4,
            'speed' => 60,
        ]));
        $response->assertStatus(200);

        // Timing preview container & live UTC clock slots
        $response->assertSee('id="iaFleetTimingPreview"', false);
        $response->assertSee('id="iaTimingSpeedBadge"', false);
        $response->assertSee('id="iaTimingHoldBadge"', false);
        $response->assertSee('id="iaTimingNowUtc"', false);
        $response->assertSee('id="iaTimingArrivalCard"', false);
        $response->assertSee('id="iaTimingArrivalUtc"', false);
        $response->assertSee('id="iaTimingArrivalDay"', false);
        $response->assertSee('id="iaTimingArrivalSub"', false);
        $response->assertSee('id="iaTimingReturnCard"', false);
        $response->assertSee('id="iaTimingReturnUtc"', false);
        $response->assertSee('id="iaTimingReturnDay"', false);
        $response->assertSee('id="iaTimingReturnSub"', false);
        $response->assertSee('id="iaTimingRecallCard"', false);
        $response->assertSee('id="iaTimingRecallTriggerUtc"', false);
        $response->assertSee('id="iaTimingRecallDay"', false);
        $response->assertSee('id="iaTimingRecallLandsSub"', false);

        // Reflects ?speed=60 pre-fill on initial badge render and injects server UTC epoch
        $response->assertSee(__('t_ingame.fleet.timing_speed_badge', ['pct' => 60]));
        $response->assertSee('var iaFleetServerNowEpoch = ', false);

        // Localized headers & JS loca strings
        $response->assertSee(__('t_ingame.fleet.timing_preview_title'));
        $response->assertSee(__('t_ingame.fleet.timing_arrival_utc'));
        $response->assertSee(__('t_ingame.fleet.timing_return_utc'));
        $response->assertSee(__('t_ingame.fleet.timing_recall_utc'));
        $response->assertSee('"LOCA_FLEET_TIMING_NOW_UTC":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_SPEED_BADGE":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_HOLD_BADGE":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_ARRIVAL_SUB":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_ARRIVAL_ACS_SUB":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_RETURN_SUB":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_RETURN_HOLD_SUB":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_DEPLOY_ONEWAY":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_DEPLOY_SUB":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_RECALL_LANDS_SUB":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_RECALL_TOOLTIP":', false);
        $response->assertSee('"LOCA_FLEET_TIMING_UNAVAILABLE":', false);

        // Default speed (no ?speed=) displays 100% Speed badge
        $defaultResponse = $this->get(route('fleet.index'));
        $defaultResponse->assertStatus(200);
        $defaultResponse->assertSee(__('t_ingame.fleet.timing_speed_badge', ['pct' => 100]));
    }

    /**
     * When the commander has no active ACS unions, /fleet omits the Quick-Join bar and keeps #iaAcsSyncPreview hidden.
     */
    public function testFleetPageHidesAcsQuickJoinWhenNoActiveUnionsExist(): void
    {
        $response = $this->get(route('fleet.index'));
        $response->assertStatus(200);

        $response->assertDontSee('id="iaAcsQuickJoinBar"', false);
        $response->assertSee('id="iaAcsSyncPreview"', false);
        $response->assertSee('var unionID = 0;', false);
        $response->assertSee('var unions = [];', false);
        $response->assertSee('"LOCA_FLEET_ACS_SYNC_STATUS_SYNCED":', false);
        $response->assertSee('"LOCA_FLEET_ACS_SYNC_STATUS_WINDOW":', false);
        $response->assertSee('"LOCA_FLEET_ACS_SYNC_STATUS_TOO_SLOW":', false);
        $response->assertSee('"LOCA_FLEET_ACS_SYNC_AUTOFIT_BTN":', false);
    }

    /**
     * /fleet surfaces active invited ACS unions in the Quick-Join strip with enriched +30% slow-down window metadata,
     * hides uninvited or expired unions, and supports ?union= deep-link pre-selection.
     */
    public function testFleetPageRendersAcsQuickJoinAndArrivalSyncPreviewForActiveInvitedUnions(): void
    {
        $frozenNow = Date::createFromTimestamp(1767090000);
        Date::setTestNow($frozenNow);

        $allyUser = User::factory()->create();
        $createdUnionIds = [];
        $createdMissionIds = [];

        try {
            $nowTs = (int)$frozenNow->timestamp;
            $unionArrivalTs = $nowTs + 1000; // remaining = 1000s => max +30% delay = 300s => max arrival = $nowTs + 1300
            $expectedUnionUtc = Date::createFromTimestamp($unionArrivalTs)->utc()->format('H:i:s') . ' UTC';

            // 1. Active union where current player is invited
            $invitedUnion = FleetUnion::create([
                'user_id' => $allyUser->id,
                'name' => 'StrikeAlpha',
                'galaxy_to' => 2,
                'system_to' => 45,
                'position_to' => 8,
                'planet_type_to' => 1,
                'time_arrival' => $unionArrivalTs,
                'max_fleets' => 16,
                'max_players' => 5,
            ]);
            $createdUnionIds[] = $invitedUnion->id;

            FleetUnionInvite::create([
                'fleet_union_id' => $invitedUnion->id,
                'user_id' => $this->currentUserId,
            ]);

            $createdMissionIds[] = DB::table('fleet_missions')->insertGetId([
                'user_id' => $allyUser->id,
                'planet_id_from' => $this->planetService->getPlanetId(),
                'galaxy_from' => 1,
                'system_from' => 1,
                'position_from' => 1,
                'type_from' => 1,
                'galaxy_to' => 2,
                'system_to' => 45,
                'position_to' => 8,
                'type_to' => 1,
                'mission_type' => 2,
                'time_departure' => $nowTs - 200,
                'time_arrival' => $unionArrivalTs,
                'light_fighter' => 10,
                'processed' => 0,
                'canceled' => 0,
                'union_id' => $invitedUnion->id,
                'union_slot' => 1,
            ]);

            // 2. Active union where current player is NOT invited (must be excluded)
            $uninvitedUnion = FleetUnion::create([
                'user_id' => $allyUser->id,
                'name' => 'SecretStrike',
                'galaxy_to' => 3,
                'system_to' => 12,
                'position_to' => 4,
                'planet_type_to' => 1,
                'time_arrival' => $unionArrivalTs + 500,
                'max_fleets' => 16,
                'max_players' => 5,
            ]);
            $createdUnionIds[] = $uninvitedUnion->id;

            $createdMissionIds[] = DB::table('fleet_missions')->insertGetId([
                'user_id' => $allyUser->id,
                'planet_id_from' => $this->planetService->getPlanetId(),
                'galaxy_from' => 1,
                'system_from' => 1,
                'position_from' => 1,
                'type_from' => 1,
                'galaxy_to' => 3,
                'system_to' => 12,
                'position_to' => 4,
                'type_to' => 1,
                'mission_type' => 2,
                'time_departure' => $nowTs - 100,
                'time_arrival' => $unionArrivalTs + 500,
                'light_fighter' => 5,
                'processed' => 0,
                'canceled' => 0,
                'union_id' => $uninvitedUnion->id,
                'union_slot' => 1,
            ]);

            // 3. Expired union where current player WAS invited (must be excluded)
            $expiredUnion = FleetUnion::create([
                'user_id' => $allyUser->id,
                'name' => 'ExpiredStrike',
                'galaxy_to' => 4,
                'system_to' => 9,
                'position_to' => 6,
                'planet_type_to' => 1,
                'time_arrival' => $nowTs - 60,
                'max_fleets' => 16,
                'max_players' => 5,
            ]);
            $createdUnionIds[] = $expiredUnion->id;

            FleetUnionInvite::create([
                'fleet_union_id' => $expiredUnion->id,
                'user_id' => $this->currentUserId,
            ]);

            $createdMissionIds[] = DB::table('fleet_missions')->insertGetId([
                'user_id' => $allyUser->id,
                'planet_id_from' => $this->planetService->getPlanetId(),
                'galaxy_from' => 1,
                'system_from' => 1,
                'position_from' => 1,
                'type_from' => 1,
                'galaxy_to' => 4,
                'system_to' => 9,
                'position_to' => 6,
                'type_to' => 1,
                'mission_type' => 2,
                'time_departure' => $nowTs - 600,
                'time_arrival' => $nowTs - 60,
                'light_fighter' => 5,
                'processed' => 0,
                'canceled' => 0,
                'union_id' => $expiredUnion->id,
                'union_slot' => 1,
            ]);

            // Base /fleet load: shows invited active union, hides uninvited & expired unions
            $response = $this->get(route('fleet.index'));
            $response->assertStatus(200);

            $response->assertSee('id="iaAcsQuickJoinBar"', false);
            $response->assertSee(__('t_ingame.fleet.acs_quick_join_title'));
            $response->assertSee('StrikeAlpha');
            $response->assertSee('[2:45:8]');
            $response->assertSee($expectedUnionUtc);
            $response->assertSee(__('t_ingame.fleet.acs_quick_join_slots', [
                'fleets' => 1,
                'max_fleets' => 16,
                'players' => 1,
                'max_players' => 5,
            ]));
            $response->assertSee('js-ia-acs-quick-join', false);
            $response->assertDontSee('SecretStrike');
            $response->assertDontSee('ExpiredStrike');

            // Arrival Sync Preview DOM slots next to Step 3 speed slider
            $response->assertSee('id="iaAcsSyncPreview"', false);
            $response->assertSee('id="iaAcsSyncUnionBadge"', false);
            $response->assertSee('id="iaAcsSyncStatusPill"', false);
            $response->assertSee('id="iaAcsSyncUnionUtc"', false);
            $response->assertSee('id="iaAcsSyncWindowUtc"', false);
            $response->assertSee('id="iaAcsSyncFleetUtc"', false);
            $response->assertSee('id="iaAcsSyncMeterFill"', false);
            $response->assertSee('id="iaAcsAutoFitSpeedBtn"', false);
            $response->assertSee('id="iaAcsSyncClearBtn"', false);

            // Verify enriched unions JS payload includes exact +30% delay math
            $html = $response->getContent();
            $this->assertIsString($html);
            $matched = preg_match('/var unions = (\[.*?\]);/', $html, $matches);
            $this->assertSame(1, $matched);
            $this->assertArrayHasKey(1, $matches);
            $decodedUnions = json_decode($matches[1], true);
            $this->assertIsArray($decodedUnions);
            $this->assertCount(1, $decodedUnions);
            $this->assertSame($invitedUnion->id, $decodedUnions[0]['id']);
            $this->assertSame('StrikeAlpha', $decodedUnions[0]['name']);
            $this->assertSame(1, $decodedUnions[0]['fleet_count']);
            $this->assertSame(16, $decodedUnions[0]['max_fleets']);
            $this->assertSame(1, $decodedUnions[0]['player_count']);
            $this->assertSame(5, $decodedUnions[0]['max_players']);
            $this->assertTrue($decodedUnions[0]['can_join']);
            $this->assertSame(30, $decodedUnions[0]['max_delay_pct']);
            $this->assertSame(300, $decodedUnions[0]['max_delay_seconds']);
            $this->assertSame($unionArrivalTs + 300, $decodedUnions[0]['max_arrival_time']);

            // Deep-link ?union=<invitedUnionId> pre-selects the union, coordinates, mission=2, and reveals #iaAcsSyncPreview
            $preselectedResponse = $this->get(route('fleet.index', ['union' => $invitedUnion->id]));
            $preselectedResponse->assertStatus(200);
            $preselectedResponse->assertSee('var unionID = ' . $invitedUnion->id . ';', false);
            $preselectedResponse->assertSee('var mission = 2;', false);
            $preselectedResponse->assertSee('"galaxy": 2,', false);
            $preselectedResponse->assertSee('"system": 45,', false);
            $preselectedResponse->assertSee('"position": 8,', false);
            $preselectedResponse->assertSee('ia-acs-qj-card is-selected', false);
            $preselectedResponse->assertSee(__('t_ingame.fleet.acs_quick_join_active'));

            // Passing an uninvited union ID must NOT pre-select it
            $unauthorizedResponse = $this->get(route('fleet.index', ['union' => $uninvitedUnion->id]));
            $unauthorizedResponse->assertStatus(200);
            $unauthorizedResponse->assertSee('var unionID = 0;', false);
        } finally {
            Date::setTestNow();

            if (!empty($createdMissionIds)) {
                DB::table('fleet_missions')->whereIn('parent_id', $createdMissionIds)->delete();
                DB::table('fleet_missions')->whereIn('id', $createdMissionIds)->delete();
            }
            if (!empty($createdUnionIds)) {
                DB::table('fleet_missions')->whereIn('union_id', $createdUnionIds)->update(['union_id' => null, 'union_slot' => null]);
                DB::table('fleet_union_invites')->whereIn('fleet_union_id', $createdUnionIds)->delete();
                DB::table('fleet_unions')->whereIn('id', $createdUnionIds)->delete();
            }
            DB::table('users')->where('id', $allyUser->id)->delete();
        }
    }
}
