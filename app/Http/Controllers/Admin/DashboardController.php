<?php

namespace OGame\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use OGame\Http\Controllers\OGameController;
use OGame\Models\AdminAuditLog;
use OGame\Models\Auction;
use OGame\Models\FleetMission;
use OGame\Models\User;
use OGame\Services\AuctionService;
use OGame\Services\BotService;
use OGame\Services\DiscordNotifier;
use OGame\Services\PirateService;
use OGame\Services\SettingsService;
use Throwable;

class DashboardController extends OGameController
{
    /** Heartbeat older than this many seconds is flagged as stale. */
    private const int HEARTBEAT_STALE_SECONDS = 180;

    /** Users active within this many seconds are counted as online. */
    private const int ONLINE_WINDOW_SECONDS = 900;

    public function index(
        SettingsService $settings,
        BotService $botService,
        PirateService $pirateService,
        AuctionService $auctionService,
        DiscordNotifier $discord,
    ): View {
        $now = (int)Date::now()->timestamp;

        $humanPlayers = User::where('is_bot', false)->count();
        $onlinePlayers = User::where('is_bot', false)
            ->where('time', '>=', (string)($now - self::ONLINE_WINDOW_SECONDS))
            ->count();

        $botIds = User::where('is_bot', true)->pluck('id')->all();
        $totalBots = count($botIds);
        $pirateBots = User::where('is_bot', true)->where('bot_personality', 'pirate')->count();
        $flyingFleets = FleetMission::where('processed', 0)->count();

        $raids24h = $botIds === []
            ? 0
            : FleetMission::where('mission_type', 1)
                ->whereIn('user_id', $botIds)
                ->whereNull('parent_id')
                ->where('time_departure', '>=', $now - 86400)
                ->count();

        $raidsPlayers24h = $botIds === []
            ? 0
            : FleetMission::where('mission_type', 1)
                ->whereIn('user_id', $botIds)
                ->whereNull('parent_id')
                ->where('time_departure', '>=', $now - 86400)
                ->whereHas('planetTo', fn ($q) => $q->whereNotIn('user_id', $botIds))
                ->count();

        $heartbeatAt = (int)$settings->get('scheduler_last_heartbeat_at', 0);
        $heartbeatAge = $heartbeatAt > 0 ? max(0, $now - $heartbeatAt) : null;
        $schedulerHealthy = $heartbeatAge !== null && $heartbeatAge <= self::HEARTBEAT_STALE_SECONDS;

        $pendingJobs = $this->safeTableCount('jobs');
        $failedJobsCount = $this->safeTableCount('failed_jobs');
        $recentFailedJobs = $this->loadRecentFailedJobs();

        $activeAuction = $auctionService->current();
        $unclaimedAuctions = Auction::where('status', Auction::STATUS_SETTLED)
            ->whereNull('claimed_at')
            ->count();

        $nextPirateRaidAt = (int)$settings->get(PirateService::NEXT_RAID_AT_KEY, 0);

        $auditLogs = AdminAuditLog::orderByDesc('id')->limit(25)->get();

        return view('ingame.admin.dashboard')->with([
            'now' => $now,
            'stats' => [
                'human_players' => $humanPlayers,
                'online_players' => $onlinePlayers,
                'total_bots' => $totalBots,
                'pirate_bots' => $pirateBots,
                'flying_fleets' => $flyingFleets,
                'raids_24h' => $raids24h,
                'raids_players_24h' => $raidsPlayers24h,
            ],
            'health' => [
                'scheduler_heartbeat_at' => $heartbeatAt,
                'scheduler_age_seconds' => $heartbeatAge,
                'scheduler_healthy' => $schedulerHealthy,
                'pending_jobs' => $pendingJobs,
                'failed_jobs' => $failedJobsCount,
                'environment' => (string)app()->environment(),
                'dev_shortcuts_enabled' => (bool)config('app.admin_dev_shortcuts'),
                'discord_configured' => $discord->enabled(),
                'trusted_proxies' => (string)config('trustedproxy.proxies', ''),
            ],
            'features' => [
                'bots_enabled' => $botService->isEnabled(),
                'pirates_enabled' => $pirateService->isEnabled(),
                'next_pirate_raid_at' => $nextPirateRaidAt,
                'pirate_window_open' => $pirateService->isRaidWindowOpen(),
                'auction_enabled' => $auctionService->isEnabled(),
                'active_auction' => $activeAuction,
                'unclaimed_auctions' => $unclaimedAuctions,
            ],
            'recent_failed_jobs' => $recentFailedJobs,
            'audit_logs' => $auditLogs,
        ]);
    }

    public function retryFailedJobs(): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => ['all']]);

        return redirect()->route('admin.dashboard.index')
            ->with('status', __('t_ingame.admin_dashboard.failed_jobs_retried'));
    }

    public function flushFailedJobs(): RedirectResponse
    {
        Artisan::call('queue:flush');

        return redirect()->route('admin.dashboard.index')
            ->with('status', __('t_ingame.admin_dashboard.failed_jobs_flushed'));
    }

    private function safeTableCount(string $table): int
    {
        try {
            if (!Schema::hasTable($table)) {
                return 0;
            }

            return DB::table($table)->count();
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @return list<array{id: string, queue: string, failed_at: string, error: string}>
     */
    private function loadRecentFailedJobs(): array
    {
        try {
            if (!Schema::hasTable('failed_jobs')) {
                return [];
            }

            $rows = DB::table('failed_jobs')
                ->latest('failed_at')
                ->limit(5)
                ->get(['uuid', 'id', 'queue', 'failed_at', 'exception']);

            $result = [];
            foreach ($rows as $row) {
                $firstLine = trim(strtok((string)$row->exception, "\n") ?: '');
                $result[] = [
                    'id' => (string)($row->uuid ?? $row->id),
                    'queue' => (string)$row->queue,
                    'failed_at' => (string)$row->failed_at,
                    'error' => mb_substr($firstLine, 0, 140),
                ];
            }

            return $result;
        } catch (Throwable) {
            return [];
        }
    }
}
