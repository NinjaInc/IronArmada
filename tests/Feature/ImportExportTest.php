<?php

namespace Tests\Feature;

use OGame\Models\ImportExportOffer;
use OGame\Models\Resources;
use OGame\Services\ImportExportService;
use Tests\IsolatedAccountTestCase;

class ImportExportTest extends IsolatedAccountTestCase
{
    public function testImportExportPageLoadsAndMerchantOverviewLinksToIt(): void
    {
        $merchantResp = $this->get('/merchant');
        $merchantResp->assertStatus(200);
        $merchantResp->assertSee('/merchant/import-export', false);

        $response = $this->get('/merchant/import-export');
        $response->assertStatus(200);
        $response->assertSee('Import / Export');
    }

    public function testPurchaseRerollAndClaimDailyContainer(): void
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $user = $player->getUser();

        // Give plenty of resources and Dark Matter for purchase + rerolls.
        $this->planetAddResources(new Resources(500000, 500000, 500000, 0));
        $user->dark_matter = 10000;
        $user->save();

        $service = app(ImportExportService::class);
        $offer = $service->getTodayOffer($user);
        $cost = $offer->cost_units;

        // Underpaying is rejected.
        $this->postJson('/merchant/import-export/purchase', [
            'metal' => 100,
            'crystal' => 0,
            'deuterium' => 0,
        ])->assertStatus(422);

        // Paying with Crystal (1.5x) + Deuterium (3x) succeeds.
        $deutNeeded = (int)ceil($cost / 3);
        $purchaseResp = $this->postJson('/merchant/import-export/purchase', [
            'metal' => 0,
            'crystal' => 0,
            'deuterium' => $deutNeeded,
        ]);
        $purchaseResp->assertStatus(200);
        $purchaseResp->assertJsonPath('status', 'success');
        $purchaseResp->assertJsonPath('offer_status', ImportExportOffer::STATUS_PURCHASED);
        $purchaseResp->assertJsonPath('next_reroll_cost', 500);

        // Purchasing a second time on the same day is blocked.
        $this->postJson('/merchant/import-export/purchase', [
            'metal' => $cost,
            'crystal' => 0,
            'deuterium' => 0,
        ])->assertStatus(422);

        // Re-roll #1 costs 500 DM, re-roll #2 costs 1,500 DM, re-roll #3 is blocked.
        $reroll1 = $this->postJson('/merchant/import-export/reroll');
        $reroll1->assertStatus(200);
        $reroll1->assertJsonPath('rerolls', 1);
        $reroll1->assertJsonPath('next_reroll_cost', 1500);

        $reroll2 = $this->postJson('/merchant/import-export/reroll');
        $reroll2->assertStatus(200);
        $reroll2->assertJsonPath('rerolls', 2);
        $reroll2->assertJsonPath('next_reroll_cost', null);

        $this->postJson('/merchant/import-export/reroll')->assertStatus(422);

        $user->refresh();
        $this->assertEquals(8000, $user->dark_matter);

        // Claim delivers the reward and marks offer as claimed.
        $claimResp = $this->postJson('/merchant/import-export/claim');
        $claimResp->assertStatus(200);
        $claimResp->assertJsonPath('offer_status', ImportExportOffer::STATUS_CLAIMED);

        // Double-claim is blocked.
        $this->postJson('/merchant/import-export/claim')->assertStatus(422);
    }
}
