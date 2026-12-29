<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use OGame\Models\Alliance;
use OGame\Models\AllianceRelation;
use OGame\Models\AllianceSharedIntel;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\Highscore;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\User;
use Throwable;

/**
 * Aggregates and deduplicates a commander's owned espionage reports (and
 * opt-in Alliance Shared Intel) into a sortable farming & raid Target Intel
 * Board with live diplomacy overlays, exact cargo counts, and 1-click actions.
 */
class EspionageIntelService
{
    public const MAX_SCAN_ROWS = 400;
    public const STALE_AGE_SECONDS = 86400;
    public const EXPIRING_SOON_SECONDS = 21600;
    public const MAX_PROBE_COUNT = 9999;

    public const SCOPE_PERSONAL = 'personal';
    public const SCOPE_ALLIANCE = 'alliance';

    /** @var array<int, string> */
    public const VALID_SCOPES = [self::SCOPE_PERSONAL, self::SCOPE_ALLIANCE];

    /** @var array<int, string> */
    public const VALID_SORTS = ['loot', 'activity', 'age', 'diplomacy', 'fleet', 'defense', 'coords'];

    /** @var array<int, string> */
    public const VALID_DIPLOMACY_FILTERS = ['all', 'war', 'neutral', 'hostile_or_neutral', 'nap', 'allied'];

    /** @var array<int, string> */
    public const VALID_ACTIVITY_FILTERS = ['all', 'cold', 'warm', 'hot', 'inactive'];

    /** @var array<string, int> */
    private array $unitValueCache = [];

    public function __construct(
        private AllianceDiplomacyService $diplomacyService,
        private CharacterClassService $characterClassService,
        private RaidWavePlannerService $raidWavePlanner,
    ) {
    }

    /**
     * Opt-in share an owned espionage report with the player's current alliance.
     *
     * @throws Exception
     */
    public function shareReportWithAlliance(
        PlayerService $player,
        int $espionageReportId,
        int $ttlHours = AllianceSharedIntel::DEFAULT_TTL_HOURS,
        string|null $note = null
    ): AllianceSharedIntel {
        $allianceId = (int)($player->getUser()->alliance_id ?? 0);
        if ($allianceId <= 0) {
            throw new Exception((string)__('t_ingame.intel.error_no_alliance'));
        }

        if ($espionageReportId <= 0) {
            throw new Exception((string)__('t_ingame.intel.error_report_not_owned'));
        }

        $owned = Message::query()
            ->where('user_id', $player->getId())
            ->where('espionage_report_id', $espionageReportId)
            ->exists();

        if (!$owned || !EspionageReport::where('id', $espionageReportId)->exists()) {
            throw new Exception((string)__('t_ingame.intel.error_report_not_owned'));
        }

        $validatedTtl = in_array($ttlHours, AllianceSharedIntel::ALLOWED_TTL_HOURS, true)
            ? $ttlHours
            : AllianceSharedIntel::DEFAULT_TTL_HOURS;

        $cleanNote = $this->sanitizeNote($note);
        $expiresAt = Date::now()->addHours($validatedTtl);

        return AllianceSharedIntel::updateOrCreate(
            [
                'alliance_id' => $allianceId,
                'espionage_report_id' => $espionageReportId,
            ],
            [
                'shared_by_user_id' => $player->getId(),
                'note' => $cleanNote,
                'expires_at' => $expiresAt,
            ]
        );
    }

    /**
     * Opt-in share multiple owned espionage reports with the commander's alliance in a single request.
     *
     * @param PlayerService $player
     * @param array<int, mixed> $espionageReportIds
     * @param int $ttlHours
     * @return array{shared_report_ids: array<int, int>, failed_count: int, ttl_hours: int}
     * @throws Exception
     */
    public function shareReportsBulkWithAlliance(
        PlayerService $player,
        array $espionageReportIds,
        int $ttlHours = AllianceSharedIntel::DEFAULT_TTL_HOURS,
        string|null $note = null
    ): array {
        $allianceId = (int)($player->getUser()->alliance_id ?? 0);
        if ($allianceId <= 0) {
            throw new Exception((string)__('t_ingame.intel.error_no_alliance'));
        }

        $validatedTtl = in_array($ttlHours, AllianceSharedIntel::ALLOWED_TTL_HOURS, true)
            ? $ttlHours
            : AllianceSharedIntel::DEFAULT_TTL_HOURS;

        $uniqueIds = [];
        foreach ($espionageReportIds as $rawId) {
            $id = (int)$rawId;
            if ($id > 0) {
                $uniqueIds[$id] = $id;
            }
            if (count($uniqueIds) >= 100) {
                break;
            }
        }

        if ($uniqueIds === []) {
            throw new Exception((string)__('t_ingame.intel.error_report_not_owned'));
        }

        $sharedReportIds = [];
        $failedCount = 0;

        foreach ($uniqueIds as $reportId) {
            try {
                $this->shareReportWithAlliance($player, $reportId, $validatedTtl, $note);
                $sharedReportIds[] = $reportId;
            } catch (Exception) {
                $failedCount++;
            }
        }

        if ($sharedReportIds === []) {
            throw new Exception((string)__('t_ingame.intel.error_report_not_owned'));
        }

        return [
            'shared_report_ids' => $sharedReportIds,
            'failed_count' => $failedCount,
            'ttl_hours' => $validatedTtl,
        ];
    }

    /**
     * Replace an active alliance-shared espionage report with a newer personal espionage report
     * owned by any alliance member for the exact same planet/moon coordinates, preserving the
     * existing tactical callout note and resetting the TTL.
     *
     * @throws Exception
     */
    public function refreshSharedReportForTarget(
        PlayerService $player,
        int $currentReportId,
        int $newReportId,
        int $ttlHours = AllianceSharedIntel::DEFAULT_TTL_HOURS
    ): AllianceSharedIntel {
        $allianceId = (int)($player->getUser()->alliance_id ?? 0);
        if ($allianceId <= 0) {
            throw new Exception((string)__('t_ingame.intel.error_no_alliance'));
        }

        if ($newReportId <= 0) {
            throw new Exception((string)__('t_ingame.intel.error_report_not_owned'));
        }

        $ownsNewReport = Message::query()
            ->where('user_id', $player->getId())
            ->where('espionage_report_id', $newReportId)
            ->exists();

        $newReport = $ownsNewReport ? EspionageReport::find($newReportId) : null;
        if ($newReport === null) {
            throw new Exception((string)__('t_ingame.intel.error_report_not_owned'));
        }

        $currentShare = AllianceSharedIntel::query()
            ->with('espionageReport')
            ->where('alliance_id', $allianceId)
            ->where('espionage_report_id', $currentReportId)
            ->where('expires_at', '>', Date::now())
            ->first();

        if ($currentShare === null || $currentShare->espionageReport === null) {
            throw new Exception((string)__('t_ingame.intel.error_share_not_found'));
        }

        $currentReport = $currentShare->espionageReport;
        $sameTarget = (int)$currentReport->planet_galaxy === (int)$newReport->planet_galaxy
            && (int)$currentReport->planet_system === (int)$newReport->planet_system
            && (int)$currentReport->planet_position === (int)$newReport->planet_position
            && (int)$currentReport->planet_type === (int)$newReport->planet_type;

        if (!$sameTarget) {
            throw new Exception((string)__('t_ingame.intel.error_refresh_coord_mismatch'));
        }

        if (!$this->isReportNewerThan($newReport, $currentReport)) {
            throw new Exception((string)__('t_ingame.intel.error_refresh_not_newer'));
        }

        $validatedTtl = in_array($ttlHours, AllianceSharedIntel::ALLOWED_TTL_HOURS, true)
            ? $ttlHours
            : AllianceSharedIntel::DEFAULT_TTL_HOURS;
        $preservedNote = $currentShare->note;
        $expiresAt = Date::now()->addHours($validatedTtl);

        /** @var AllianceSharedIntel $updatedShare */
        $updatedShare = DB::transaction(static function () use (
            $allianceId,
            $newReportId,
            $player,
            $preservedNote,
            $expiresAt,
            $currentShare
        ): AllianceSharedIntel {
            $share = AllianceSharedIntel::updateOrCreate(
                [
                    'alliance_id' => $allianceId,
                    'espionage_report_id' => $newReportId,
                ],
                [
                    'shared_by_user_id' => $player->getId(),
                    'note' => $preservedNote,
                    'expires_at' => $expiresAt,
                ]
            );

            if ((int)$currentShare->espionage_report_id !== $newReportId) {
                $currentShare->delete();
            }

            return $share;
        });

        return $updatedShare;
    }

    /**
     * Revoke an alliance-shared espionage report (allowed for original sharer or alliance manager).
     *
     * @throws Exception
     */
    public function unshareReportFromAlliance(PlayerService $player, int $espionageReportId): bool
    {
        $allianceId = (int)($player->getUser()->alliance_id ?? 0);
        if ($allianceId <= 0) {
            throw new Exception((string)__('t_ingame.intel.error_no_alliance'));
        }

        $share = AllianceSharedIntel::query()
            ->where('alliance_id', $allianceId)
            ->where('espionage_report_id', $espionageReportId)
            ->first();

        if ($share === null) {
            throw new Exception((string)__('t_ingame.intel.error_share_not_found'));
        }

        $isSharer = (int)$share->shared_by_user_id === $player->getId();
        $isAllianceManager = $this->diplomacyService->canManageDiplomacy($allianceId, $player->getId());

        if (!$isSharer && !$isAllianceManager) {
            throw new Exception((string)__('t_ingame.intel.error_cannot_unshare'));
        }

        $share->delete();

        return true;
    }

    /**
     * Inline-edit an active alliance-shared report's tactical callout note and/or extend its TTL
     * (+24h / +48h, capped at MAX_TTL_HOURS from now) without revoking and re-sharing.
     * Allowed for the original sharer or an alliance officer/manager.
     *
     * @throws Exception
     */
    public function updateSharedReportMeta(
        PlayerService $player,
        int $espionageReportId,
        bool $hasNoteUpdate,
        string|null $note,
        int $extendHours = 0
    ): AllianceSharedIntel {
        $allianceId = (int)($player->getUser()->alliance_id ?? 0);
        if ($allianceId <= 0) {
            throw new Exception((string)__('t_ingame.intel.error_no_alliance'));
        }

        if (!$hasNoteUpdate && $extendHours === 0) {
            throw new Exception((string)__('t_ingame.intel.error_edit_empty_request'));
        }

        if ($extendHours !== 0 && !in_array($extendHours, AllianceSharedIntel::ALLOWED_EXTEND_HOURS, true)) {
            throw new Exception((string)__('t_ingame.intel.error_invalid_extend_hours'));
        }

        $now = Date::now();

        /** @var AllianceSharedIntel|null $share */
        $share = AllianceSharedIntel::query()
            ->where('alliance_id', $allianceId)
            ->where('espionage_report_id', $espionageReportId)
            ->where('expires_at', '>', $now)
            ->first();

        if ($share === null) {
            throw new Exception((string)__('t_ingame.intel.error_share_not_found'));
        }

        $isSharer = (int)$share->shared_by_user_id === $player->getId();
        $isAllianceManager = $this->diplomacyService->canManageDiplomacy($allianceId, $player->getId());

        if (!$isSharer && !$isAllianceManager) {
            throw new Exception((string)__('t_ingame.intel.error_cannot_edit_share'));
        }

        if ($hasNoteUpdate) {
            $share->note = $this->sanitizeNote($note);
        }

        if ($extendHours > 0) {
            $baseExpiresAt = $share->expires_at->greaterThan($now)
                ? $share->expires_at->copy()
                : $now->copy();
            $candidateExpiresAt = $baseExpiresAt->addHours($extendHours);
            $maxExpiresAt = $now->copy()->addHours(AllianceSharedIntel::MAX_TTL_HOURS);
            $share->expires_at = $candidateExpiresAt->greaterThan($maxExpiresAt)
                ? $maxExpiresAt
                : $candidateExpiresAt;
        }

        $share->save();

        return $share;
    }

    /**
     * Format a positive remaining duration in seconds into compact human-readable form (e.g. 2d 4h, 6h 15m).
     */
    public function formatRemainingTime(int $seconds): string
    {
        return $this->formatAge(max(0, $seconds));
    }

    /**
     * Check whether a commander is authorized to inspect or simulate an espionage report
     * (either directly owned via Messages or actively shared within their current alliance).
     */
    public function canAccessEspionageReport(PlayerService $player, int $espionageReportId): bool
    {
        if ($espionageReportId <= 0) {
            return false;
        }

        $ownsReport = Message::query()
            ->where('user_id', $player->getId())
            ->where('espionage_report_id', $espionageReportId)
            ->exists();

        if ($ownsReport) {
            return true;
        }

        $allianceId = (int)($player->getUser()->alliance_id ?? 0);
        if ($allianceId <= 0) {
            return false;
        }

        return AllianceSharedIntel::query()
            ->where('alliance_id', $allianceId)
            ->where('espionage_report_id', $espionageReportId)
            ->where('expires_at', '>', Date::now())
            ->exists();
    }

    /**
     * Compute live deduplicated enemy target scan counts & loot totals for each
     * opposing alliance in the viewing commander's active wars (both Alliance Shared
     * Intel and Personal Intel), with zero N+1 queries.
     *
     * @param array<int, int> $enemyAllianceIds
     * @return array<int, array{
     *     alliance_targets: int,
     *     personal_targets: int,
     *     alliance_loot: int,
     *     personal_loot: int,
     *     alliance_intel_url: string,
     *     personal_intel_url: string
     * }>
     */
    public function getWarTargetIntelCounts(PlayerService $player, array $enemyAllianceIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (int $id): int => $id, $enemyAllianceIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($cleanIds === []) {
            return [];
        }

        $result = [];
        foreach ($cleanIds as $enemyId) {
            $result[$enemyId] = [
                'alliance_targets' => 0,
                'personal_targets' => 0,
                'alliance_loot' => 0,
                'personal_loot' => 0,
                'alliance_intel_url' => route('intel.index', [
                    'scope' => self::SCOPE_ALLIANCE,
                    'diplomacy' => 'war',
                    'target_alliance' => $enemyId,
                ]),
                'personal_intel_url' => route('intel.index', [
                    'diplomacy' => 'war',
                    'target_alliance' => $enemyId,
                ]),
            ];
        }

        $enemyUsers = User::query()
            ->whereIn('alliance_id', $cleanIds)
            ->get(['id', 'alliance_id']);

        if ($enemyUsers->isEmpty()) {
            return $result;
        }

        /** @var array<int, int> $userToAlliance */
        $userToAlliance = [];
        foreach ($enemyUsers as $u) {
            if ($u->alliance_id !== null) {
                $userToAlliance[(int)$u->id] = (int)$u->alliance_id;
            }
        }
        $enemyUserIds = array_keys($userToAlliance);
        if ($enemyUserIds === []) {
            return $result;
        }

        $viewerUser = $player->getUser();
        $viewerAllianceId = (int)($viewerUser->alliance_id ?? 0);
        $lootFactor = $this->characterClassService->getInactiveLootPercentage($viewerUser);

        // 1. Active non-expired Alliance Shared Intel targeting these enemy alliances
        if ($viewerAllianceId > 0) {
            $sharedReports = EspionageReport::query()
                ->join('alliance_shared_intels', 'alliance_shared_intels.espionage_report_id', '=', 'espionage_reports.id')
                ->where('alliance_shared_intels.alliance_id', $viewerAllianceId)
                ->where('alliance_shared_intels.expires_at', '>', Date::now())
                ->whereIn('espionage_reports.planet_user_id', $enemyUserIds)
                ->select('espionage_reports.*')
                ->orderByDesc('espionage_reports.id')
                ->limit(self::MAX_SCAN_ROWS)
                ->get();

            $seenAllyCoords = [];
            foreach ($sharedReports as $report) {
                $key = $this->coordKey(
                    (int)$report->planet_galaxy,
                    (int)$report->planet_system,
                    (int)$report->planet_position,
                    (int)$report->planet_type
                );
                if (isset($seenAllyCoords[$key])) {
                    continue;
                }
                $seenAllyCoords[$key] = true;

                $enemyAllianceId = $userToAlliance[(int)$report->planet_user_id] ?? 0;
                if (!isset($result[$enemyAllianceId])) {
                    continue;
                }

                $result[$enemyAllianceId]['alliance_targets']++;
                $result[$enemyAllianceId]['alliance_loot'] += $this->computeReportLootTotal($report, $lootFactor);
            }
        }

        // 2. Viewer's own Personal Intel targeting these enemy alliances
        $personalReports = EspionageReport::query()
            ->join('messages', 'messages.espionage_report_id', '=', 'espionage_reports.id')
            ->where('messages.user_id', $player->getId())
            ->whereIn('espionage_reports.planet_user_id', $enemyUserIds)
            ->select('espionage_reports.*')
            ->orderByDesc('espionage_reports.id')
            ->limit(self::MAX_SCAN_ROWS)
            ->get();

        $seenPersonalCoords = [];
        foreach ($personalReports as $report) {
            $key = $this->coordKey(
                (int)$report->planet_galaxy,
                (int)$report->planet_system,
                (int)$report->planet_position,
                (int)$report->planet_type
            );
            if (isset($seenPersonalCoords[$key])) {
                continue;
            }
            $seenPersonalCoords[$key] = true;

            $enemyAllianceId = $userToAlliance[(int)$report->planet_user_id] ?? 0;
            if (!isset($result[$enemyAllianceId])) {
                continue;
            }

            $result[$enemyAllianceId]['personal_targets']++;
            $result[$enemyAllianceId]['personal_loot'] += $this->computeReportLootTotal($report, $lootFactor);
        }

        return $result;
    }

    /**
     * Build the per-enemy-alliance Unscouted Enemy Roster digest for /wars and Alliance -> Diplomacy.
     *
     * Lists non-vacation enemy alliance members who currently lack a fresh (<24h) active Alliance
     * Shared Intel scan, prioritized by blind targets first, active before inactive, and highest
     * general highscore descending, with 1-click Galaxy jump links to each enemy's primary system.
     *
     * @param array<int, int> $enemyAllianceIds
     * @return array<int, array{
     *     total_members: int,
     *     actionable_members: int,
     *     vacation_members: int,
     *     fresh_covered_members: int,
     *     coverage_pct: int,
     *     unscouted_count: int,
     *     never_scanned_count: int,
     *     stale_scanned_count: int,
     *     remaining_hidden: int,
     *     members: array<int, array{
     *         user_id: int,
     *         username: string,
     *         profile_url: string,
     *         player_status: string,
     *         general_points: int,
     *         general_rank: int|null,
     *         military_points: int,
     *         planet_count: int,
     *         primary_coords: string|null,
     *         primary_planet_name: string|null,
     *         galaxy_url: string|null,
     *         scan_status: string,
     *         last_scan_age: string|null,
     *         has_fresh_personal_scan: bool,
     *         personal_intel_url: string|null
     *     }>
     * }>
     */
    public function getWarUnscoutedEnemyRoster(PlayerService $player, array $enemyAllianceIds, int $limitPerAlliance = 12): array
    {
        $cleanIds = array_values(array_unique(array_filter(
            array_map(static fn (int $id): int => $id, $enemyAllianceIds),
            static fn (int $id): bool => $id > 0
        )));

        $viewerAllianceId = (int)($player->getUser()->alliance_id ?? 0);
        if ($cleanIds === [] || $viewerAllianceId <= 0) {
            return [];
        }

        $limit = max(1, min(50, $limitPerAlliance));
        $now = Date::now();
        $nowTs = (int)$now->timestamp;

        $result = [];
        foreach ($cleanIds as $enemyId) {
            $result[$enemyId] = [
                'total_members' => 0,
                'actionable_members' => 0,
                'vacation_members' => 0,
                'fresh_covered_members' => 0,
                'coverage_pct' => 100,
                'unscouted_count' => 0,
                'never_scanned_count' => 0,
                'stale_scanned_count' => 0,
                'remaining_hidden' => 0,
                'members' => [],
            ];
        }

        // Batch 1: Enemy alliance members
        $enemyUsers = User::query()
            ->whereIn('alliance_id', $cleanIds)
            ->get(['id', 'username', 'alliance_id', 'time', 'vacation_mode']);

        if ($enemyUsers->isEmpty()) {
            return $result;
        }

        $enemyUserIds = [];
        foreach ($enemyUsers as $u) {
            $enemyUserIds[] = (int)$u->id;
        }

        // Batch 2: Enemy highscores for tactical prioritization
        /** @var array<int, array{general: int, general_rank: int|null, military: int}> $scoresByUser */
        $scoresByUser = [];
        $highscores = Highscore::query()
            ->whereIn('player_id', $enemyUserIds)
            ->get(['player_id', 'general', 'general_rank', 'military']);
        foreach ($highscores as $hs) {
            $scoresByUser[(int)$hs->player_id] = [
                'general' => (int)$hs->general,
                'general_rank' => $hs->general_rank > 0 ? (int)$hs->general_rank : null,
                'military' => (int)$hs->military,
            ];
        }

        // Batch 3: Non-destroyed enemy planets (earliest planet = primary/homeworld for Galaxy jump)
        /** @var array<int, array{coords: string, name: string, galaxy: int, system: int, count: int}> $planetsByUser */
        $planetsByUser = [];
        $enemyPlanets = Planet::query()
            ->whereIn('user_id', $enemyUserIds)
            ->where('planet_type', PlanetType::Planet->value)
            ->where('destroyed', 0)
            ->orderBy('id')
            ->get(['id', 'user_id', 'name', 'galaxy', 'system', 'planet']);
        foreach ($enemyPlanets as $planet) {
            $uid = (int)$planet->user_id;
            if (!isset($planetsByUser[$uid])) {
                $g = (int)$planet->galaxy;
                $s = (int)$planet->system;
                $p = (int)$planet->planet;
                $planetsByUser[$uid] = [
                    'coords' => $g . ':' . $s . ':' . $p,
                    'name' => (string)$planet->name,
                    'galaxy' => $g,
                    'system' => $s,
                    'count' => 1,
                ];
            } else {
                $planetsByUser[$uid]['count']++;
            }
        }

        // Batch 4: Latest active non-expired Alliance Shared Intel scan timestamp per enemy player
        /** @var array<int, int> $latestSharedTsByUser */
        $latestSharedTsByUser = [];
        $sharedRows = DB::table('espionage_reports')
            ->join('alliance_shared_intels', 'alliance_shared_intels.espionage_report_id', '=', 'espionage_reports.id')
            ->where('alliance_shared_intels.alliance_id', $viewerAllianceId)
            ->where('alliance_shared_intels.expires_at', '>', $now)
            ->whereIn('espionage_reports.planet_user_id', $enemyUserIds)
            ->groupBy('espionage_reports.planet_user_id')
            ->selectRaw('espionage_reports.planet_user_id as enemy_user_id, MAX(espionage_reports.created_at) as latest_scanned_at')
            ->get();

        foreach ($sharedRows as $row) {
            $uid = (int)$row->enemy_user_id;
            $rawDate = $row->latest_scanned_at;
            if (is_string($rawDate) && $rawDate !== '') {
                $latestSharedTsByUser[$uid] = (int)Date::parse($rawDate)->timestamp;
            }
        }

        // Batch 5: Latest personal scan timestamp per enemy player (to surface 1-click "Share My Scan" hint)
        /** @var array<int, int> $latestPersonalTsByUser */
        $latestPersonalTsByUser = [];
        $personalRows = DB::table('espionage_reports')
            ->join('messages', 'messages.espionage_report_id', '=', 'espionage_reports.id')
            ->where('messages.user_id', $player->getId())
            ->whereIn('espionage_reports.planet_user_id', $enemyUserIds)
            ->groupBy('espionage_reports.planet_user_id')
            ->selectRaw('espionage_reports.planet_user_id as enemy_user_id, MAX(espionage_reports.created_at) as latest_scanned_at')
            ->get();

        foreach ($personalRows as $row) {
            $uid = (int)$row->enemy_user_id;
            $rawDate = $row->latest_scanned_at;
            if (is_string($rawDate) && $rawDate !== '') {
                $latestPersonalTsByUser[$uid] = (int)Date::parse($rawDate)->timestamp;
            }
        }

        /** @var array<int, array<int, array{
         *     user_id: int,
         *     username: string,
         *     profile_url: string,
         *     player_status: string,
         *     general_points: int,
         *     general_rank: int|null,
         *     military_points: int,
         *     planet_count: int,
         *     primary_coords: string|null,
         *     primary_planet_name: string|null,
         *     galaxy_url: string|null,
         *     scan_status: string,
         *     last_scan_age: string|null,
         *     has_fresh_personal_scan: bool,
         *     personal_intel_url: string|null
         * }>> $pendingByAlliance
         */
        $pendingByAlliance = [];
        foreach ($cleanIds as $enemyId) {
            $pendingByAlliance[$enemyId] = [];
        }

        foreach ($enemyUsers as $enemyUser) {
            $enemyAllianceId = (int)($enemyUser->alliance_id ?? 0);
            if (!isset($result[$enemyAllianceId])) {
                continue;
            }

            $uid = (int)$enemyUser->id;
            $result[$enemyAllianceId]['total_members']++;

            $status = $this->resolvePlayerStatus($enemyUser, $nowTs);
            if ($status === 'vacation') {
                $result[$enemyAllianceId]['vacation_members']++;
                continue;
            }

            $result[$enemyAllianceId]['actionable_members']++;

            $sharedTs = $latestSharedTsByUser[$uid] ?? null;
            if ($sharedTs !== null && ($nowTs - $sharedTs) < self::STALE_AGE_SECONDS) {
                $result[$enemyAllianceId]['fresh_covered_members']++;
                continue;
            }

            $scanStatus = $sharedTs !== null ? 'stale' : 'unscouted';
            $lastScanAge = $sharedTs !== null ? $this->formatAge(max(0, $nowTs - $sharedTs)) : null;

            $result[$enemyAllianceId]['unscouted_count']++;
            if ($scanStatus === 'stale') {
                $result[$enemyAllianceId]['stale_scanned_count']++;
            } else {
                $result[$enemyAllianceId]['never_scanned_count']++;
            }

            $personalTs = $latestPersonalTsByUser[$uid] ?? null;
            $hasFreshPersonal = $personalTs !== null && ($nowTs - $personalTs) < self::STALE_AGE_SECONDS;

            $planetInfo = $planetsByUser[$uid] ?? null;
            $scoreInfo = $scoresByUser[$uid] ?? ['general' => 0, 'general_rank' => null, 'military' => 0];
            $username = (string)$enemyUser->username;

            $pendingByAlliance[$enemyAllianceId][] = [
                'user_id' => $uid,
                'username' => $username,
                'profile_url' => route('profile.show', ['userId' => $uid]),
                'player_status' => $status,
                'general_points' => $scoreInfo['general'],
                'general_rank' => $scoreInfo['general_rank'],
                'military_points' => $scoreInfo['military'],
                'planet_count' => $planetInfo['count'] ?? 0,
                'primary_coords' => $planetInfo['coords'] ?? null,
                'primary_planet_name' => $planetInfo['name'] ?? null,
                'galaxy_url' => $planetInfo !== null
                    ? route('galaxy.index', ['galaxy' => $planetInfo['galaxy'], 'system' => $planetInfo['system']])
                    : null,
                'scan_status' => $scanStatus,
                'last_scan_age' => $lastScanAge,
                'has_fresh_personal_scan' => $hasFreshPersonal,
                'personal_intel_url' => $hasFreshPersonal
                    ? route('intel.index', [
                        'diplomacy' => 'war',
                        'target_alliance' => $enemyAllianceId,
                        'search' => $username,
                    ])
                    : null,
            ];
        }

        foreach ($result as $enemyId => $entry) {
            $actionable = $entry['actionable_members'];
            $entry['coverage_pct'] = $actionable > 0
                ? (int)round(($entry['fresh_covered_members'] / $actionable) * 100)
                : 100;

            $rows = $pendingByAlliance[$enemyId] ?? [];
            usort($rows, static function (array $a, array $b): int {
                // 1. Completely unscouted before stale
                $aRank = $a['scan_status'] === 'unscouted' ? 0 : 1;
                $bRank = $b['scan_status'] === 'unscouted' ? 0 : 1;
                if ($aRank !== $bRank) {
                    return $aRank <=> $bRank;
                }

                // 2. Active players before inactive players
                $aActive = $a['player_status'] === 'active' ? 0 : 1;
                $bActive = $b['player_status'] === 'active' ? 0 : 1;
                if ($aActive !== $bActive) {
                    return $aActive <=> $bActive;
                }

                // 3. Higher general points first
                if ($a['general_points'] !== $b['general_points']) {
                    return $b['general_points'] <=> $a['general_points'];
                }

                return strcasecmp($a['username'], $b['username']);
            });

            $sliced = array_slice($rows, 0, $limit);
            $entry['members'] = $sliced;
            $entry['remaining_hidden'] = max(0, count($rows) - count($sliced));
            $result[$enemyId] = $entry;
        }

        return $result;
    }

    /**
     * Build the full Target Intel Board payload for the viewing commander.
     *
     * @param array{
     *     search?: string,
     *     diplomacy?: string,
     *     activity?: string,
     *     undefended_only?: bool,
     *     stale_only?: bool,
     *     min_loot?: int,
     *     max_age_hours?: int,
     *     target_alliance?: int
     * } $filters
     * @return array{
     *     scope: string,
     *     viewer_alliance: array{id: int, tag: string, name: string, can_manage: bool}|null,
     *     filtered_target_alliance: array{id: int, tag: string, name: string}|null,
     *     tab_counts: array{personal: int, alliance: int, alliance_refreshable: int},
     *     targets: array<int, array<string, mixed>>,
     *     summary: array<string, mixed>,
     *     sort: string,
     *     dir: string,
     *     filters: array{
     *         search: string,
     *         diplomacy: string,
     *         activity: string,
     *         undefended_only: bool,
     *         stale_only: bool,
     *         min_loot: int,
     *         max_age_hours: int,
     *         target_alliance: int
     *     }
     * }
     */
    public function getTargetIntelBoard(
        PlayerService $player,
        string $sort = 'loot',
        string|null $dir = null,
        array $filters = [],
        string $scope = self::SCOPE_PERSONAL
    ): array {
        $normalizedScope = in_array($scope, self::VALID_SCOPES, true) ? $scope : self::SCOPE_PERSONAL;
        $normalizedSort = in_array($sort, self::VALID_SORTS, true) ? $sort : 'loot';
        $normalizedDir = $this->normalizeDirection($normalizedSort, $dir);
        $normalizedFilters = $this->normalizeFilters($filters);

        $currentPlanet = $player->planets->current();
        $viewerUser = $player->getUser();
        $viewerAllianceId = (int)($viewerUser->alliance_id ?? 0);
        $viewerAllianceModel = $viewerAllianceId > 0 ? Alliance::find($viewerAllianceId) : null;
        $canManageAlliance = $viewerAllianceModel !== null
            && $this->diplomacyService->canManageDiplomacy($viewerAllianceId, $player->getId());

        $viewerAllianceInfo = $viewerAllianceModel !== null
            ? [
                'id' => (int)$viewerAllianceModel->id,
                'tag' => (string)$viewerAllianceModel->alliance_tag,
                'name' => (string)$viewerAllianceModel->alliance_name,
                'can_manage' => $canManageAlliance,
            ]
            : null;

        $lootPercentage = (int)round($this->characterClassService->getInactiveLootPercentage($viewerUser) * 100);
        $lootFactor = $lootPercentage / 100;

        $smallCargoCap = max(
            1,
            (int)ObjectService::getUnitObjectByMachineName('small_cargo')->properties->capacity->calculate($player)->totalValue
        );
        $largeCargoCap = max(
            1,
            (int)ObjectService::getUnitObjectByMachineName('large_cargo')->properties->capacity->calculate($player)->totalValue
        );

        $now = Date::now();
        $nowTs = (int)$now->timestamp;

        // Gather both personal & alliance deduplicated sets so tab counts stay accurate.
        [$personalLatestByKey, $personalScanCounts] = $this->fetchPersonalDeduplicatedReports($player->getId());
        [$allianceLatestByKey, $allianceScanCounts, $allianceShareByReportId] = $viewerAllianceId > 0
            ? $this->fetchAllianceDeduplicatedReports($viewerAllianceId, $now)
            : [[], [], []];

        $allianceRefreshableTotal = 0;
        foreach ($allianceLatestByKey as $coordKey => $sharedReport) {
            $personalMatch = $personalLatestByKey[$coordKey] ?? null;
            if ($personalMatch !== null && $this->isReportNewerThan($personalMatch, $sharedReport)) {
                $allianceRefreshableTotal++;
            }
        }

        $tabCounts = [
            'personal' => count($personalLatestByKey),
            'alliance' => count($allianceLatestByKey),
            'alliance_refreshable' => $allianceRefreshableTotal,
        ];

        // Select the active dataset based on scope.
        if ($normalizedScope === self::SCOPE_ALLIANCE) {
            $latestByKey = $allianceLatestByKey;
            $scanCounts = $allianceScanCounts;
            $shareMetaByReportId = $allianceShareByReportId;
        } else {
            $latestByKey = $personalLatestByKey;
            $scanCounts = $personalScanCounts;

            // For personal tab, map active alliance shares matching displayed personal report IDs.
            $shareMetaByReportId = [];
            if ($viewerAllianceId > 0 && $latestByKey !== []) {
                $displayedReportIds = array_map(
                    static fn (EspionageReport $r): int => (int)$r->id,
                    array_values($latestByKey)
                );
                $activePersonalShares = AllianceSharedIntel::query()
                    ->where('alliance_id', $viewerAllianceId)
                    ->whereIn('espionage_report_id', $displayedReportIds)
                    ->where('expires_at', '>', $now)
                    ->get();

                foreach ($activePersonalShares as $share) {
                    $shareMetaByReportId[(int)$share->espionage_report_id] = $share;
                }
            }
        }

        // Batch-load referenced users (targets + sharers), alliances, planets, and diplomacy relations (zero N+1).
        $userIds = [];
        $galaxies = [];
        $systems = [];
        foreach ($latestByKey as $report) {
            $uid = (int)$report->planet_user_id;
            if ($uid > 0) {
                $userIds[$uid] = $uid;
            }
            $galaxies[(int)$report->planet_galaxy] = (int)$report->planet_galaxy;
            $systems[(int)$report->planet_system] = (int)$report->planet_system;
        }
        foreach ($shareMetaByReportId as $share) {
            $sharerId = (int)$share->shared_by_user_id;
            if ($sharerId > 0) {
                $userIds[$sharerId] = $sharerId;
            }
        }

        /** @var Collection<int, User> $usersById */
        $usersById = $userIds !== []
            ? User::whereIn('id', array_values($userIds))->get()->keyBy('id')
            : collect();

        $allianceIds = [];
        foreach ($usersById as $user) {
            if ($user->alliance_id !== null && (int)$user->alliance_id > 0) {
                $allianceIds[(int)$user->alliance_id] = (int)$user->alliance_id;
            }
        }

        /** @var Collection<int, Alliance> $alliancesById */
        $alliancesById = $allianceIds !== []
            ? Alliance::whereIn('id', array_values($allianceIds))->get()->keyBy('id')
            : collect();

        /** @var array<string, Planet> $planetsByKey */
        $planetsByKey = [];
        if ($galaxies !== [] && $systems !== []) {
            $planets = Planet::query()
                ->whereIn('galaxy', array_values($galaxies))
                ->whereIn('system', array_values($systems))
                ->where('destroyed', 0)
                ->get(['id', 'user_id', 'name', 'galaxy', 'system', 'planet', 'planet_type', 'time_last_update']);

            foreach ($planets as $planet) {
                $pKey = $this->coordKey(
                    (int)$planet->galaxy,
                    (int)$planet->system,
                    (int)$planet->planet,
                    (int)$planet->planet_type
                );
                $planetsByKey[$pKey] = $planet;
            }
        }

        $relationMap = $viewerAllianceId > 0
            ? $this->diplomacyService->getAllianceRelationMap($viewerAllianceId)
            : [];

        $allTargets = [];
        $warCount = 0;
        $undefendedCount = 0;
        $coldCount = 0;
        $staleCount = 0;

        foreach ($latestByKey as $key => $report) {
            $galaxy = (int)$report->planet_galaxy;
            $system = (int)$report->planet_system;
            $position = (int)$report->planet_position;
            $planetType = (int)$report->planet_type;
            $isMoon = $planetType === PlanetType::Moon->value;
            $coords = $galaxy . ':' . $system . ':' . $position;

            $targetUserId = (int)$report->planet_user_id;
            /** @var User|null $targetUser */
            $targetUser = $targetUserId > 0 ? $usersById->get($targetUserId) : null;
            /** @var Planet|null $livePlanet */
            $livePlanet = $planetsByKey[$key] ?? null;

            $playerInfo = is_array($report->player_info) ? $report->player_info : [];
            $playerName = $targetUser !== null
                ? (string)$targetUser->username
                : (string)($playerInfo['player_name'] ?? __('t_ingame.intel.unknown_commander'));

            $planetName = $livePlanet !== null
                ? (string)$livePlanet->name
                : ($isMoon ? __('t_ingame.intel.moon_label') : __('t_ingame.intel.planet_label')) . ' [' . $coords . ']';

            $targetAllianceId = $targetUser !== null && $targetUser->alliance_id !== null
                ? (int)$targetUser->alliance_id
                : null;
            /** @var Alliance|null $targetAlliance */
            $targetAlliance = $targetAllianceId !== null && $targetAllianceId > 0
                ? $alliancesById->get($targetAllianceId)
                : null;
            $allianceTag = $targetAlliance !== null ? (string)$targetAlliance->alliance_tag : null;

            [$diplomacyStatus, $diplomacyBadge, $diplomacyRank] = $this->resolveDiplomacy(
                $viewerAllianceId,
                $targetAllianceId,
                $relationMap
            );

            $playerStatus = $this->resolvePlayerStatus($targetUser, $nowTs);

            $resources = is_array($report->resources) ? $report->resources : [];
            $metal = max(0, (int)floor((float)($resources['metal'] ?? 0)));
            $crystal = max(0, (int)floor((float)($resources['crystal'] ?? 0)));
            $deuterium = max(0, (int)floor((float)($resources['deuterium'] ?? 0)));
            $resourcesTotal = $metal + $crystal + $deuterium;

            $lootTotal = (int)(
                floor($metal * $lootFactor)
                + floor($crystal * $lootFactor)
                + floor($deuterium * $lootFactor)
            );

            $smallCargosNeeded = $lootTotal > 0 ? (int)ceil($lootTotal / $smallCargoCap) : 0;
            $largeCargosNeeded = $lootTotal > 0 ? (int)ceil($lootTotal / $largeCargoCap) : 0;

            $fleetValue = $this->computeUnitResourceValue($report->ships);
            $defenseValue = $this->computeUnitResourceValue($report->defense);
            $isUndefended = $fleetValue === 0 && $defenseValue === 0;

            $activityMinutes = isset($playerInfo['activity_minutes'])
                ? max(0, (int)$playerInfo['activity_minutes'])
                : ($livePlanet !== null
                    ? max(0, (int)floor(($nowTs - (int)$livePlanet->time_last_update) / 60))
                    : 61);

            if ($activityMinutes < 15) {
                $activityBucket = 'hot';
                $activityLabel = '<15m';
            } elseif ($activityMinutes <= 60) {
                $activityBucket = 'warm';
                $activityLabel = $activityMinutes . 'm';
            } else {
                $activityBucket = 'cold';
                $activityLabel = '>60m';
            }

            $createdAt = $report->created_at ?? $now;
            $scannedAtTs = (int)$createdAt->timestamp;
            $ageSeconds = max(0, $nowTs - $scannedAtTs);
            $ageFormatted = $this->formatAge($ageSeconds);
            $scannedAtUtc = Date::createFromTimestamp($scannedAtTs)->utc()->format('Y-m-d H:i') . ' UTC';

            /** @var AllianceSharedIntel|null $shareRecord */
            $shareRecord = $shareMetaByReportId[(int)$report->id] ?? null;
            $isSharedWithAlliance = $shareRecord !== null;
            $sharedByUserId = $shareRecord !== null ? (int)$shareRecord->shared_by_user_id : null;
            /** @var User|null $sharerUser */
            $sharerUser = $sharedByUserId !== null ? $usersById->get($sharedByUserId) : null;
            $sharedByName = $sharerUser !== null ? (string)$sharerUser->username : null;
            $sharedByProfileUrl = $sharedByUserId !== null && $sharedByUserId > 0
                ? route('profile.show', ['userId' => $sharedByUserId])
                : null;
            $sharedNote = $shareRecord?->note;
            $sharedExpiresTs = $shareRecord !== null ? (int)$shareRecord->expires_at->timestamp : null;
            $sharedExpiresIn = $sharedExpiresTs !== null
                ? $this->formatAge(max(0, $sharedExpiresTs - $nowTs))
                : null;
            $sharedExpiresAtUtc = $sharedExpiresTs !== null
                ? Date::createFromTimestamp($sharedExpiresTs)->utc()->format('Y-m-d H:i') . ' UTC'
                : null;
            $isExpiringSoon = $sharedExpiresTs !== null
                && ($sharedExpiresTs - $nowTs) <= self::EXPIRING_SOON_SECONDS;
            $canUnshare = $shareRecord !== null
                && ((int)$shareRecord->shared_by_user_id === $player->getId() || $canManageAlliance);

            $hasNewerPersonalScan = false;
            $newerPersonalReportId = null;
            $newerPersonalAgeFormatted = null;
            $newerPersonalScannedAtUtc = null;
            $newerPersonalLootTotal = null;
            if ($normalizedScope === self::SCOPE_ALLIANCE) {
                $personalMatch = $personalLatestByKey[$key] ?? null;
                if ($personalMatch !== null && $this->isReportNewerThan($personalMatch, $report)) {
                    $personalCreatedAt = $personalMatch->created_at ?? $now;
                    $personalScannedTs = (int)$personalCreatedAt->timestamp;
                    $hasNewerPersonalScan = true;
                    $newerPersonalReportId = (int)$personalMatch->id;
                    $newerPersonalAgeFormatted = $this->formatAge(max(0, $nowTs - $personalScannedTs));
                    $newerPersonalScannedAtUtc = Date::createFromTimestamp($personalScannedTs)->utc()->format('Y-m-d H:i') . ' UTC';
                    $newerPersonalLootTotal = $this->computeReportLootTotal($personalMatch, $lootFactor);
                }
            }

            $isStale = $ageSeconds >= self::STALE_AGE_SECONDS;
            if ($diplomacyStatus === AllianceRelation::TYPE_WAR) {
                $warCount++;
            }
            if ($isUndefended) {
                $undefendedCount++;
            }
            if ($activityBucket === 'cold') {
                $coldCount++;
            }
            if ($isStale) {
                $staleCount++;
            }

            $allTargets[] = [
                'report_id' => (int)$report->id,
                'scans_count' => $scanCounts[$key] ?? 1,
                'coords' => $coords,
                'galaxy' => $galaxy,
                'system' => $system,
                'position' => $position,
                'planet_type' => $planetType,
                'is_moon' => $isMoon,
                'planet_name' => $planetName,
                'target_user_id' => $targetUserId,
                'player_name' => $playerName,
                'player_status' => $playerStatus,
                'alliance_id' => $targetAllianceId,
                'alliance_tag' => $allianceTag,
                'diplomacy_status' => $diplomacyStatus,
                'diplomacy_badge' => $diplomacyBadge,
                'diplomacy_rank' => $diplomacyRank,
                'metal' => $metal,
                'crystal' => $crystal,
                'deuterium' => $deuterium,
                'resources_total' => $resourcesTotal,
                'loot_percentage' => $lootPercentage,
                'loot_total' => $lootTotal,
                'small_cargos_needed' => $smallCargosNeeded,
                'large_cargos_needed' => $largeCargosNeeded,
                'fleet_value' => $fleetValue,
                'defense_value' => $defenseValue,
                'is_undefended' => $isUndefended,
                'activity_minutes' => $activityMinutes,
                'activity_bucket' => $activityBucket,
                'activity_label' => $activityLabel,
                'scanned_at_ts' => $scannedAtTs,
                'scanned_at_utc' => $scannedAtUtc,
                'age_seconds' => $ageSeconds,
                'age_formatted' => $ageFormatted,
                'is_stale' => $isStale,
                'counter_espionage_chance' => $report->counter_espionage_chance !== null
                    ? (int)$report->counter_espionage_chance
                    : null,
                'is_shared_with_alliance' => $isSharedWithAlliance,
                'shared_by_user_id' => $sharedByUserId,
                'shared_by_name' => $sharedByName,
                'shared_by_profile_url' => $sharedByProfileUrl,
                'shared_note' => $sharedNote,
                'shared_expires_in' => $sharedExpiresIn,
                'shared_expires_at_utc' => $sharedExpiresAtUtc,
                'is_expiring_soon' => $isExpiringSoon,
                'can_unshare' => $canUnshare,
                'has_newer_personal_scan' => $hasNewerPersonalScan,
                'newer_personal_report_id' => $newerPersonalReportId,
                'newer_personal_age_formatted' => $newerPersonalAgeFormatted,
                'newer_personal_scanned_at_utc' => $newerPersonalScannedAtUtc,
                'newer_personal_loot_total' => $newerPersonalLootTotal,
                'galaxy_url' => route('galaxy.index', [
                    'galaxy' => $galaxy,
                    'system' => $system,
                ]),
                'profile_url' => $targetUserId > 0
                    ? route('profile.show', ['userId' => $targetUserId])
                    : null,
                'simulate_url' => route('simulator.index', [
                    'espionage_report' => (int)$report->id,
                ]),
                'flight_calc_url' => route('fleet.calculator.index', [
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'position' => $position,
                    'type' => $planetType,
                    'mission' => 1,
                ]),
                'raid_sc_url' => route('fleet.index', [
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'position' => $position,
                    'type' => $planetType,
                    'mission' => 1,
                    'am202' => max(1, $smallCargosNeeded),
                ]),
                'raid_lc_url' => route('fleet.index', [
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'position' => $position,
                    'type' => $planetType,
                    'mission' => 1,
                    'am203' => max(1, $largeCargosNeeded),
                ]),
                'share_url' => URL::signedRoute('reports.shared.espionage', [
                    'espionageReport' => (int)$report->id,
                ]),
                'wave_plan' => $this->raidWavePlanner->buildPlan(
                    $metal,
                    $crystal,
                    $deuterium,
                    $lootPercentage,
                    $smallCargoCap,
                    $largeCargoCap,
                    RaidWavePlannerService::MAX_WAVES,
                    [
                        'galaxy' => $galaxy,
                        'system' => $system,
                        'position' => $position,
                        'planet_type' => $planetType,
                    ]
                ),
            ];
        }

        $filtered = array_values(array_filter(
            $allTargets,
            fn (array $row): bool => $this->matchesFilters($row, $normalizedFilters)
        ));

        usort(
            $filtered,
            fn (array $a, array $b): int => $this->compareRows($a, $b, $normalizedSort, $normalizedDir)
        );

        $filteredLootTotal = 0;
        $visibleStaleCount = 0;
        $visibleRefreshableCount = 0;
        $visibleUnsharedCount = 0;
        $expiringSoonCount = 0;
        foreach ($allTargets as $row) {
            if (!empty($row['is_expiring_soon'])) {
                $expiringSoonCount++;
            }
        }
        foreach ($filtered as $row) {
            $filteredLootTotal += (int)$row['loot_total'];
            if (!empty($row['is_stale'])) {
                $visibleStaleCount++;
            }
            if (!empty($row['has_newer_personal_scan'])) {
                $visibleRefreshableCount++;
            }
            if (
                $normalizedScope === self::SCOPE_PERSONAL
                && $viewerAllianceId > 0
                && empty($row['is_shared_with_alliance'])
            ) {
                $visibleUnsharedCount++;
            }
        }

        $probesAvailable = $currentPlanet->getObjectAmount('espionage_probe');
        $probesPerMission = max(1, $player->getEspionageProbesAmount() ?? 1);
        $usedSlots = $player->getFleetSlotsInUse();
        $maxSlots = $player->getFleetSlotsMax();
        $freeSlots = max(0, $maxSlots - $usedSlots);
        $probeSupportedRuns = intdiv(max(0, $probesAvailable), $probesPerMission);
        $sweepableStaleTargets = min($visibleStaleCount, $freeSlots, $probeSupportedRuns);
        $currentCoords = $currentPlanet->getPlanetCoordinates();

        $filteredTargetAlliance = null;
        if ($normalizedFilters['target_alliance'] > 0) {
            /** @var Alliance|null $targetAllianceModel */
            $targetAllianceModel = $alliancesById->get($normalizedFilters['target_alliance'])
                ?? Alliance::find($normalizedFilters['target_alliance']);
            if ($targetAllianceModel !== null) {
                $filteredTargetAlliance = [
                    'id' => (int)$targetAllianceModel->id,
                    'tag' => (string)$targetAllianceModel->alliance_tag,
                    'name' => (string)$targetAllianceModel->alliance_name,
                ];
            }
        }

        return [
            'scope' => $normalizedScope,
            'viewer_alliance' => $viewerAllianceInfo,
            'filtered_target_alliance' => $filteredTargetAlliance,
            'tab_counts' => $tabCounts,
            'targets' => $filtered,
            'summary' => [
                'total_targets' => count($allTargets),
                'filtered_targets' => count($filtered),
                'total_lootable' => $filteredLootTotal,
                'war_targets' => $warCount,
                'undefended_targets' => $undefendedCount,
                'cold_targets' => $coldCount,
                'stale_targets' => $staleCount,
                'visible_stale_targets' => $visibleStaleCount,
                'visible_unshared_targets' => $visibleUnsharedCount,
                'refreshable_shared_targets' => $allianceRefreshableTotal,
                'visible_refreshable_shared_targets' => $visibleRefreshableCount,
                'expiring_soon_targets' => $expiringSoonCount,
                'probes_available' => $probesAvailable,
                'probes_per_mission' => $probesPerMission,
                'used_slots' => $usedSlots,
                'max_slots' => $maxSlots,
                'free_slots' => $freeSlots,
                'sweepable_stale_targets' => $sweepableStaleTargets,
                'loot_percentage' => $lootPercentage,
                'small_cargo_cap' => $smallCargoCap,
                'large_cargo_cap' => $largeCargoCap,
                'current_planet_name' => $currentPlanet->getPlanetName(),
                'current_planet_coords' => $currentCoords->asString(),
                'current_planet_is_moon' => $currentPlanet->isMoon(),
            ],
            'sort' => $normalizedSort,
            'dir' => $normalizedDir,
            'filters' => $normalizedFilters,
        ];
    }

    /**
     * Determine whether $candidate is strictly newer than $baseline (by created_at, tie-broken by id).
     */
    private function isReportNewerThan(EspionageReport $candidate, EspionageReport $baseline): bool
    {
        if ((int)$candidate->id === (int)$baseline->id) {
            return false;
        }

        $candidateTs = (int)($candidate->created_at->timestamp ?? 0);
        $baselineTs = (int)($baseline->created_at->timestamp ?? 0);

        if ($candidateTs !== $baselineTs) {
            return $candidateTs > $baselineTs;
        }

        return (int)$candidate->id > (int)$baseline->id;
    }

    /**
     * Fetch and deduplicate the viewing commander's own espionage reports.
     *
     * @return array{0: array<string, EspionageReport>, 1: array<string, int>}
     */
    private function fetchPersonalDeduplicatedReports(int $userId): array
    {
        $rawReports = EspionageReport::query()
            ->join('messages', 'messages.espionage_report_id', '=', 'espionage_reports.id')
            ->where('messages.user_id', $userId)
            ->select('espionage_reports.*')
            ->latest('espionage_reports.created_at')
            ->orderByDesc('espionage_reports.id')
            ->limit(self::MAX_SCAN_ROWS)
            ->get();

        /** @var array<string, EspionageReport> $latestByKey */
        $latestByKey = [];
        /** @var array<string, int> $scanCounts */
        $scanCounts = [];

        foreach ($rawReports as $report) {
            $key = $this->coordKey(
                (int)$report->planet_galaxy,
                (int)$report->planet_system,
                (int)$report->planet_position,
                (int)$report->planet_type
            );
            $scanCounts[$key] = ($scanCounts[$key] ?? 0) + 1;
            if (!isset($latestByKey[$key])) {
                $latestByKey[$key] = $report;
            }
        }

        return [$latestByKey, $scanCounts];
    }

    /**
     * Fetch and deduplicate active (non-expired) espionage reports shared with an alliance.
     *
     * @return array{
     *     0: array<string, EspionageReport>,
     *     1: array<string, int>,
     *     2: array<int, AllianceSharedIntel>
     * }
     */
    private function fetchAllianceDeduplicatedReports(int $allianceId, Carbon $now): array
    {
        $shares = AllianceSharedIntel::query()
            ->with('espionageReport')
            ->where('alliance_id', $allianceId)
            ->where('expires_at', '>', $now)
            ->orderByDesc('espionage_report_id')
            ->orderByDesc('id')
            ->limit(self::MAX_SCAN_ROWS)
            ->get();

        /** @var array<string, EspionageReport> $latestByKey */
        $latestByKey = [];
        /** @var array<string, int> $scanCounts */
        $scanCounts = [];
        /** @var array<int, AllianceSharedIntel> $shareByReportId */
        $shareByReportId = [];

        foreach ($shares as $share) {
            $report = $share->espionageReport;
            if ($report === null) {
                continue;
            }

            $key = $this->coordKey(
                (int)$report->planet_galaxy,
                (int)$report->planet_system,
                (int)$report->planet_position,
                (int)$report->planet_type
            );
            $scanCounts[$key] = ($scanCounts[$key] ?? 0) + 1;
            if (!isset($latestByKey[$key]) || $this->isReportNewerThan($report, $latestByKey[$key])) {
                $latestByKey[$key] = $report;
                $shareByReportId[(int)$report->id] = $share;
            }
        }

        return [$latestByKey, $scanCounts, $shareByReportId];
    }

    private function sanitizeNote(string|null $note): string|null
    {
        if ($note === null) {
            return null;
        }
        $trimmed = trim(preg_replace('/\s+/', ' ', $note) ?? '');
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, AllianceSharedIntel::MAX_NOTE_LENGTH);
    }

    private function coordKey(int $galaxy, int $system, int $position, int $planetType): string
    {
        return $galaxy . ':' . $system . ':' . $position . ':' . $planetType;
    }

    private function normalizeDirection(string $sort, string|null $dir): string
    {
        if ($dir === 'asc' || $dir === 'desc') {
            return $dir;
        }

        return match ($sort) {
            'age', 'diplomacy', 'fleet', 'defense', 'coords' => 'asc',
            default => 'desc',
        };
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{
     *     search: string,
     *     diplomacy: string,
     *     activity: string,
     *     undefended_only: bool,
     *     stale_only: bool,
     *     min_loot: int,
     *     max_age_hours: int,
     *     target_alliance: int
     * }
     */
    private function normalizeFilters(array $filters): array
    {
        $search = trim((string)($filters['search'] ?? ''));
        $diplomacy = (string)($filters['diplomacy'] ?? 'all');
        if (!in_array($diplomacy, self::VALID_DIPLOMACY_FILTERS, true)) {
            $diplomacy = 'all';
        }

        $activity = (string)($filters['activity'] ?? 'all');
        if (!in_array($activity, self::VALID_ACTIVITY_FILTERS, true)) {
            $activity = 'all';
        }

        $undefendedOnly = filter_var($filters['undefended_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $staleOnly = filter_var($filters['stale_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $minLoot = max(0, (int)($filters['min_loot'] ?? 0));
        $maxAgeHours = max(0, (int)($filters['max_age_hours'] ?? 0));
        $targetAlliance = max(0, (int)($filters['target_alliance'] ?? 0));

        return [
            'search' => $search,
            'diplomacy' => $diplomacy,
            'activity' => $activity,
            'undefended_only' => $undefendedOnly,
            'stale_only' => $staleOnly,
            'min_loot' => $minLoot,
            'max_age_hours' => $maxAgeHours,
            'target_alliance' => $targetAlliance,
        ];
    }

    private function computeReportLootTotal(EspionageReport $report, float $lootFactor): int
    {
        $resources = is_array($report->resources) ? $report->resources : [];
        $metal = max(0, (int)floor((float)($resources['metal'] ?? 0)));
        $crystal = max(0, (int)floor((float)($resources['crystal'] ?? 0)));
        $deuterium = max(0, (int)floor((float)($resources['deuterium'] ?? 0)));

        return (int)(
            floor($metal * $lootFactor)
            + floor($crystal * $lootFactor)
            + floor($deuterium * $lootFactor)
        );
    }

    /**
     * @param array<int, string> $relationMap
     * @return array{0: string|null, 1: string|null, 2: int}
     */
    private function resolveDiplomacy(int $viewerAllianceId, int|null $targetAllianceId, array $relationMap): array
    {
        if ($viewerAllianceId <= 0 || $targetAllianceId === null || $targetAllianceId <= 0) {
            return [null, null, 2];
        }

        if ($targetAllianceId === $viewerAllianceId) {
            return ['own_alliance', (string)__('t_ingame.galaxy.diplomacy_badge_allied'), 5];
        }

        $relation = $relationMap[$targetAllianceId] ?? null;

        return match ($relation) {
            AllianceRelation::TYPE_WAR => [AllianceRelation::TYPE_WAR, (string)__('t_ingame.galaxy.diplomacy_badge_war'), 1],
            AllianceRelation::TYPE_NAP => [AllianceRelation::TYPE_NAP, (string)__('t_ingame.galaxy.diplomacy_badge_nap'), 3],
            AllianceRelation::TYPE_ALLIED => [AllianceRelation::TYPE_ALLIED, (string)__('t_ingame.galaxy.diplomacy_badge_allied'), 4],
            default => [null, null, 2],
        };
    }

    private function resolvePlayerStatus(User|null $user, int $nowTs): string
    {
        if ($user === null) {
            return 'active';
        }

        if ((bool)$user->vacation_mode) {
            return 'vacation';
        }

        $lastTime = (int)$user->time;
        if ($lastTime > 0) {
            $daysOffline = ($nowTs - $lastTime) / 86400;
            if ($daysOffline >= 28) {
                return 'longinactive';
            }
            if ($daysOffline >= 7) {
                return 'inactive';
            }
        }

        return 'active';
    }

    /**
     * Sum total resource value (metal + crystal + deuterium) of scanned units.
     * Returns null if the espionage report did not reveal that section.
     *
     * @param array<string, int>|null $units
     */
    private function computeUnitResourceValue(array|null $units): int|null
    {
        if ($units === null) {
            return null;
        }

        $total = 0;
        foreach ($units as $machineName => $amount) {
            $qty = max(0, (int)$amount);
            if ($qty === 0) {
                continue;
            }
            $total += $qty * $this->getUnitCostValue((string)$machineName);
        }

        return $total;
    }

    private function getUnitCostValue(string $machineName): int
    {
        if (isset($this->unitValueCache[$machineName])) {
            return $this->unitValueCache[$machineName];
        }

        try {
            $unit = ObjectService::getUnitObjectByMachineName($machineName);
            $cost = (int)$unit->price->resources->metal->get()
                + (int)$unit->price->resources->crystal->get()
                + (int)$unit->price->resources->deuterium->get();
        } catch (Throwable) {
            $cost = 0;
        }

        $this->unitValueCache[$machineName] = $cost;

        return $cost;
    }

    private function formatAge(int $ageSeconds): string
    {
        if ($ageSeconds < 60) {
            return '<1m';
        }

        $minutes = (int)floor($ageSeconds / 60);
        if ($minutes < 60) {
            return $minutes . 'm';
        }

        $hours = (int)floor($minutes / 60);
        $remMinutes = $minutes % 60;
        if ($hours < 24) {
            return $remMinutes > 0 ? $hours . 'h ' . $remMinutes . 'm' : $hours . 'h';
        }

        $days = (int)floor($hours / 24);
        $remHours = $hours % 24;

        return $remHours > 0 ? $days . 'd ' . $remHours . 'h' : $days . 'd';
    }

    /**
     * @param array<string, mixed> $row
     * @param array{
     *     search: string,
     *     diplomacy: string,
     *     activity: string,
     *     undefended_only: bool,
     *     stale_only: bool,
     *     min_loot: int,
     *     max_age_hours: int,
     *     target_alliance: int
     * } $filters
     */
    private function matchesFilters(array $row, array $filters): bool
    {
        if ($filters['target_alliance'] > 0 && (int)($row['alliance_id'] ?? 0) !== $filters['target_alliance']) {
            return false;
        }

        if ($filters['search'] !== '') {
            $needle = mb_strtolower($filters['search']);
            $haystack = mb_strtolower(implode(' ', [
                (string)$row['player_name'],
                (string)$row['planet_name'],
                (string)($row['alliance_tag'] ?? ''),
                (string)$row['coords'],
                (string)($row['shared_by_name'] ?? ''),
                (string)($row['shared_note'] ?? ''),
            ]));
            if (!str_contains($haystack, $needle)) {
                return false;
            }
        }

        $dip = $row['diplomacy_status'];
        if ($filters['diplomacy'] !== 'all') {
            $matchesDip = match ($filters['diplomacy']) {
                'war' => $dip === AllianceRelation::TYPE_WAR,
                'neutral' => $dip === null,
                'hostile_or_neutral' => $dip === AllianceRelation::TYPE_WAR || $dip === null,
                'nap' => $dip === AllianceRelation::TYPE_NAP,
                'allied' => $dip === AllianceRelation::TYPE_ALLIED || $dip === 'own_alliance',
                default => true,
            };
            if (!$matchesDip) {
                return false;
            }
        }

        if ($filters['activity'] !== 'all') {
            $matchesAct = match ($filters['activity']) {
                'cold' => $row['activity_bucket'] === 'cold',
                'warm' => $row['activity_bucket'] === 'warm',
                'hot' => $row['activity_bucket'] === 'hot',
                'inactive' => $row['player_status'] === 'inactive' || $row['player_status'] === 'longinactive',
                default => true,
            };
            if (!$matchesAct) {
                return false;
            }
        }

        if ($filters['undefended_only'] && !$row['is_undefended']) {
            return false;
        }

        if ($filters['stale_only'] && !$row['is_stale']) {
            return false;
        }

        if ($filters['min_loot'] > 0 && (int)$row['loot_total'] < $filters['min_loot']) {
            return false;
        }

        if ($filters['max_age_hours'] > 0 && (int)$row['age_seconds'] > ($filters['max_age_hours'] * 3600)) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private function compareRows(array $a, array $b, string $sort, string $dir): int
    {
        $mult = $dir === 'asc' ? 1 : -1;

        if ($sort === 'fleet' || $sort === 'defense') {
            $key = $sort === 'fleet' ? 'fleet_value' : 'defense_value';
            $av = $a[$key];
            $bv = $b[$key];
            // Unscanned targets always sink to the bottom regardless of sort direction.
            if ($av === null && $bv === null) {
                return (int)$b['loot_total'] <=> (int)$a['loot_total'];
            }
            if ($av === null) {
                return 1;
            }
            if ($bv === null) {
                return -1;
            }

            $cmp = ((int)$av <=> (int)$bv) * $mult;

            return $cmp !== 0 ? $cmp : ((int)$b['loot_total'] <=> (int)$a['loot_total']);
        }

        $cmp = match ($sort) {
            'activity' => ((int)$a['activity_minutes'] <=> (int)$b['activity_minutes']) * $mult,
            'age' => ((int)$a['age_seconds'] <=> (int)$b['age_seconds']) * $mult,
            'diplomacy' => ((int)$a['diplomacy_rank'] <=> (int)$b['diplomacy_rank']) * $mult,
            'coords' => (
                ((int)$a['galaxy'] * 1000000 + (int)$a['system'] * 1000 + (int)$a['position'] * 10 + (int)$a['planet_type'])
                <=>
                ((int)$b['galaxy'] * 1000000 + (int)$b['system'] * 1000 + (int)$b['position'] * 10 + (int)$b['planet_type'])
            ) * $mult,
            default => ((int)$a['loot_total'] <=> (int)$b['loot_total']) * $mult,
        };

        if ($cmp !== 0) {
            return $cmp;
        }

        // Secondary tiebreaker: richest loot first, then freshest scan.
        $lootCmp = (int)$b['loot_total'] <=> (int)$a['loot_total'];

        return $lootCmp !== 0 ? $lootCmp : ((int)$a['age_seconds'] <=> (int)$b['age_seconds']);
    }
}
