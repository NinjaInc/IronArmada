<?php

namespace Tests\Feature;

use OGame\Factories\GameMessageFactory;
use OGame\Models\Alliance;
use OGame\Models\AllianceMember;
use OGame\Models\BuddyRequest;
use OGame\Models\EspionageReport;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\MessageService;
use Tests\IsolatedAccountTestCase;

class QolCleanupTest extends IsolatedAccountTestCase
{
    public function testTechtreeRapidfireLinksUseRealAjaxRoute(): void
    {
        // Cruiser (id 206) has rapidfire against Light Fighter, Espionage Probe, Solar Satellite, Rocket Launcher.
        $response = $this->get('/ajax/techtree?tab=2&object_id=206');

        $response->assertStatus(200);
        $response->assertDontSee('#TODO_page=ajax', false);
        $response->assertSee('/ajax/techtree?tab=2&amp;object_id=', false);
    }

    public function testBuddyListDisplaysRealAllianceTag(): void
    {
        $buddyUser = User::factory()->create(['username' => 'AlliedBuddyCmdr']);
        $alliance = Alliance::create([
            'alliance_tag' => 'IRON',
            'alliance_name' => 'Iron Vanguard',
            'founder_user_id' => $buddyUser->id,
        ]);
        AllianceMember::create([
            'alliance_id' => $alliance->id,
            'user_id' => $buddyUser->id,
            'joined_at' => now(),
        ]);
        User::where('id', $buddyUser->id)->update(['alliance_id' => $alliance->id]);

        BuddyRequest::create([
            'sender_user_id' => $this->currentUserId,
            'receiver_user_id' => $buddyUser->id,
            'status' => BuddyRequest::STATUS_ACCEPTED,
        ]);

        $response = $this->get('/buddies');

        $response->assertStatus(200);
        $response->assertSee('AlliedBuddyCmdr');
        $response->assertSee('[IRON]');
        $response->assertSee('/alliance/info/' . $alliance->id, false);
    }

    public function testEspionageReportRendersDynamicTargetPlayerStatus(): void
    {
        $vacationUser = User::factory()->create([
            'username' => 'VacTargetCmdr',
            'vacation_mode' => true,
            'vacation_mode_activated_at' => now()->subDay(),
            'vacation_mode_until' => now()->addDay(),
        ]);

        Planet::where('galaxy', 1)->where('system', 50)->where('planet', 6)->delete();
        $planet = new Planet();
        $planet->user_id = $vacationUser->id;
        $planet->name = 'Vacation World';
        $planet->galaxy = 1;
        $planet->system = 50;
        $planet->planet = 6;
        $planet->planet_type = 1;
        $planet->diameter = 12800;
        $planet->field_current = 0;
        $planet->field_max = 163;
        $planet->temp_min = 0;
        $planet->temp_max = 40;
        $planet->time_last_update = time();
        $planet->metal = 1000;
        $planet->crystal = 500;
        $planet->deuterium = 200;
        $planet->destroyed = 0;
        $planet->save();

        $report = new EspionageReport();
        $report->planet_galaxy = 1;
        $report->planet_system = 50;
        $report->planet_position = 6;
        $report->planet_type = 1;
        $report->planet_user_id = $vacationUser->id;
        $report->player_info = ['player_name' => $vacationUser->username];
        $report->resources = ['metal' => 1000, 'crystal' => 500, 'deuterium' => 200, 'energy' => 100];
        $report->save();

        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $messageService = app(MessageService::class);
        $msg = $messageService->sendEspionageReportMessageToPlayer($player, $report->id);

        $espionageMessage = GameMessageFactory::createGameMessage($msg);
        $body = $espionageMessage->getBody();
        $this->assertStringContainsString('status_abbr_vacation', $body);
        $this->assertStringContainsString('VacTargetCmdr', $body);
        $this->assertStringContainsString('/simulator?espionage_report=' . $report->id, $body);

        $fullResponse = $this->get('/ajax/messages/' . $msg->id);
        $fullResponse->assertStatus(200);
        $fullResponse->assertSee('status_abbr_vacation', false);
        $fullResponse->assertSee('/simulator?espionage_report=' . $report->id, false);
    }
}
