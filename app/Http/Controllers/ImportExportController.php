<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Models\ImportExportOffer;
use OGame\Services\ImportExportService;
use OGame\Services\PlayerService;

class ImportExportController extends OGameController
{
    public function index(PlayerService $player, ImportExportService $importExportService): View
    {
        $this->setBodyId('traderOverview');

        $planet = $player->planets->current();
        $user = $player->getUser();
        $offer = $importExportService->getTodayOffer($user);

        $nextReset = Date::now('UTC')->endOfDay()->addSecond();
        $secondsUntilReset = max(1, (int)Date::now('UTC')->diffInSeconds($nextReset, false));

        return view('ingame.merchant.import-export', [
            'offer' => $offer,
            'reward_description' => $offer->status !== ImportExportOffer::STATUS_AVAILABLE
                ? $importExportService->describeReward($offer)
                : null,
            'next_reroll_cost' => $importExportService->getNextRerollCost($offer),
            'seconds_until_reset' => $secondsUntilReset,
            'planet_name' => $planet->getPlanetName(),
            'planet_metal' => (int)floor($planet->metal()->get()),
            'planet_crystal' => (int)floor($planet->crystal()->get()),
            'planet_deuterium' => (int)floor($planet->deuterium()->get()),
            'dark_matter' => $user->dark_matter,
        ]);
    }

    public function purchase(Request $request, PlayerService $player, ImportExportService $importExportService): JsonResponse
    {
        $metal = max(0, (int)$request->input('metal', 0));
        $crystal = max(0, (int)$request->input('crystal', 0));
        $deuterium = max(0, (int)$request->input('deuterium', 0));

        try {
            $offer = $importExportService->purchaseOffer(
                $player->getUser(),
                $player->planets->current(),
                $metal,
                $crystal,
                $deuterium,
            );

            return response()->json([
                'status' => 'success',
                'message' => __('t_merchant.ie_purchased_success'),
                'offer_status' => $offer->status,
                'reward_type' => $offer->reward_type,
                'reward_description' => $importExportService->describeReward($offer),
                'next_reroll_cost' => $importExportService->getNextRerollCost($offer),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function reroll(PlayerService $player, ImportExportService $importExportService): JsonResponse
    {
        try {
            $offer = $importExportService->rerollOffer($player->getUser());

            return response()->json([
                'status' => 'success',
                'message' => __('t_merchant.ie_rerolled_success'),
                'offer_status' => $offer->status,
                'reward_type' => $offer->reward_type,
                'reward_description' => $importExportService->describeReward($offer),
                'next_reroll_cost' => $importExportService->getNextRerollCost($offer),
                'rerolls' => $offer->rerolls,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function claim(PlayerService $player, ImportExportService $importExportService): JsonResponse
    {
        try {
            $offer = $importExportService->claimOffer($player->getUser(), $player->planets->current());

            return response()->json([
                'status' => 'success',
                'message' => __('t_merchant.ie_claimed_success', [
                    'reward' => $importExportService->describeReward($offer),
                ]),
                'offer_status' => $offer->status,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
