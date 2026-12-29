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

    public function shareBulk(Request $request, PlayerService $player, EspionageIntelService $intelService): JsonResponse
    {
        $rawIds = $request->input('espionage_report_ids', []);
        if (!is_array($rawIds) || $rawIds === []) {
            return response()->json([
                'success' => false,
                'shared_report_ids' => [],
                'shared_count' => 0,
                'message' => (string)__('t_ingame.messages.triage_bulk_share_none'),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        $ttlHours = (int)$request->input('ttl_hours', AllianceSharedIntel::DEFAULT_TTL_HOURS);
        $noteInput = $request->input('note');
        $note = is_string($noteInput) ? $noteInput : null;

        try {
            $result = $intelService->shareReportsBulkWithAlliance($player, $rawIds, $ttlHours, $note);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'shared_report_ids' => [],
                'shared_count' => 0,
                'message' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        $sharedCount = count($result['shared_report_ids']);

        return response()->json([
            'success' => true,
            'shared_report_ids' => $result['shared_report_ids'],
            'shared_count' => $sharedCount,
            'failed_count' => $result['failed_count'],
            'message' => $sharedCount === 1
                ? (string)__('t_ingame.messages.triage_bulk_share_done_one', ['hours' => $result['ttl_hours']])
                : (string)__('t_ingame.messages.triage_bulk_share_done', [
                    'count' => $sharedCount,
                    'hours' => $result['ttl_hours'],
                ]),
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

    public function updateShare(Request $request, PlayerService $player, EspionageIntelService $intelService): JsonResponse
    {
        $reportId = (int)$request->input('espionage_report_id', 0);
        $hasNoteUpdate = $request->has('note');
        $noteInput = $request->input('note');
        $note = is_string($noteInput) ? $noteInput : null;
        $extendHours = (int)$request->input('extend_hours', 0);

        try {
            $share = $intelService->updateSharedReportMeta(
                $player,
                $reportId,
                $hasNoteUpdate,
                $note,
                $extendHours
            );
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        $nowTs = (int)Date::now()->timestamp;
        $expiresTs = (int)$share->expires_at->timestamp;
        $remainingSeconds = max(0, $expiresTs - $nowTs);
        $expiresIn = $intelService->formatRemainingTime($remainingSeconds);
        $expiresAtUtc = Date::createFromTimestamp($expiresTs)->utc()->format('Y-m-d H:i') . ' UTC';

        if ($hasNoteUpdate && $extendHours > 0) {
            $message = (string)__('t_ingame.intel.share_meta_updated', ['time' => $expiresIn]);
        } elseif ($extendHours > 0) {
            $message = (string)__('t_ingame.intel.ttl_extended_success', [
                'hours' => $extendHours,
                'time' => $expiresIn,
            ]);
        } else {
            $message = $share->note !== null
                ? (string)__('t_ingame.intel.note_updated_success')
                : (string)__('t_ingame.intel.note_cleared_success');
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'share' => [
                'id' => (int)$share->id,
                'report_id' => (int)$share->espionage_report_id,
                'note' => $share->note,
                'expires_in' => $expiresIn,
                'expires_at_utc' => $expiresAtUtc,
                'is_expiring_soon' => $remainingSeconds <= EspionageIntelService::EXPIRING_SOON_SECONDS,
            ],
            'newAjaxToken' => csrf_token(),
        ]);
    }
}
