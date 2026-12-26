<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use OGame\Models\AllianceSharedIntel;
use OGame\Services\EspionageIntelService;
use OGame\Services\PlayerService;

class TargetIntelController extends OGameController
{
    public function index(Request $request, PlayerService $player, EspionageIntelService $intelService): View
    {
        $this->setBodyId('intel');

        $scope = (string)$request->query('scope', EspionageIntelService::SCOPE_PERSONAL);
        $sort = (string)$request->query('sort', 'loot');
        $dirParam = $request->query('dir');
        $dir = is_string($dirParam) ? $dirParam : null;

        $board = $intelService->getTargetIntelBoard($player, $sort, $dir, [
            'search' => (string)$request->query('search', ''),
            'diplomacy' => (string)$request->query('diplomacy', 'all'),
            'activity' => (string)$request->query('activity', 'all'),
            'undefended_only' => $request->boolean('undefended_only'),
            'stale_only' => $request->boolean('stale_only'),
            'min_loot' => max(0, (int)$request->query('min_loot', 0)),
            'max_age_hours' => max(0, (int)$request->query('max_age_hours', 0)),
            'target_alliance' => max(0, (int)$request->query('target_alliance', 0)),
        ], $scope);

        return view('ingame.intel.index', [
            'board' => $board,
        ]);
    }

    public function updateProbeCount(Request $request, PlayerService $player): JsonResponse
    {
        $raw = $request->input('espionage_probes_amount');
        if (!is_numeric($raw)) {
            return response()->json([
                'success' => false,
                'message' => (string)__('t_ingame.options.msg_probes_min_one'),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        $amount = (int)$raw;
        if ($amount < 1 || $amount > EspionageIntelService::MAX_PROBE_COUNT) {
            return response()->json([
                'success' => false,
                'message' => (string)__('t_ingame.intel.probes_range_error', [
                    'max' => EspionageIntelService::MAX_PROBE_COUNT,
                ]),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        $player->setEspionageProbesAmount($amount);
        $player->save();

        return response()->json([
            'success' => true,
            'probes_per_mission' => $amount,
            'message' => (string)__('t_ingame.intel.probes_saved', ['count' => $amount]),
            'newAjaxToken' => csrf_token(),
        ]);
    }

    public function share(Request $request, PlayerService $player, EspionageIntelService $intelService): JsonResponse
    {
        $reportId = (int)$request->input('espionage_report_id', 0);
        $ttlHours = (int)$request->input('ttl_hours', AllianceSharedIntel::DEFAULT_TTL_HOURS);
        $noteInput = $request->input('note');
        $note = is_string($noteInput) ? $noteInput : null;

        try {
            $share = $intelService->shareReportWithAlliance($player, $reportId, $ttlHours, $note);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        $expiresTs = (int)$share->expires_at->timestamp;
        $remainingHours = max(1, (int)ceil(max(0, $expiresTs - (int)Date::now()->timestamp) / 3600));

        return response()->json([
            'success' => true,
            'message' => (string)__('t_ingame.intel.share_success', ['hours' => $remainingHours]),
            'share' => [
                'id' => (int)$share->id,
                'report_id' => (int)$share->espionage_report_id,
                'note' => $share->note,
                'expires_at_utc' => Date::createFromTimestamp($expiresTs)->utc()->format('Y-m-d H:i') . ' UTC',
            ],
            'newAjaxToken' => csrf_token(),
        ]);
    }

    public function refresh(Request $request, PlayerService $player, EspionageIntelService $intelService): JsonResponse
    {
        $currentReportId = (int)$request->input('current_report_id', 0);
        $newReportId = (int)$request->input('new_report_id', 0);
        $ttlHours = (int)$request->input('ttl_hours', AllianceSharedIntel::DEFAULT_TTL_HOURS);

        try {
            $share = $intelService->refreshSharedReportForTarget($player, $currentReportId, $newReportId, $ttlHours);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        $expiresTs = (int)$share->expires_at->timestamp;
        $remainingHours = max(1, (int)ceil(max(0, $expiresTs - (int)Date::now()->timestamp) / 3600));

        return response()->json([
            'success' => true,
            'message' => (string)__('t_ingame.intel.refresh_success', ['hours' => $remainingHours]),
            'share' => [
                'id' => (int)$share->id,
                'report_id' => (int)$share->espionage_report_id,
                'replaced_report_id' => $currentReportId,
                'note' => $share->note,
                'expires_at_utc' => Date::createFromTimestamp($expiresTs)->utc()->format('Y-m-d H:i') . ' UTC',
            ],
            'newAjaxToken' => csrf_token(),
        ]);
    }

    public function unshare(Request $request, PlayerService $player, EspionageIntelService $intelService): JsonResponse
    {
        $reportId = (int)$request->input('espionage_report_id', 0);

        try {
            $intelService->unshareReportFromAlliance($player, $reportId);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => (string)__('t_ingame.intel.unshare_success'),
            'report_id' => $reportId,
            'newAjaxToken' => csrf_token(),
        ]);
    }
}
