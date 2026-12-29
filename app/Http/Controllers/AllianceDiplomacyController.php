<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use OGame\Models\AllianceWar;
use OGame\Services\AllianceDiplomacyService;
use OGame\Services\AllianceService;
use OGame\Services\EspionageIntelService;
use OGame\Services\PlayerService;

class AllianceDiplomacyController extends OGameController
{
    public function warsIndex(
        AllianceDiplomacyService $diplomacyService,
        EspionageIntelService $intelService,
        PlayerService $player,
    ): View {
        $this->setBodyId('halloffame');

        $warsData = $diplomacyService->getUniverseWars();
        $viewerAllianceId = (int)($player->getUser()->alliance_id ?? 0);

        $enemyAllianceIds = [];
        if ($viewerAllianceId > 0) {
            foreach ($warsData['active_wars'] as $war) {
                if ((int)$war->attacker_alliance_id === $viewerAllianceId) {
                    $enemyAllianceIds[] = (int)$war->defender_alliance_id;
                } elseif ((int)$war->defender_alliance_id === $viewerAllianceId) {
                    $enemyAllianceIds[] = (int)$war->attacker_alliance_id;
                }
            }
        }

        $warIntelByEnemy = $enemyAllianceIds !== []
            ? $intelService->getWarTargetIntelCounts($player, $enemyAllianceIds)
            : [];
        $warRosterByEnemy = $enemyAllianceIds !== []
            ? $intelService->getWarUnscoutedEnemyRoster($player, $enemyAllianceIds, 12)
            : [];

        $warBattlesByWar = $diplomacyService->getRecentWarBattles(
            $warsData['active_wars'],
            $viewerAllianceId,
            6
        );

        return view('ingame.wars.index', [
            ...$warsData,
            'viewer_alliance_id' => $viewerAllianceId,
            'war_intel_by_enemy' => $warIntelByEnemy,
            'war_roster_by_enemy' => $warRosterByEnemy,
            'war_battles_by_war' => $warBattlesByWar,
            'has_viewer_active_war' => $enemyAllianceIds !== [],
        ]);
    }

    public function ajaxTab(
        AllianceService $allianceService,
        AllianceDiplomacyService $diplomacyService,
        EspionageIntelService $intelService,
        PlayerService $player,
    ): JsonResponse {
        $userAllianceId = $player->getUser()->alliance_id;
        if (!$userAllianceId) {
            return response()->json([
                'status' => 'failure',
                'message' => __('t_ingame.alliance.msg_not_in_alliance'),
                'newAjaxToken' => csrf_token(),
            ], 400);
        }

        $alliance = $allianceService->getAllianceById($userAllianceId);
        $canManage = $diplomacyService->canManageDiplomacy($userAllianceId, $player->getId());
        $overview = $diplomacyService->getDiplomacyOverview($userAllianceId);

        $enemyAllianceIds = [];
        foreach ($overview['active_wars'] as $war) {
            $enemyAllianceIds[] = (int)$war->attacker_alliance_id === (int)$userAllianceId
                ? (int)$war->defender_alliance_id
                : (int)$war->attacker_alliance_id;
        }
        $warIntelByEnemy = $enemyAllianceIds !== []
            ? $intelService->getWarTargetIntelCounts($player, $enemyAllianceIds)
            : [];
        $warRosterByEnemy = $enemyAllianceIds !== []
            ? $intelService->getWarUnscoutedEnemyRoster($player, $enemyAllianceIds, 6)
            : [];
        $warBattlesByWar = $diplomacyService->getRecentWarBattles(
            $overview['active_wars'],
            (int)$userAllianceId,
            3
        );

        return response()->json([
            'content' => [
                'alliance/alliance_diplomacy' => view('ingame.alliance.diplomacy', [
                    'alliance' => $alliance,
                    'canManage' => $canManage,
                    'war_intel_by_enemy' => $warIntelByEnemy,
                    'war_roster_by_enemy' => $warRosterByEnemy,
                    'war_battles_by_war' => $warBattlesByWar,
                    ...$overview,
                ])->render(),
            ],
            'files' => [
                'js' => [],
                'css' => [],
            ],
            'newAjaxToken' => csrf_token(),
            'page' => [
                'stateObj' => [],
                'title' => 'Iron Armada',
                'url' => route('alliance.index'),
            ],
            'serverTime' => time(),
            'target' => 'alliance/alliance_diplomacy',
        ]);
    }

    public function proposePact(
        Request $request,
        AllianceDiplomacyService $diplomacyService,
        PlayerService $player,
    ): JsonResponse {
        $userAllianceId = $player->getUser()->alliance_id;
        if (!$userAllianceId) {
            return $this->failure(__('t_ingame.alliance.msg_not_in_alliance'), 400);
        }

        $targetAllianceId = (int)$request->input('target_alliance_id');
        $type = (string)$request->input('type', '');
        $note = $request->input('note');
        $noteStr = is_string($note) ? $note : null;

        try {
            $relation = $diplomacyService->proposePact(
                $userAllianceId,
                $player->getId(),
                $targetAllianceId,
                $type,
                $noteStr,
            );

            return response()->json([
                'status' => 'success',
                'message' => __('t_ingame.diplomacy.msg_pact_proposed'),
                'relation_id' => $relation->id,
                'newAjaxToken' => csrf_token(),
            ]);
        } catch (Exception $e) {
            return $this->failure($e->getMessage(), 422);
        }
    }

    public function acceptPact(
        Request $request,
        AllianceDiplomacyService $diplomacyService,
        PlayerService $player,
    ): JsonResponse {
        $userAllianceId = $player->getUser()->alliance_id;
        if (!$userAllianceId) {
            return $this->failure(__('t_ingame.alliance.msg_not_in_alliance'), 400);
        }

        try {
            $diplomacyService->acceptPact($userAllianceId, $player->getId(), (int)$request->input('relation_id'));

            return response()->json([
                'status' => 'success',
                'message' => __('t_ingame.diplomacy.msg_pact_accepted'),
                'newAjaxToken' => csrf_token(),
            ]);
        } catch (Exception $e) {
            return $this->failure($e->getMessage(), 422);
        }
    }

    public function dissolveRelation(
        Request $request,
        AllianceDiplomacyService $diplomacyService,
        PlayerService $player,
    ): JsonResponse {
        $userAllianceId = $player->getUser()->alliance_id;
        if (!$userAllianceId) {
            return $this->failure(__('t_ingame.alliance.msg_not_in_alliance'), 400);
        }

        try {
            $diplomacyService->dissolveRelation($userAllianceId, $player->getId(), (int)$request->input('relation_id'));

            return response()->json([
                'status' => 'success',
                'message' => __('t_ingame.diplomacy.msg_relation_ended'),
                'newAjaxToken' => csrf_token(),
            ]);
        } catch (Exception $e) {
            return $this->failure($e->getMessage(), 422);
        }
    }

    public function declareWar(
        Request $request,
        AllianceDiplomacyService $diplomacyService,
        PlayerService $player,
    ): JsonResponse {
        $userAllianceId = $player->getUser()->alliance_id;
        if (!$userAllianceId) {
            return $this->failure(__('t_ingame.alliance.msg_not_in_alliance'), 400);
        }

        $targetAllianceId = (int)$request->input('target_alliance_id');
        $reason = $request->input('reason');
        $reasonStr = is_string($reason) ? $reason : null;

        try {
            $war = $diplomacyService->declareWar($userAllianceId, $player->getId(), $targetAllianceId, $reasonStr);

            return response()->json([
                'status' => 'success',
                'message' => __('t_ingame.diplomacy.msg_war_declared'),
                'war_id' => $war->id,
                'newAjaxToken' => csrf_token(),
            ]);
        } catch (Exception $e) {
            return $this->failure($e->getMessage(), 422);
        }
    }

    public function peace(
        Request $request,
        AllianceDiplomacyService $diplomacyService,
        PlayerService $player,
    ): JsonResponse {
        $userAllianceId = $player->getUser()->alliance_id;
        if (!$userAllianceId) {
            return $this->failure(__('t_ingame.alliance.msg_not_in_alliance'), 400);
        }

        try {
            $war = $diplomacyService->proposeOrAcceptPeace($userAllianceId, $player->getId(), (int)$request->input('war_id'));

            $msg = $war->status === AllianceWar::STATUS_ENDED
                ? __('t_ingame.diplomacy.msg_peace_signed')
                : __('t_ingame.diplomacy.msg_peace_proposed');

            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'war_status' => $war->status,
                'newAjaxToken' => csrf_token(),
            ]);
        } catch (Exception $e) {
            return $this->failure($e->getMessage(), 422);
        }
    }

    public function surrender(
        Request $request,
        AllianceDiplomacyService $diplomacyService,
        PlayerService $player,
    ): JsonResponse {
        $userAllianceId = $player->getUser()->alliance_id;
        if (!$userAllianceId) {
            return $this->failure(__('t_ingame.alliance.msg_not_in_alliance'), 400);
        }

        try {
            $war = $diplomacyService->surrenderWar($userAllianceId, $player->getId(), (int)$request->input('war_id'));

            return response()->json([
                'status' => 'success',
                'message' => __('t_ingame.diplomacy.msg_war_surrendered'),
                'war_status' => $war->status,
                'newAjaxToken' => csrf_token(),
            ]);
        } catch (Exception $e) {
            return $this->failure($e->getMessage(), 422);
        }
    }

    private function failure(string $message, int $code): JsonResponse
    {
        return response()->json([
            'status' => 'failure',
            'message' => $message,
            'newAjaxToken' => csrf_token(),
        ], $code);
    }
}
