<?php

namespace OGame\Services;

/**
 * Computes OGame-accurate multi-wave staggered raid plunder plans (e.g. 50% -> 25% -> 12.5%
 * standard, or 75% -> 18.75% -> 4.69% Discoverer) with exact Hyperspace-adjusted Small/Large
 * Cargo counts and 1-click Fleet Dispatch URLs per wave.
 */
class RaidWavePlannerService
{
    public const MIN_WAVES = 1;
    public const DEFAULT_WAVES = 3;
    public const MAX_WAVES = 6;

    /**
     * Build a staggered multi-wave farming plan for a target's stored resources.
     *
     * @param array{galaxy: int, system: int, position: int, planet_type: int}|null $targetCoords
     * @param array{metal: int, crystal: int, deuterium: int}|null $wave1ActualLoot
     * @return array{
     *     loot_percentage: int,
     *     small_cargo_cap: int,
     *     large_cargo_cap: int,
     *     initial_resources: array{metal: int, crystal: int, deuterium: int, total: int},
     *     total_plunder: array{metal: int, crystal: int, deuterium: int, total: int},
     *     total_small_cargos: int,
     *     total_large_cargos: int,
     *     remaining_after_all: array{metal: int, crystal: int, deuterium: int, total: int},
     *     capture_percentage: float,
     *     used_simulated_wave1: bool,
     *     wave1_under_capacity: bool,
     *     waves: array<int, array{
     *         wave: int,
     *         is_simulated: bool,
     *         metal: int,
     *         crystal: int,
     *         deuterium: int,
     *         total: int,
     *         share_of_initial_pct: float,
     *         cumulative_total: int,
     *         cumulative_pct: float,
     *         remaining_metal: int,
     *         remaining_crystal: int,
     *         remaining_deuterium: int,
     *         remaining_total: int,
     *         small_cargos: int,
     *         large_cargos: int,
     *         raid_sc_url: string|null,
     *         raid_lc_url: string|null
     *     }>
     * }
     */
    public function buildPlan(
        int $metal,
        int $crystal,
        int $deuterium,
        int $lootPercentage,
        int $smallCargoCap,
        int $largeCargoCap,
        int $maxWaves = self::DEFAULT_WAVES,
        array|null $targetCoords = null,
        array|null $wave1ActualLoot = null,
    ): array {
        $initM = max(0, $metal);
        $initC = max(0, $crystal);
        $initD = max(0, $deuterium);
        $initTotal = $initM + $initC + $initD;

        $lootPct = max(1, min(100, $lootPercentage));
        $lootFactor = $lootPct / 100;
        $scCap = max(1, $smallCargoCap);
        $lcCap = max(1, $largeCargoCap);
        $wavesLimit = max(self::MIN_WAVES, min(self::MAX_WAVES, $maxWaves));

        $theoreticalWave1Total = (int)(
            floor($initM * $lootFactor)
            + floor($initC * $lootFactor)
            + floor($initD * $lootFactor)
        );

        $remM = $initM;
        $remC = $initC;
        $remD = $initD;

        $cumM = 0;
        $cumC = 0;
        $cumD = 0;
        $totalSc = 0;
        $totalLc = 0;
        $usedSimulatedWave1 = false;
        $wave1UnderCapacity = false;

        $waves = [];

        for ($waveNum = 1; $waveNum <= $wavesLimit; $waveNum++) {
            $isSimulated = false;
            if ($waveNum === 1 && $wave1ActualLoot !== null) {
                $wM = min($remM, max(0, (int)$wave1ActualLoot['metal']));
                $wC = min($remC, max(0, (int)$wave1ActualLoot['crystal']));
                $wD = min($remD, max(0, (int)$wave1ActualLoot['deuterium']));
                $isSimulated = true;
                $usedSimulatedWave1 = true;
            } else {
                $wM = (int)floor($remM * $lootFactor);
                $wC = (int)floor($remC * $lootFactor);
                $wD = (int)floor($remD * $lootFactor);
            }

            $wTotal = $wM + $wC + $wD;

            // Stop adding trailing empty follow-up waves once the target is exhausted.
            if ($waveNum > 1 && $wTotal <= 0) {
                break;
            }

            if ($waveNum === 1 && $isSimulated && $wTotal < $theoreticalWave1Total) {
                $wave1UnderCapacity = true;
            }

            $remM = max(0, $remM - $wM);
            $remC = max(0, $remC - $wC);
            $remD = max(0, $remD - $wD);
            $remTotal = $remM + $remC + $remD;

            $cumM += $wM;
            $cumC += $wC;
            $cumD += $wD;
            $cumTotal = $cumM + $cumC + $cumD;

            $scNeeded = $wTotal > 0 ? (int)ceil($wTotal / $scCap) : 0;
            $lcNeeded = $wTotal > 0 ? (int)ceil($wTotal / $lcCap) : 0;
            $totalSc += $scNeeded;
            $totalLc += $lcNeeded;

            $shareOfInitialPct = $initTotal > 0 ? round(($wTotal / $initTotal) * 100, 1) : 0.0;
            $cumulativePct = $initTotal > 0 ? round(($cumTotal / $initTotal) * 100, 1) : 0.0;

            $raidScUrl = null;
            $raidLcUrl = null;
            if ($targetCoords !== null && $wTotal > 0) {
                $raidScUrl = route('fleet.index', [
                    'galaxy' => $targetCoords['galaxy'],
                    'system' => $targetCoords['system'],
                    'position' => $targetCoords['position'],
                    'type' => $targetCoords['planet_type'],
                    'mission' => 1,
                    'am202' => max(1, $scNeeded),
                ]);
                $raidLcUrl = route('fleet.index', [
                    'galaxy' => $targetCoords['galaxy'],
                    'system' => $targetCoords['system'],
                    'position' => $targetCoords['position'],
                    'type' => $targetCoords['planet_type'],
                    'mission' => 1,
                    'am203' => max(1, $lcNeeded),
                ]);
            }

            $waves[] = [
                'wave' => $waveNum,
                'is_simulated' => $isSimulated,
                'metal' => $wM,
                'crystal' => $wC,
                'deuterium' => $wD,
                'total' => $wTotal,
                'share_of_initial_pct' => $shareOfInitialPct,
                'cumulative_total' => $cumTotal,
                'cumulative_pct' => $cumulativePct,
                'remaining_metal' => $remM,
                'remaining_crystal' => $remC,
                'remaining_deuterium' => $remD,
                'remaining_total' => $remTotal,
                'small_cargos' => $scNeeded,
                'large_cargos' => $lcNeeded,
                'raid_sc_url' => $raidScUrl,
                'raid_lc_url' => $raidLcUrl,
            ];
        }

        $totalPlunder = $cumM + $cumC + $cumD;
        $remAfterAll = $remM + $remC + $remD;

        return [
            'loot_percentage' => $lootPct,
            'small_cargo_cap' => $scCap,
            'large_cargo_cap' => $lcCap,
            'initial_resources' => [
                'metal' => $initM,
                'crystal' => $initC,
                'deuterium' => $initD,
                'total' => $initTotal,
            ],
            'total_plunder' => [
                'metal' => $cumM,
                'crystal' => $cumC,
                'deuterium' => $cumD,
                'total' => $totalPlunder,
            ],
            'total_small_cargos' => $totalSc,
            'total_large_cargos' => $totalLc,
            'remaining_after_all' => [
                'metal' => $remM,
                'crystal' => $remC,
                'deuterium' => $remD,
                'total' => $remAfterAll,
            ],
            'capture_percentage' => $initTotal > 0 ? round(($totalPlunder / $initTotal) * 100, 1) : 0.0,
            'used_simulated_wave1' => $usedSimulatedWave1,
            'wave1_under_capacity' => $wave1UnderCapacity,
            'waves' => $waves,
        ];
    }
}
