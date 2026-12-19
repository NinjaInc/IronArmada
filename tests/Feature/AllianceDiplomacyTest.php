<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use OGame\Models\AllianceMember;
use OGame\Models\AllianceRelation;
use OGame\Models\AllianceWar;
use OGame\Models\User;
use OGame\Services\AllianceDiplomacyService;
use OGame\Services\AllianceService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

class AllianceDiplomacyTest extends IsolatedAccountTestCase
{
    public function testProposeAcceptDissolvePactAndPermissionGate(): void
    {
        $allianceService = resolve(AllianceService::class);
        $founderA = User::findOrFail($this->currentUserId);
        $allianceA = $allianceService->createAlliance($founderA->id, 'IRON', 'Iron Armada');

        $founderB = $this->createForeignUser();
        $allianceB = $allianceService->createAlliance($founderB->id, 'NOVA', 'Nova Syndicate');

        // Add a non-privileged member to Alliance A.
        $memberUser = $this->createForeignUser();
        $memberUser->alliance_id = $allianceA->id;
        $memberUser->save();
        AllianceMember::create([
            'alliance_id' => $allianceA->id,
            'user_id' => $memberUser->id,
            'rank_id' => null,
            'joined_at' => Date::now(),
        ]);

        // Non-privileged member cannot propose pacts or declare war.
        $this->switchActingUser($memberUser);
        $this->postJson(route('alliance.diplomacy.propose'), [
            'target_alliance_id' => $allianceB->id,
            'type' => AllianceRelation::TYPE_NAP,
        ])->assertStatus(422);

        $this->postJson(route('alliance.diplomacy.declare_war'), [
            'target_alliance_id' => $allianceB->id,
        ])->assertStatus(422);

        // Founder A proposes a NAP to Alliance B.
        $this->switchActingUser($founderA);
        $proposeResp = $this->postJson(route('alliance.diplomacy.propose'), [
            'target_alliance_id' => $allianceB->id,
            'type' => AllianceRelation::TYPE_NAP,
            'note' => 'Peaceful sector sharing',
        ]);
        $proposeResp->assertStatus(200);
        $proposeResp->assertJson(['status' => 'success']);
        $relationId = (int)$proposeResp->json('relation_id');
        $this->assertGreaterThan(0, $relationId);

        $relation = AllianceRelation::findOrFail($relationId);
        $this->assertSame(AllianceRelation::TYPE_NAP, $relation->type);
        $this->assertSame(AllianceRelation::STATUS_PENDING, $relation->status);

        // Founder B accepts the proposal.
        $this->switchActingUser($founderB);
        $this->postJson(route('alliance.diplomacy.accept'), [
            'relation_id' => $relationId,
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $relation->refresh();
        $this->assertSame(AllianceRelation::STATUS_ACTIVE, $relation->status);
        $this->assertNotNull($relation->started_at);

        // Public alliance info page displays the active pact.
        $this->get(route('alliance.info', ['alliance_id' => $allianceA->id]))
            ->assertStatus(200)
            ->assertSee('[NOVA]')
            ->assertSee(__('t_ingame.diplomacy.info_active_pacts'));

        // Founder A dissolves the active pact.
        $this->switchActingUser($founderA);
        $this->postJson(route('alliance.diplomacy.dissolve'), [
            'relation_id' => $relationId,
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertNull(AllianceRelation::find($relationId));
    }

    public function testDeclareWarDissolvesPactRecordsBattlesAndEndsViaMutualPeace(): void
    {
        Http::fake(['*' => Http::response('', 204)]);
        app(SettingsService::class)->set('discord_webhook_url', 'https://discord.com/api/webhooks/123456/wartoken');

        $allianceService = resolve(AllianceService::class);
        $diplomacyService = resolve(AllianceDiplomacyService::class);

        $founderA = User::findOrFail($this->currentUserId);
        $allianceA = $allianceService->createAlliance($founderA->id, 'IRON', 'Iron Armada');

        $founderB = $this->createForeignUser();
        $allianceB = $allianceService->createAlliance($founderB->id, 'VEX', 'Vex Dominion');

        // Start with an active Military Alliance pact.
        $pact = $diplomacyService->proposePact($allianceA->id, $founderA->id, $allianceB->id, AllianceRelation::TYPE_ALLIED, 'Old pact');
        $diplomacyService->acceptPact($allianceB->id, $founderB->id, $pact->id);
        $this->assertSame(AllianceRelation::STATUS_ACTIVE, $pact->fresh()?->status);

        // Founder A declares war on Alliance B.
        $warResp = $this->postJson(route('alliance.diplomacy.declare_war'), [
            'target_alliance_id' => $allianceB->id,
            'reason' => 'Border dispute in Galaxy 1',
        ]);
        $warResp->assertStatus(200);
        $warResp->assertJson(['status' => 'success']);
        $warId = (int)$warResp->json('war_id');

        // Old pact is replaced by an active war relation and war ledger.
        $this->assertNull(AllianceRelation::find($pact->id));
        $this->assertTrue($diplomacyService->areAlliancesAtWar($allianceA->id, $allianceB->id));

        $war = AllianceWar::findOrFail($warId);
        $this->assertSame(AllianceWar::STATUS_ACTIVE, $war->status);
        $this->assertSame('Border dispute in Galaxy 1', $war->reason);

        // Discord war declaration announcement was posted.
        Http::assertSent(static function ($request): bool {
            return str_contains((string)$request['content'], 'Alliance War Declared')
                && str_contains((string)$request['content'], '[IRON]')
                && str_contains((string)$request['content'], '[VEX]');
        });

        // Dissolving a war relation directly is rejected (must use Peace or Surrender).
        $warRelation = AllianceRelation::where('pair_key', AllianceRelation::pairKey($allianceA->id, $allianceB->id))->firstOrFail();
        $this->postJson(route('alliance.diplomacy.dissolve'), [
            'relation_id' => $warRelation->id,
        ])->assertStatus(422);

        // Record two battles from opposing perspectives.
        $recorded1 = $diplomacyService->recordBattleBetweenPlayers($founderA->id, $founderB->id, 50000, 200000, 35000);
        $recorded2 = $diplomacyService->recordBattleBetweenPlayers($founderB->id, $founderA->id, 80000, 120000, 15000);
        $this->assertTrue($recorded1);
        $this->assertTrue($recorded2);

        $war->refresh();
        $this->assertSame(280000, $war->attacker_destruction);
        $this->assertSame(170000, $war->defender_destruction);
        $this->assertSame(35000, $war->attacker_loot);
        $this->assertSame(15000, $war->defender_loot);
        $this->assertSame(2, $war->battles_count);

        // Diplomacy tab, /wars scoreboard, and public alliance info all render the active war.
        $tabResp = $this->get(route('alliance.ajax.diplomacy'));
        $tabResp->assertStatus(200);
        $tabHtml = (string)($tabResp->json('content')['alliance/alliance_diplomacy'] ?? '');
        $this->assertStringContainsString('[VEX]', $tabHtml);
        $this->assertStringContainsString('280,000', $tabHtml);

        $this->get(route('wars.index'))
            ->assertStatus(200)
            ->assertSee('[IRON]')
            ->assertSee('[VEX]')
            ->assertSee('280,000');

        $this->get(route('alliance.info', ['alliance_id' => $allianceA->id]))
            ->assertStatus(200)
            ->assertSee('[VEX]')
            ->assertSee(__('t_ingame.diplomacy.info_active_wars'));

        // Step 1 of mutual peace: Founder A proposes peace.
        $this->postJson(route('alliance.diplomacy.peace'), [
            'war_id' => $warId,
        ])->assertStatus(200)->assertJson(['status' => 'success', 'war_status' => AllianceWar::STATUS_ACTIVE]);

        // Duplicate peace proposal by the same side is rejected.
        $this->postJson(route('alliance.diplomacy.peace'), [
            'war_id' => $warId,
        ])->assertStatus(422);

        // Step 2 of mutual peace: Founder B accepts peace → war concludes with A as victor.
        $this->switchActingUser($founderB);
        $this->postJson(route('alliance.diplomacy.peace'), [
            'war_id' => $warId,
        ])->assertStatus(200)->assertJson(['status' => 'success', 'war_status' => AllianceWar::STATUS_ENDED]);

        $war->refresh();
        $this->assertSame(AllianceWar::STATUS_ENDED, $war->status);
        $this->assertSame(AllianceWar::END_MUTUAL_PEACE, $war->end_reason);
        $this->assertSame($allianceA->id, $war->winner_alliance_id);
        $this->assertFalse($diplomacyService->areAlliancesAtWar($allianceA->id, $allianceB->id));

        Http::assertSent(static function ($request): bool {
            return str_contains((string)$request['content'], 'Peace Treaty Signed');
        });
    }

    public function testSurrenderEndsWarWithOpponentAsWinner(): void
    {
        Http::fake(['*' => Http::response('', 204)]);
        app(SettingsService::class)->set('discord_webhook_url', 'https://discord.com/api/webhooks/123456/surrendertoken');

        $allianceService = resolve(AllianceService::class);
        $diplomacyService = resolve(AllianceDiplomacyService::class);

        $founderA = User::findOrFail($this->currentUserId);
        $allianceA = $allianceService->createAlliance($founderA->id, 'IRON', 'Iron Armada');

        $founderB = $this->createForeignUser();
        $allianceB = $allianceService->createAlliance($founderB->id, 'KRAKEN', 'Kraken Pact');

        $war = $diplomacyService->declareWar($allianceA->id, $founderA->id, $allianceB->id, null);

        $this->postJson(route('alliance.diplomacy.surrender'), [
            'war_id' => $war->id,
        ])->assertStatus(200)->assertJson(['status' => 'success', 'war_status' => AllianceWar::STATUS_ENDED]);

        $war->refresh();
        $this->assertSame(AllianceWar::STATUS_ENDED, $war->status);
        $this->assertSame(AllianceWar::END_SURRENDER, $war->end_reason);
        $this->assertSame($allianceB->id, $war->winner_alliance_id);
        $this->assertFalse($diplomacyService->areAlliancesAtWar($allianceA->id, $allianceB->id));

        Http::assertSent(static function ($request): bool {
            return str_contains((string)$request['content'], 'Surrender')
                && str_contains((string)$request['content'], '[KRAKEN]');
        });
    }

    private function createForeignUser(): User
    {
        $planet = $this->createForeignPlanet();
        $player = $planet->getPlayer();
        $this->assertNotNull($player);

        return $player->getUser();
    }

    private function switchActingUser(User $user): void
    {
        app()->forgetInstance(PlayerService::class);
        $this->actingAs($user);
    }
}
