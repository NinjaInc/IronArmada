<?php

use Illuminate\Support\Facades\Date;
use OGame\Console\Commands\Scheduler\AuctionTick;
use OGame\Console\Commands\Scheduler\CleanupDestroyedPlanets;
use OGame\Console\Commands\Scheduler\CleanupWreckFields;
use OGame\Console\Commands\Scheduler\DarkMatterRegenerateCommand;
use OGame\Console\Commands\Scheduler\DeleteOldMessages;
use OGame\Console\Commands\Scheduler\GenerateAllianceHighscores;
use OGame\Console\Commands\Scheduler\GenerateHighscoreRanks;
use OGame\Console\Commands\Scheduler\GenerateHighscores;
use OGame\Console\Commands\Scheduler\ResetDebrisFields;
use OGame\Console\Commands\Scheduler\RunBots;
use OGame\Console\Commands\Scheduler\SendWeeklyDiscordDigest;
use OGame\Services\SettingsService;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Schedule::command(GenerateHighscores::class)->everyFiveMinutes();
// Alliance highscores should run after player highscores since they depend on them
Schedule::command(GenerateAllianceHighscores::class)->everyFiveMinutes();
// Generates ranks for both player and alliance highscores
Schedule::command(GenerateHighscoreRanks::class)->everyFiveMinutes();

// Reset empty debris fields weekly on Monday at 1:00 AM
Schedule::command(ResetDebrisFields::class)->weeklyOn(1, '1:00');

// Clean up wreck fields hourly
Schedule::command(CleanupWreckFields::class)->hourly()->withoutOverlapping();

// Delete messages once they have aged out of the seven-day retention window
Schedule::command(DeleteOldMessages::class)->hourly()->withoutOverlapping();

// Permanently delete destroyed planets/moons flagged for at least 24 hours (official 3:00 cycle)
Schedule::command(CleanupDestroyedPlanets::class)->dailyAt('03:00')->withoutOverlapping();

// Process Dark Matter regeneration every 5 minutes
Schedule::command(DarkMatterRegenerateCommand::class)->everyFiveMinutes()->withoutOverlapping();

// Computer controlled empires take their turn (each bot is only due every few minutes)
Schedule::command(RunBots::class)->everyMinute()->withoutOverlapping();

// Armada Salvage Auction: settle due auctions, final call, open the daily auction
Schedule::command(AuctionTick::class)->everyMinute()->withoutOverlapping(5);

// Weekly Discord universe digest (top commanders, biggest battles, auction summary)
Schedule::command(SendWeeklyDiscordDigest::class)->weeklyOn(1, '09:00')->withoutOverlapping();

// Record a scheduler heartbeat every minute so the Admin Dashboard can verify scheduler health
Schedule::call(function (): void {
    resolve(SettingsService::class)->set('scheduler_last_heartbeat_at', (int)Date::now()->timestamp);
})->name('scheduler-heartbeat')->everyMinute();
