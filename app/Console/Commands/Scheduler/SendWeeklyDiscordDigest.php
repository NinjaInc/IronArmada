<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OGame\Services\DiscordCommunityService;

#[Description('Send the weekly Iron Armada leaderboard, Hall of Fame battles, and auction digest to Discord')]
#[Signature('ogamex:discord:weekly-digest {--force : Send even if weekly digest setting is disabled}')]
class SendWeeklyDiscordDigest extends Command
{
    public function handle(DiscordCommunityService $communityService): int
    {
        $sent = $communityService->sendWeeklyDigest((bool)$this->option('force'));

        $this->info($sent ? 'Weekly Discord digest sent.' : 'Weekly Discord digest skipped (disabled or webhook not configured).');

        return self::SUCCESS;
    }
}
