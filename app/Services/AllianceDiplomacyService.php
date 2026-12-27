<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use OGame\Models\Alliance;
use OGame\Models\AllianceRank;
use OGame\Models\AllianceRelation;
use OGame\Models\AllianceWar;
use OGame\Models\BattleReport;
use OGame\Models\Enums\PlanetType;
use OGame\Models\User;
use Throwable;

/**
 * Manages Alliance Diplomacy (Military Pacts / Allies, Non-Aggression Pacts, Declared Wars),
 * live war-destruction scoreboards, peace/surrender resolution, and Discord war alerts.
 */
class AllianceDiplomacyService
{
    public function __construct(
        private AllianceService $allianceService,
        private DiscordNotifier $discord,
    ) {
    }

    public function canManageDiplomacy(int $allianceId, int $userId): bool
    {
        $member = $this->allianceService->getAllianceMember($allianceId, $userId);

        return $member !== null && $member->hasPermission(AllianceRank::PERMISSION_MANAGE_ALLY);
    }

    /**
     * Propose a Non-Aggression Pact (nap) or Military Alliance Pact (allied) to another alliance.
     *
     * @throws Exception
     */
    public function proposePact(int $allianceId, int $userId, int $targetAllianceId, string $type, string|null $note = null): AllianceRelation
    {
        if (!$this->canManageDiplomacy($allianceId, $userId)) {
            throw new Exception(__('t_ingame.diplomacy.error_no_permission'));
        }

        if (!in_array($type, [AllianceRelation::TYPE_ALLIED, AllianceRelation::TYPE_NAP], true)) {
            throw new Exception(__('t_ingame.diplomacy.error_invalid_type'));
        }

        if ($allianceId === $targetAllianceId) {
            throw new Exception(__('t_ingame.diplomacy.error_self_target'));
        }

        $targetAlliance = Alliance::find($targetAllianceId);
        if ($targetAlliance === null) {
            throw new Exception(__('t_ingame.diplomacy.error_alliance_not_found'));
        }

        $pairKey = AllianceRelation::pairKey($allianceId, $targetAllianceId);
        $cleanNote = $this->sanitizeNote($note);

        return DB::transaction(function () use ($pairKey, $allianceId, $targetAllianceId, $type, $cleanNote, $userId): AllianceRelation {
            $existing = AllianceRelation::where('pair_key', $pairKey)->lockForUpdate()->first();
            if ($existing !== null) {
                throw new Exception(__('t_ingame.diplomacy.error_relation_exists'));
            }

            return AllianceRelation::create([
                'pair_key' => $pairKey,
                'initiator_alliance_id' => $allianceId,
                'target_alliance_id' => $targetAllianceId,
                'type' => $type,
                'status' => AllianceRelation::STATUS_PENDING,
                'note' => $cleanNote,
                'declared_by_user_id' => $userId,
            ]);
        });
    }

    /**
     * Accept an incoming pending pact proposal.
     *
     * @throws Exception
     */
    public function acceptPact(int $allianceId, int $userId, int $relationId): AllianceRelation
    {
        if (!$this->canManageDiplomacy($allianceId, $userId)) {
            throw new Exception(__('t_ingame.diplomacy.error_no_permission'));
        }

        return DB::transaction(function () use ($allianceId, $relationId): AllianceRelation {
            $relation = AllianceRelation::where('id', $relationId)->lockForUpdate()->first();
            if ($relation === null || $relation->target_alliance_id !== $allianceId || $relation->status !== AllianceRelation::STATUS_PENDING) {
                throw new Exception(__('t_ingame.diplomacy.error_relation_not_found'));
            }

            $relation->status = AllianceRelation::STATUS_ACTIVE;
            $relation->started_at = Date::now();
            $relation->save();

            return $relation;
        });
    }

    /**
     * Reject a pending incoming proposal, withdraw an outgoing proposal, or dissolve an active pact.
     * Active wars cannot be cancelled here — use peace or surrender instead.
     *
     * @throws Exception
     */
    public function dissolveRelation(int $allianceId, int $userId, int $relationId): void
    {
        if (!$this->canManageDiplomacy($allianceId, $userId)) {
            throw new Exception(__('t_ingame.diplomacy.error_no_permission'));
        }

        DB::transaction(function () use ($allianceId, $relationId): void {
            $relation = AllianceRelation::where('id', $relationId)->lockForUpdate()->first();
            if (
                $relation === null
                || ($relation->initiator_alliance_id !== $allianceId && $relation->target_alliance_id !== $allianceId)
            ) {
                throw new Exception(__('t_ingame.diplomacy.error_relation_not_found'));
            }

            if ($relation->type === AllianceRelation::TYPE_WAR) {
                throw new Exception(__('t_ingame.diplomacy.error_use_peace_or_surrender'));
            }

            $relation->delete();
        });
    }

    /**
     * Unilaterally declare war on another alliance. Replaces any existing pact/proposal between the pair.
     *
     * @throws Exception
     */
    public function declareWar(int $allianceId, int $userId, int $targetAllianceId, string|null $reason = null): AllianceWar
    {
        if (!$this->canManageDiplomacy($allianceId, $userId)) {
            throw new Exception(__('t_ingame.diplomacy.error_no_permission'));
        }

        if ($allianceId === $targetAllianceId) {
            throw new Exception(__('t_ingame.diplomacy.error_self_target'));
        }

        $attackerAlliance = Alliance::find($allianceId);
        $defenderAlliance = Alliance::find($targetAllianceId);
        if ($attackerAlliance === null || $defenderAlliance === null) {
            throw new Exception(__('t_ingame.diplomacy.error_alliance_not_found'));
        }

        $pairKey = AllianceRelation::pairKey($allianceId, $targetAllianceId);
        $cleanReason = $this->sanitizeNote($reason);

        $war = DB::transaction(function () use ($pairKey, $allianceId, $targetAllianceId, $userId, $cleanReason): AllianceWar {
            $existing = AllianceRelation::where('pair_key', $pairKey)->lockForUpdate()->first();
            if ($existing !== null && $existing->type === AllianceRelation::TYPE_WAR && $existing->status === AllianceRelation::STATUS_ACTIVE) {
                throw new Exception(__('t_ingame.diplomacy.error_already_at_war'));
            }

            if ($existing !== null) {
                $existing->delete();
            }

            $now = Date::now();

            AllianceRelation::create([
                'pair_key' => $pairKey,
                'initiator_alliance_id' => $allianceId,
                'target_alliance_id' => $targetAllianceId,
                'type' => AllianceRelation::TYPE_WAR,
                'status' => AllianceRelation::STATUS_ACTIVE,
                'note' => $cleanReason,
                'declared_by_user_id' => $userId,
                'started_at' => $now,
            ]);

            return AllianceWar::create([
                'attacker_alliance_id' => $allianceId,
                'defender_alliance_id' => $targetAllianceId,
                'declared_by_user_id' => $userId,
                'reason' => $cleanReason,
                'status' => AllianceWar::STATUS_ACTIVE,
                'started_at' => $now,
            ]);
        });

        $this->announceWarDeclared($attackerAlliance, $defenderAlliance, $cleanReason);

        return $war;
    }

    /**
     * Propose mutual peace — or accept peace if the opposing alliance has already proposed it.
     *
     * @throws Exception
     */
    public function proposeOrAcceptPeace(int $allianceId, int $userId, int $warId): AllianceWar
    {
        if (!$this->canManageDiplomacy($allianceId, $userId)) {
            throw new Exception(__('t_ingame.diplomacy.error_no_permission'));
        }

        $ended = false;
        $war = DB::transaction(function () use ($allianceId, $warId, &$ended): AllianceWar {
            $war = AllianceWar::where('id', $warId)->lockForUpdate()->first();
            if (
                $war === null
                || $war->status !== AllianceWar::STATUS_ACTIVE
                || ($war->attacker_alliance_id !== $allianceId && $war->defender_alliance_id !== $allianceId)
            ) {
                throw new Exception(__('t_ingame.diplomacy.error_war_not_found'));
            }

            if ($war->peace_proposed_by_alliance_id === null) {
                $war->peace_proposed_by_alliance_id = $allianceId;
                $war->save();

                return $war;
            }

            if ($war->peace_proposed_by_alliance_id === $allianceId) {
                throw new Exception(__('t_ingame.diplomacy.error_peace_already_proposed'));
            }

            // Opposing side accepted the peace proposal — conclude the war.
            $winnerId = null;
            if ($war->attacker_destruction > $war->defender_destruction) {
                $winnerId = $war->attacker_alliance_id;
            } elseif ($war->defender_destruction > $war->attacker_destruction) {
                $winnerId = $war->defender_alliance_id;
            }

            $war->status = AllianceWar::STATUS_ENDED;
            $war->ended_at = Date::now();
            $war->end_reason = AllianceWar::END_MUTUAL_PEACE;
            $war->winner_alliance_id = $winnerId;
            $war->save();

            $pairKey = AllianceRelation::pairKey($war->attacker_alliance_id, $war->defender_alliance_id);
            AllianceRelation::where('pair_key', $pairKey)->where('type', AllianceRelation::TYPE_WAR)->delete();
            $ended = true;

            return $war;
        });

        if ($ended) {
            $this->announceWarEnded($war);
        }

        return $war;
    }

    /**
     * Immediately surrender an active war, awarding victory to the opposing alliance.
     *
     * @throws Exception
     */
    public function surrenderWar(int $allianceId, int $userId, int $warId): AllianceWar
    {
        if (!$this->canManageDiplomacy($allianceId, $userId)) {
            throw new Exception(__('t_ingame.diplomacy.error_no_permission'));
        }

        $war = DB::transaction(function () use ($allianceId, $warId): AllianceWar {
            $war = AllianceWar::where('id', $warId)->lockForUpdate()->first();
            if (
                $war === null
                || $war->status !== AllianceWar::STATUS_ACTIVE
                || ($war->attacker_alliance_id !== $allianceId && $war->defender_alliance_id !== $allianceId)
            ) {
                throw new Exception(__('t_ingame.diplomacy.error_war_not_found'));
            }

            $winnerId = $war->attacker_alliance_id === $allianceId
                ? $war->defender_alliance_id
                : $war->attacker_alliance_id;

            $war->status = AllianceWar::STATUS_ENDED;
            $war->ended_at = Date::now();
            $war->end_reason = AllianceWar::END_SURRENDER;
            $war->winner_alliance_id = $winnerId;
            $war->save();

            $pairKey = AllianceRelation::pairKey($war->attacker_alliance_id, $war->defender_alliance_id);
            AllianceRelation::where('pair_key', $pairKey)->where('type', AllianceRelation::TYPE_WAR)->delete();

            return $war;
        });

        $this->announceWarEnded($war);

        return $war;
    }

    /**
     * Record destruction and loot on any active war between the attacker's and defender's alliances.
     * Never throws so battle processing is never disrupted.
     */
    public function recordBattleBetweenPlayers(
        int $attackerUserId,
        int $defenderUserId,
        int $attackerLoss,
        int $defenderLoss,
        int $lootTotal,
    ): bool {
        try {
            if ($attackerUserId <= 0 || $defenderUserId <= 0 || $attackerUserId === $defenderUserId) {
                return false;
            }

            $attackerAllianceId = User::where('id', $attackerUserId)->value('alliance_id');
            $defenderAllianceId = User::where('id', $defenderUserId)->value('alliance_id');

            if ($attackerAllianceId === null || $defenderAllianceId === null || (int)$attackerAllianceId === (int)$defenderAllianceId) {
                return false;
            }

            $aId = (int)$attackerAllianceId;
            $dId = (int)$defenderAllianceId;

            $war = AllianceWar::where('status', AllianceWar::STATUS_ACTIVE)
                ->where(function ($q) use ($aId, $dId): void {
                    $q->where(function ($sub) use ($aId, $dId): void {
                        $sub->where('attacker_alliance_id', $aId)->where('defender_alliance_id', $dId);
                    })->orWhere(function ($sub) use ($aId, $dId): void {
                        $sub->where('attacker_alliance_id', $dId)->where('defender_alliance_id', $aId);
                    });
                })
                ->first();

            if ($war === null) {
                return false;
            }

            $atkDestroyed = max(0, $defenderLoss);
            $defDestroyed = max(0, $attackerLoss);
            $loot = max(0, $lootTotal);

            if ($war->attacker_alliance_id === $aId) {
                AllianceWar::where('id', $war->id)->update([
                    'attacker_destruction' => DB::raw('attacker_destruction + ' . $atkDestroyed),
                    'defender_destruction' => DB::raw('defender_destruction + ' . $defDestroyed),
                    'attacker_loot' => DB::raw('attacker_loot + ' . $loot),
                    'battles_count' => DB::raw('battles_count + 1'),
                ]);
            } else {
                AllianceWar::where('id', $war->id)->update([
                    'defender_destruction' => DB::raw('defender_destruction + ' . $atkDestroyed),
                    'attacker_destruction' => DB::raw('attacker_destruction + ' . $defDestroyed),
                    'defender_loot' => DB::raw('defender_loot + ' . $loot),
                    'battles_count' => DB::raw('battles_count + 1'),
                ]);
            }

            return true;
        } catch (Throwable $e) {
            Log::info('Alliance war battle recording skipped: ' . $e->getMessage());

            return false;
        }
    }

    public function areAlliancesAtWar(int $allianceAId, int $allianceBId): bool
    {
        if ($allianceAId === $allianceBId) {
            return false;
        }

        $pairKey = AllianceRelation::pairKey($allianceAId, $allianceBId);

        return AllianceRelation::where('pair_key', $pairKey)
            ->where('type', AllianceRelation::TYPE_WAR)
            ->where('status', AllianceRelation::STATUS_ACTIVE)
            ->exists();
    }

    /**
     * Build data for the Alliance > Diplomacy & Wars tab.
     *
     * @return array<string, mixed>
     */
    public function getDiplomacyOverview(int $allianceId): array
    {
        $relations = AllianceRelation::with(['initiator', 'target'])
            ->where('initiator_alliance_id', $allianceId)
            ->orWhere('target_alliance_id', $allianceId)
            ->orderByDesc('id')
            ->get();

        $activePacts = [];
        $incomingProposals = [];
        $outgoingProposals = [];

        foreach ($relations as $rel) {
            if ($rel->type === AllianceRelation::TYPE_WAR) {
                continue;
            }
            $other = $rel->initiator_alliance_id === $allianceId ? $rel->target : $rel->initiator;
            if ($other === null) {
                continue;
            }
            $entry = [
                'id' => $rel->id,
                'type' => $rel->type,
                'status' => $rel->status,
                'note' => $rel->note,
                'started_at' => $rel->started_at?->format('Y-m-d H:i'),
                'other' => $other,
            ];

            if ($rel->status === AllianceRelation::STATUS_ACTIVE) {
                $activePacts[] = $entry;
            } elseif ($rel->target_alliance_id === $allianceId) {
                $incomingProposals[] = $entry;
            } else {
                $outgoingProposals[] = $entry;
            }
        }

        $activeWars = AllianceWar::with(['attackerAlliance', 'defenderAlliance'])
            ->where('status', AllianceWar::STATUS_ACTIVE)
            ->where(function ($q) use ($allianceId): void {
                $q->where('attacker_alliance_id', $allianceId)
                    ->orWhere('defender_alliance_id', $allianceId);
            })
            ->latest('started_at')
            ->get();

        $pastWars = AllianceWar::with(['attackerAlliance', 'defenderAlliance', 'winnerAlliance'])
            ->where('status', AllianceWar::STATUS_ENDED)
            ->where(function ($q) use ($allianceId): void {
                $q->where('attacker_alliance_id', $allianceId)
                    ->orWhere('defender_alliance_id', $allianceId);
            })
            ->latest('ended_at')
            ->limit(15)
            ->get();

        $otherAlliances = Alliance::where('id', '!=', $allianceId)
            ->orderBy('alliance_tag')
            ->get(['id', 'alliance_tag', 'alliance_name']);

        return [
            'active_pacts' => $activePacts,
            'incoming_proposals' => $incomingProposals,
            'outgoing_proposals' => $outgoingProposals,
            'active_wars' => $activeWars,
            'past_wars' => $pastWars,
            'other_alliances' => $otherAlliances,
        ];
    }

    /**
     * Public active relations summary for an alliance's public info page.
     *
     * @return array{active_wars: Collection<int, AllianceWar>, active_pacts: list<array{type: string, other: Alliance}>}
     */
    public function getPublicAllianceRelations(int $allianceId): array
    {
        $activeWars = AllianceWar::with(['attackerAlliance', 'defenderAlliance'])
            ->where('status', AllianceWar::STATUS_ACTIVE)
            ->where(function ($q) use ($allianceId): void {
                $q->where('attacker_alliance_id', $allianceId)
                    ->orWhere('defender_alliance_id', $allianceId);
            })
            ->latest('started_at')
            ->get();

        $pacts = AllianceRelation::with(['initiator', 'target'])
            ->where('status', AllianceRelation::STATUS_ACTIVE)
            ->where('type', '!=', AllianceRelation::TYPE_WAR)
            ->where(function ($q) use ($allianceId): void {
                $q->where('initiator_alliance_id', $allianceId)
                    ->orWhere('target_alliance_id', $allianceId);
            })
            ->get();

        $activePacts = [];
        foreach ($pacts as $pact) {
            $other = $pact->initiator_alliance_id === $allianceId ? $pact->target : $pact->initiator;
            if ($other !== null) {
                $activePacts[] = ['type' => $pact->type, 'other' => $other];
            }
        }

        return [
            'active_wars' => $activeWars,
            'active_pacts' => $activePacts,
        ];
    }

    /**
     * Build a map of active diplomatic statuses between `$allianceId` and other alliances.
     *
     * @return array<int, string> Map of [other_alliance_id => 'war'|'allied'|'nap']
     */
    public function getAllianceRelationMap(int $allianceId): array
    {
        $relations = AllianceRelation::where('status', AllianceRelation::STATUS_ACTIVE)
            ->where(function ($q) use ($allianceId): void {
                $q->where('initiator_alliance_id', $allianceId)
                    ->orWhere('target_alliance_id', $allianceId);
            })
            ->get(['initiator_alliance_id', 'target_alliance_id', 'type']);

        $map = [];
        foreach ($relations as $relation) {
            $otherId = $relation->initiator_alliance_id === $allianceId
                ? (int)$relation->target_alliance_id
                : (int)$relation->initiator_alliance_id;
            $map[$otherId] = $relation->type;
        }

        return $map;
    }

    /**
     * Public Universe Wars ledger (active conflicts + recent concluded wars).
     *
     * @return array{active_wars: Collection<int, AllianceWar>, past_wars: Collection<int, AllianceWar>}
     */
    public function getUniverseWars(): array
    {
        return [
            'active_wars' => AllianceWar::with(['attackerAlliance', 'defenderAlliance'])
                ->where('status', AllianceWar::STATUS_ACTIVE)
                ->latest('started_at')
                ->get(),
            'past_wars' => AllianceWar::with(['attackerAlliance', 'defenderAlliance', 'winnerAlliance'])
                ->where('status', AllianceWar::STATUS_ENDED)
                ->latest('ended_at')
                ->limit(20)
                ->get(),
        ];
    }

    /**
     * Fetch recent recorded battles between the warring alliances for each active war (zero N+1 queries).
     *
     * @param Collection<int, AllianceWar> $activeWars
     * @return array<int, list<array{
     *     report_id: int,
     *     attacker_id: int,
     *     attacker_name: string,
     *     attacker_alliance_id: int,
     *     attacker_alliance_tag: string,
     *     attacker_profile_url: string|null,
     *     attacker_is_war_initiator: bool,
     *     defender_id: int,
     *     defender_name: string,
     *     defender_alliance_id: int,
     *     defender_alliance_tag: string,
     *     defender_profile_url: string|null,
     *     coords: string,
     *     is_moon: bool,
     *     attacker_destruction: int,
     *     defender_destruction: int,
     *     net_destruction_delta: int,
     *     loot_total: int,
     *     debris_total: int,
     *     moon_created: bool,
     *     created_at_utc: string,
     *     age_formatted: string,
     *     share_url: string,
     *     intel_url: string,
     * }>>
     */
    public function getRecentWarBattles(
        Collection $activeWars,
        int $viewerAllianceId = 0,
        int $perWarLimit = 6
    ): array {
        $feedByWarId = [];
        if ($activeWars->isEmpty() || $perWarLimit <= 0) {
            return $feedByWarId;
        }

        /** @var array<string, AllianceWar> $warByPairKey */
        $warByPairKey = [];
        /** @var array<int, string> $allianceTagById */
        $allianceTagById = [];
        /** @var array<int, int> $warringAllianceIds */
        $warringAllianceIds = [];
        $earliestStartedAt = null;

        foreach ($activeWars as $war) {
            $warId = (int)$war->id;
            $atkAid = (int)$war->attacker_alliance_id;
            $defAid = (int)$war->defender_alliance_id;
            $feedByWarId[$warId] = [];
            $warByPairKey[AllianceRelation::pairKey($atkAid, $defAid)] = $war;
            $warringAllianceIds[$atkAid] = $atkAid;
            $warringAllianceIds[$defAid] = $defAid;
            $allianceTagById[$atkAid] = (string)$war->attackerAlliance->alliance_tag;
            $allianceTagById[$defAid] = (string)$war->defenderAlliance->alliance_tag;

            if ($war->started_at !== null && ($earliestStartedAt === null || $war->started_at->lt($earliestStartedAt))) {
                $earliestStartedAt = $war->started_at;
            }
        }

        $warringUsers = User::query()
            ->whereIn('alliance_id', array_values($warringAllianceIds))
            ->get(['id', 'username', 'alliance_id']);

        if ($warringUsers->isEmpty()) {
            return $feedByWarId;
        }

        /** @var array<int, int> $userAllianceMap */
        $userAllianceMap = [];
        /** @var array<int, string> $userNameMap */
        $userNameMap = [];
        foreach ($warringUsers as $u) {
            if ($u->alliance_id !== null) {
                $uid = (int)$u->id;
                $userAllianceMap[$uid] = (int)$u->alliance_id;
                $userNameMap[$uid] = (string)$u->username;
            }
        }

        $warringUserIds = array_keys($userAllianceMap);
        if ($warringUserIds === []) {
            return $feedByWarId;
        }

        $reportsQuery = BattleReport::query()
            ->whereIn('planet_user_id', $warringUserIds)
            ->orderByDesc('id')
            ->limit(400);

        if ($earliestStartedAt !== null) {
            $reportsQuery->where('created_at', '>=', $earliestStartedAt);
        }

        $reports = $reportsQuery->get();
        $nowTs = (int)Date::now()->timestamp;
        $unknownLabel = (string)__('t_ingame.messages.spy_unknown');

        foreach ($reports as $report) {
            $attackerData = is_array($report->attacker) ? $report->attacker : [];
            $defenderData = is_array($report->defender) ? $report->defender : [];
            $lootData = is_array($report->loot) ? $report->loot : [];
            $debrisData = is_array($report->debris) ? $report->debris : [];
            $generalData = is_array($report->general) ? $report->general : [];

            $attackerId = (int)($attackerData['player_id'] ?? 0);
            $defenderId = (int)($defenderData['player_id'] ?? ($report->planet_user_id ?? 0));

            $atkAllianceId = $userAllianceMap[$attackerId] ?? 0;
            $defAllianceId = $userAllianceMap[$defenderId] ?? 0;
            if ($atkAllianceId <= 0 || $defAllianceId <= 0 || $atkAllianceId === $defAllianceId) {
                continue;
            }

            $pairKey = AllianceRelation::pairKey($atkAllianceId, $defAllianceId);
            $war = $warByPairKey[$pairKey] ?? null;
            if ($war === null) {
                continue;
            }

            $warId = (int)$war->id;
            if (count($feedByWarId[$warId]) >= $perWarLimit) {
                continue;
            }

            if ($war->started_at !== null && $report->created_at !== null && $report->created_at->lt($war->started_at)) {
                continue;
            }

            $attackerName = $userNameMap[$attackerId] ?? $unknownLabel;
            $defenderName = $userNameMap[$defenderId] ?? $unknownLabel;

            $attackerDestruction = max(0, (int)($defenderData['resource_loss'] ?? 0));
            $defenderDestruction = max(0, (int)($attackerData['resource_loss'] ?? 0));
            $netDelta = $attackerDestruction - $defenderDestruction;
            $lootTotal = max(
                0,
                (int)($lootData['metal'] ?? 0)
                + (int)($lootData['crystal'] ?? 0)
                + (int)($lootData['deuterium'] ?? 0)
            );
            $debrisTotal = max(
                0,
                (int)($debrisData['metal'] ?? 0)
                + (int)($debrisData['crystal'] ?? 0)
                + (int)($debrisData['deuterium'] ?? 0)
            );

            $coords = sprintf(
                '%d:%d:%d',
                (int)$report->planet_galaxy,
                (int)$report->planet_system,
                (int)$report->planet_position
            );

            $reportTs = $report->created_at !== null ? (int)$report->created_at->timestamp : $nowTs;
            $createdAtUtc = Date::createFromTimestamp($reportTs)->utc()->format('Y-m-d H:i') . ' UTC';
            $ageFormatted = $this->formatRelativeAge(max(0, $nowTs - $reportTs));

            $isViewerParticipant = $viewerAllianceId > 0
                && ($viewerAllianceId === (int)$war->attacker_alliance_id || $viewerAllianceId === (int)$war->defender_alliance_id);

            if ($isViewerParticipant) {
                $enemyAllianceId = $viewerAllianceId === (int)$war->attacker_alliance_id
                    ? (int)$war->defender_alliance_id
                    : (int)$war->attacker_alliance_id;
                $searchNeedle = $defAllianceId === $enemyAllianceId ? $coords : $attackerName;
                $intelUrl = route('intel.index', [
                    'scope' => EspionageIntelService::SCOPE_ALLIANCE,
                    'diplomacy' => AllianceRelation::TYPE_WAR,
                    'target_alliance' => $enemyAllianceId,
                    'search' => $searchNeedle,
                ]);
            } else {
                $intelUrl = route('intel.index', [
                    'search' => $coords,
                ]);
            }

            $feedByWarId[$warId][] = [
                'report_id' => (int)$report->id,
                'attacker_id' => $attackerId,
                'attacker_name' => $attackerName,
                'attacker_alliance_id' => $atkAllianceId,
                'attacker_alliance_tag' => $allianceTagById[$atkAllianceId] ?? '',
                'attacker_profile_url' => $attackerId > 0 ? route('profile.show', ['userId' => $attackerId]) : null,
                'attacker_is_war_initiator' => $atkAllianceId === (int)$war->attacker_alliance_id,
                'defender_id' => $defenderId,
                'defender_name' => $defenderName,
                'defender_alliance_id' => $defAllianceId,
                'defender_alliance_tag' => $allianceTagById[$defAllianceId] ?? '',
                'defender_profile_url' => $defenderId > 0 ? route('profile.show', ['userId' => $defenderId]) : null,
                'coords' => $coords,
                'is_moon' => (int)$report->planet_type === PlanetType::Moon->value,
                'attacker_destruction' => $attackerDestruction,
                'defender_destruction' => $defenderDestruction,
                'net_destruction_delta' => $netDelta,
                'loot_total' => $lootTotal,
                'debris_total' => $debrisTotal,
                'moon_created' => (bool)($generalData['moon_created'] ?? false),
                'created_at_utc' => $createdAtUtc,
                'age_formatted' => $ageFormatted,
                'share_url' => URL::signedRoute('reports.shared.battle', ['battleReport' => (int)$report->id]),
                'intel_url' => $intelUrl,
            ];
        }

        return $feedByWarId;
    }

    private function formatRelativeAge(int $seconds): string
    {
        if ($seconds < 60) {
            return '<1m';
        }
        $minutes = (int)floor($seconds / 60);
        if ($minutes < 60) {
            return $minutes . 'm';
        }
        $hours = (int)floor($minutes / 60);
        if ($hours < 24) {
            $remMin = $minutes % 60;

            return $remMin > 0 ? $hours . 'h ' . $remMin . 'm' : $hours . 'h';
        }
        $days = (int)floor($hours / 24);
        $remHours = $hours % 24;

        return $remHours > 0 ? $days . 'd ' . $remHours . 'h' : $days . 'd';
    }

    private function sanitizeNote(string|null $note): string|null
    {
        if ($note === null) {
            return null;
        }
        $trimmed = trim($note);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 250);
    }

    private function announceWarDeclared(Alliance $attacker, Alliance $defender, string|null $reason): void
    {
        try {
            if (!$this->discord->enabled()) {
                return;
            }

            $lines = [
                ':crossed_swords: **Alliance War Declared!**',
                '**[' . $attacker->alliance_tag . '] ' . $attacker->alliance_name . '** has declared war on **[' . $defender->alliance_tag . '] ' . $defender->alliance_name . '**!',
            ];
            if ($reason !== null) {
                $lines[] = 'Declaration: *"' . $reason . '"*';
            }

            $this->discord->send(implode("\n", $lines));
        } catch (Throwable $e) {
            Log::info('Discord war declaration announcement failed: ' . $e->getMessage());
        }
    }

    private function announceWarEnded(AllianceWar $war): void
    {
        try {
            if (!$this->discord->enabled()) {
                return;
            }

            $war->load(['attackerAlliance', 'defenderAlliance', 'winnerAlliance']);
            $atk = $war->attackerAlliance;
            $def = $war->defenderAlliance;

            $headline = $war->end_reason === AllianceWar::END_SURRENDER
                ? ':white_flag: **Alliance War Concluded — Surrender!**'
                : ':dove: **Alliance War Concluded — Peace Treaty Signed!**';

            $lines = [
                $headline,
                '**[' . $atk->alliance_tag . '] ' . $atk->alliance_name . '** vs **[' . $def->alliance_tag . '] ' . $def->alliance_name . '**',
                'Destruction dealt: **[' . $atk->alliance_tag . ']** ' . number_format($war->attacker_destruction)
                    . ' vs **[' . $def->alliance_tag . ']** ' . number_format($war->defender_destruction)
                    . ' (' . number_format($war->battles_count) . ' battles)',
            ];
            if ($war->winnerAlliance !== null) {
                $lines[] = 'Victor: **[' . $war->winnerAlliance->alliance_tag . '] ' . $war->winnerAlliance->alliance_name . '**';
            }

            $this->discord->send(implode("\n", $lines));
        } catch (Throwable $e) {
            Log::info('Discord war end announcement failed: ' . $e->getMessage());
        }
    }
}
