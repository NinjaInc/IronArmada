<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Date;
use Lang;
use OGame\Enums\CharacterClass;
use OGame\Factories\GameMessageFactory;
use OGame\GameMessages\Abstracts\ExpeditionGameMessage;
use OGame\Models\Alliance;
use OGame\Models\AllianceSharedIntel;
use OGame\Models\BattleReport;
use OGame\Models\EspionageReport;
use OGame\Models\Message;
use OGame\Models\Resources;
use OGame\Services\DebrisFieldService;
use OGame\Services\MessageService;
use Tests\MoonTestCase;

/**
 * Test AJAX calls to make sure they work as expected.
 */
class MessagesTest extends MoonTestCase
{
    /**
     * Verify that a new message has been received (as part of account registration).
     */
    public function testRegistrationMessageReceived(): void
    {
        $this->assertMessageReceivedAndContains('universe', '', [
            'Welcome to Iron Armada!',
            'msg_new',
            'Commander ' . $this->currentUsername . ', your homeworld is yours.',
        ]);
    }

    /**
     * Test all GameMessage classes to make sure they can be instantiated and the subject and body return a non-empty string.
     */
    public function testGameMessages(): void
    {
        $gameMessages = GameMessageFactory::getAllGameMessages();
        foreach ($gameMessages as $gameMessage) {
            // Skip:
            // - espionage_report as it requires special handling and is tested separately by testEspionageReport().
            // - battle_report as it requires special handling and is tested separately by testBattleReport().
            // - expedition game messages as they require special handling and are tested separately by testExpeditionGameMessageTranslationVariations().
            if ($gameMessage->getKey() === 'espionage_report' || $gameMessage->getKey() === 'battle_report' || $gameMessage instanceof ExpeditionGameMessage) {
                continue;
            }

            // Get required params and fill in random values.
            $params = $gameMessage->getParams();
            $filledParams = [];
            foreach ($params as $param) {
                $filledParams[$param] = 'test';
            }

            // Check if message raw translation for subject AND body combined contains all the required params.
            foreach ($params as $param) {
                $this->assertStringContainsString(':' . $param, __('t_messages.' . $gameMessage->getKey() . '.subject') . '--' . __('t_messages.' . $gameMessage->getKey() . '.body'), 'Lang body does not contain :' . $param . ' for ' . get_class($gameMessage));
            }

            // Create empty Message object to pass to getSubject and getBody methods.
            $message = new Message();
            $message->params = $filledParams;

            // Check that the message has a valid subject and body defined.
            $this->assertNotEmpty($gameMessage->getSubject(), 'Subject is empty for ' . get_class($gameMessage));
            $this->assertNotEmpty($gameMessage->getBody(), 'Body is empty for ' . get_class($gameMessage));

            // Also assert that it does not contains "t_messages" string as this indicates the translation is missing.
            $this->assertStringNotContainsString('t_messages', $gameMessage->getSubject(), 'Subject contains t_messages for ' . get_class($gameMessage));
            $this->assertStringNotContainsString('t_messages', $gameMessage->getBody(), 'Body contains t_messages for ' . get_class($gameMessage));
        }
    }

    /**
     * Test that player ID message placeholders are replaced correctly.
     */
    public function testMessagePlaceholdersPlayerIds(): void
    {
        // Create message model with planet and moon placeholders
        $messageModel = new Message();
        $messageModel->key = 'welcome_message';
        $messageModel->params = [
            'player' => '[player]' . $this->currentUserId . '[/player]',
        ];

        // Create game message instance
        $gameMessage = GameMessageFactory::createGameMessage($messageModel);

        // Get the body of the message which should trigger placeholder replacement
        $body = $gameMessage->getBody();

        // Assert that the player name placeholder was replaced correctly
        $this->assertStringContainsString($this->currentUsername, $body, 'Player name not found in message body');

        // Assert that the original placeholder tags are not present in the final message
        $this->assertStringNotContainsString('[player]', $body, 'Player tag still present in message body');
        $this->assertStringNotContainsString('[/player]', $body, 'Player closing tag still present in message body');
    }

    /**
     * Test that planet and moon ID placeholders are replaced correctly.
     */
    public function testMessagePlaceholdersPlanetIds(): void
    {
        // Create message model with planet and moon placeholders
        $messageModel = new Message();
        $messageModel->key = 'return_of_fleet';
        $messageModel->params = [
            'from' => '[planet]' . $this->planetService->getPlanetId() . '[/planet]',
            'to' => '[planet]' . $this->moonService->getPlanetId() . '[/planet]'
        ];

        // Create game message instance
        $gameMessage = GameMessageFactory::createGameMessage($messageModel);

        // Get the body of the message which should trigger placeholder replacement
        $body = $gameMessage->getBody();

        // Assert that the planet placeholder was replaced correctly
        $this->assertStringContainsString($this->planetService->getPlanetName(), $body, 'Planet name not found in message body');
        $this->assertStringContainsString($this->planetService->getPlanetCoordinates()->asString(), $body, 'Planet coordinates not found in message body');

        // Assert that the moon placeholder was replaced correctly
        $this->assertStringContainsString($this->moonService->getPlanetName(), $body, 'Moon name not found in message body');
        $this->assertStringContainsString($this->moonService->getPlanetCoordinates()->asString(), $body, 'Moon coordinates not found in message body');

        // Assert that the planet has the correct planet icon (now an img element with planet image)
        $this->assertStringContainsString('img/planets/medium/', $body, 'Planet icon not found in message body');

        // Assert that the moon has the correct moon icon
        $this->assertStringContainsString('planetIcon moon', $body, 'Moon icon not found in message body');

        // Assert that the original placeholder tags are not present in the final message
        $this->assertStringNotContainsString('[planet]', $body, 'Planet tag still present in message body');
        $this->assertStringNotContainsString('[/planet]', $body, 'Planet closing tag still present in message body');
    }

    /**
     * Test that debris field and coordinates placeholders are replaced correctly at current player coordinates.
     */
    public function testMessagePlaceholdersDebrisFieldCoordinates(): void
    {
        // Create debris field at current player's planet coordinates
        $debrisField = resolve(DebrisFieldService::class);
        $debrisField->loadOrCreateForCoordinates($this->planetService->getPlanetCoordinates());
        $debrisField->appendResources(new Resources(5000, 4000, 3000, 0));
        $debrisField->save();

        // Create message model with debris field placeholder
        $messageModel = new Message();
        $messageModel->key = 'debris_field_harvest';
        $messageModel->params = [
            'to' => '[debrisfield]' . $this->planetService->getPlanetCoordinates()->asString() . '[/debrisfield]',
            'coordinates' => $this->planetService->getPlanetCoordinates()->asString(),
            'ship_name' => 'Recycler',
            'ship_amount' => '5',
            'storage_capacity' => '25000',
            'metal' => '5000',
            'crystal' => '4000',
            'deuterium' => '3000',
            'harvested_metal' => '5000',
            'harvested_crystal' => '4000',
            'harvested_deuterium' => '3000'
        ];

        // Create game message instance
        $gameMessage = GameMessageFactory::createGameMessage($messageModel);

        // Get the body of the message which should trigger placeholder replacement
        $body = $gameMessage->getBody();

        // Assert that the coordinates are present in the message
        $this->assertStringContainsString($this->planetService->getPlanetCoordinates()->asString(), $body, 'Coordinates not found in message body');

        // Assert that the debris field has the correct debris field icon
        $this->assertStringContainsString('planetIcon tf', $body, 'Debris field icon not found in message body');

        // Assert that the debris field resources are present
        $this->assertStringContainsString('5,000 Metal', $body, 'Metal amount not found in message body');
        $this->assertStringContainsString('4,000 Crystal', $body, 'Crystal amount not found in message body');
        $this->assertStringContainsString('3,000 Deuterium', $body, 'Deuterium amount not found in message body');

        // Assert that the original placeholder tags are not present in the final message
        $this->assertStringNotContainsString('[debrisfield]', $body, 'Debris field tag still present in message body');
        $this->assertStringNotContainsString('[/debrisfield]', $body, 'Debris field closing tag still present in message body');
    }

    /**
     * Test EspionageReport to make sure they can be instantiated and the subject and body return a non-empty string.
     */
    public function testEspionageReport(): void
    {
        $messageService = resolve(MessageService::class);

        // Create a new espionage report record in the db and set the espionage_report_id to its ID.
        $espionageReportId = $this->createEspionageReport();
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $messageModel = $messageService->sendEspionageReportMessageToPlayer($player, $espionageReportId);
        $espionageMessage = GameMessageFactory::createGameMessage($messageModel);

        // Try to open the espionage report message via full screen AJAX request.
        $response = $this->get('/ajax/messages/' . $espionageMessage->getId());

        // Check that the response is successful and it contains the espionage report message.
        $response->assertStatus(200);
        $response->assertSee('Espionage report');
        $response->assertSee('Chance of counter-espionage');
        $response->assertSee('1,000'); // 1000 metal
        $response->assertSee('500'); // 500 crystal
        $response->assertSee('debris field'); // debris field
        $response->assertSee('5,000'); // debris field 5,000 metal
    }

    /**
     * Test BattleReport to make sure they can be instantiated and the subject and body return a non-empty string.
     */
    public function testBattleReport(): void
    {
        $messageService = resolve(MessageService::class);

        // Create a new espionage report record in the db and set the battle_report_id to its ID.
        $battleReportId = $this->createBattleReport();
        $player = $this->planetService->getPlayer();
        if ($player === null) {
            $this->fail('Player not found.');
        }
        $messageModel = $messageService->sendBattleReportMessageToPlayer($player, $battleReportId);
        $battleReport = GameMessageFactory::createGameMessage($messageModel);

        // Try to open the espionage report message via full screen AJAX request.
        $response = $this->get('/ajax/messages/' . $battleReport->getId());

        // Check that the response is successful and it contains the espionage report message.
        $response->assertStatus(200);
        $response->assertSee('Combat Report');

        // TODO: add more assertions here to check the content of the battle report.
    }

    /**
     * Test that all ExpeditionGameMessage implementations have their translation variations properly defined.
     */
    public function testExpeditionGameMessageTranslationVariations(): void
    {
        // Get all ExpeditionGameMessage implementations from the GameMessageFactory
        $gameMessages = GameMessageFactory::getAllGameMessages();
        $expeditionMessages = [];

        foreach ($gameMessages as $key => $gameMessage) {
            if ($gameMessage instanceof ExpeditionGameMessage) {
                $expeditionMessages[$key] = $gameMessage;
            }
        }

        // Assert that we found expedition messages
        $this->assertNotEmpty($expeditionMessages, 'No ExpeditionGameMessage implementations found');

        // Test each expedition message
        foreach ($expeditionMessages as $key => $expeditionMessage) {
            $baseKey = $expeditionMessage->getBaseKey();
            $numberOfVariations = $expeditionMessage->getNumberOfVariations();

            // Check that the base translation key exists
            $this->assertTrue(
                Lang::has('t_messages.' . $baseKey),
                "Base translation key 't_messages.{$baseKey}' does not exist for {$key}"
            );

            // Check that the subject translation exists
            $this->assertTrue(
                Lang::has('t_messages.' . $baseKey . '.subject'),
                "Subject translation key 't_messages.{$baseKey}.subject' does not exist for {$key}"
            );

            // Check that each variation exists
            for ($i = 1; $i <= $numberOfVariations; $i++) {
                $variationKey = 't_messages.' . $baseKey . '.body.' . $i;
                $this->assertTrue(
                    Lang::has($variationKey),
                    "Translation variation key '{$variationKey}' does not exist for {$key} (variation {$i} of {$numberOfVariations})"
                );

                // Also check that the translation is not empty
                $translation = __($variationKey);
                $this->assertNotEmpty(
                    $translation,
                    "Translation for '{$variationKey}' is empty for {$key}"
                );
            }

            // Check that there are no extra variations beyond what's declared
            $extraVariationKey = 't_messages.' . $baseKey . '.body.' . ($numberOfVariations + 1);
            $this->assertFalse(
                Lang::has($extraVariationKey),
                "Extra translation variation '{$extraVariationKey}' exists but is not declared in {$key} (should only have {$numberOfVariations} variations)"
            );
        }
    }

    /**
     * Test that for every ExpeditionGameMessage that defines find-variant tiers, the tier id
     * lists combined cover exactly the ids 1..numberOfVariations, with no gaps, duplicates or
     * out-of-range entries.
     */
    public function testExpeditionGameMessageVariantTierIdLists(): void
    {
        $gameMessages = GameMessageFactory::getAllGameMessages();
        $checkedMessages = 0;

        foreach ($gameMessages as $key => $gameMessage) {
            if (!$gameMessage instanceof ExpeditionGameMessage) {
                continue;
            }

            $tiers = $gameMessage->getVariationIdsByTier();
            $allIds = array_merge($tiers['normal'], $tiers['rare'], $tiers['exceptional']);

            // Messages without tiers configured fall back to the full variation range; skip them.
            if ($allIds === []) {
                continue;
            }

            $checkedMessages++;
            $numberOfVariations = $gameMessage->getNumberOfVariations();
            sort($allIds);
            $this->assertSame(
                range(1, $numberOfVariations),
                $allIds,
                "Tier id lists of {$key} combined must cover exactly the ids 1..{$numberOfVariations} with no gaps, duplicates or out-of-range entries"
            );
        }

        // Resources, ships and dark matter gain messages all define tiers.
        $this->assertGreaterThanOrEqual(3, $checkedMessages, 'Expected at least three expedition messages with variant tiers');
    }

    /**
     * Create a new battle report record in the database.
     *
     * @return int The ID of the newly created battle report.
     */
    private function createBattleReport(): int
    {
        // Get a random planet to create the battle report for.
        $foreignPlanet = $this->createForeignPlanet();

        $foreignPlayer = $foreignPlanet->getPlayer();
        if ($foreignPlayer === null) {
            $this->fail('Foreign player not found.');
        }

        $battleReport = new BattleReport();
        $battleReport->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $battleReport->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $battleReport->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $battleReport->planet_user_id = $foreignPlayer->getId();
        $battleReport->attacker = [
            'player_id' => $this->currentUserId,
            'resource_loss' => 20000,
            'units' => [],
            'weapon_technology' => 0,
            'shielding_technology' => 0,
            'armor_technology' => 0,
        ];
        $battleReport->defender = [
            'player_id' => $foreignPlayer->getId(),
            'resource_loss' => 10000,
            'units' => [],
            'weapon_technology' => 0,
            'shielding_technology' => 0,
            'armor_technology' => 0,
        ];
        $battleReport->rounds = [];
        $battleReport->loot = ['percentage' => 50, 'metal' => 1000, 'crystal' => 500, 'deuterium' => 100];
        $battleReport->debris = ['metal' => 1000, 'crystal' => 500];
        $battleReport->repaired_defenses = [];

        $battleReport->save();

        return $battleReport->id;
    }

    /**
     * Create a new espionage report record in the database.
     *
     * @return int The ID of the newly created espionage report.
     */
    private function createEspionageReport(): int
    {
        // Get a random planet to create the espionage report for.
        $foreignPlanet = $this->createForeignPlanet();

        $foreignPlayer = $foreignPlanet->getPlayer();
        if ($foreignPlayer === null) {
            $this->fail('Foreign player not found.');
        }

        $espionageReport = new EspionageReport();
        $espionageReport->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $espionageReport->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $espionageReport->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $espionageReport->planet_user_id = $foreignPlayer->getId();
        $espionageReport->resources = ['metal' => 1000, 'crystal' => 500, 'deuterium' => 100, 'energy' => 1000];
        $espionageReport->debris = ['metal' => 5000, 'crystal' => 2000, 'deuterium' => 0, 'energy' => 0];
        $espionageReport->buildings = ['metal_mine' => 10, 'crystal_mine' => 10, 'deuterium_synthesizer' => 10];
        $espionageReport->research = ['energy_technology' => 10, 'laser_technology' => 10, 'ion_technology' => 10];
        $espionageReport->ships = ['light_fighter' => 10, 'heavy_fighter' => 10, 'cruiser' => 10];
        $espionageReport->defense = ['rocket_launcher' => 10, 'light_laser' => 10, 'heavy_laser' => 10];
        $espionageReport->player_info = ['player_name' => 'Test Player', 'player_status' => 'inactive'];
        $espionageReport->save();

        return $espionageReport->id;
    }

    /**
     * Test BattleReport with deleted players.
     */
    public function testBattleReportWithDeletedPlayers(): void
    {
        // Get a random planet to create the battle report for.
        $foreignPlanet = $this->createForeignPlanet();

        // Create battle report with deleted players
        $battleReport = new BattleReport();
        $battleReport->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $battleReport->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $battleReport->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $battleReport->planet_user_id = null; // Simulate deleted defender
        $battleReport->attacker = [
            'player_id' => 99999999, // Non-existent player ID
            'resource_loss' => 20000,
            'units' => [],
            'weapon_technology' => 0,
            'shielding_technology' => 0,
            'armor_technology' => 0,
        ];

        // Create message with this battle report
        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = 'battle_report';
        $message->battle_report_id = $battleReport->id;
        $message->save();

        // Assert the message shows "Unknown" for both players
        $response = $this->get('/ajax/messages/' . $message->id);
        $response->assertSee('Unknown');
    }

    /**
     * Espionage report summary computes real loot (50% default, 75% Discoverer), exact cargo counts,
     * real fleet & defense values (or '?' when unscanned), target class, and working raid links.
     */
    public function testEspionageReportSummaryComputesRealLootCargosAndUnitValues(): void
    {
        $messageService = resolve(MessageService::class);
        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $viewer = $this->planetService->getPlayer();
        if ($foreignPlayer === null || $viewer === null) {
            $this->fail('Player not found.');
        }

        // Assign a class to the target player so we can verify class display.
        $foreignUser = $foreignPlayer->getUser();
        $foreignUser->character_class = CharacterClass::GENERAL->value;
        $foreignUser->save();

        // Create espionage report with 200,000 lootable resources + 5,000 energy (energy must not count).
        // 10 light_fighter = 40,000 value; 10 rocket_launcher = 20,000 value.
        $report = new EspionageReport();
        $report->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $report->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $report->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $report->planet_type = 1;
        $report->planet_user_id = $foreignPlayer->getId();
        $report->resources = ['metal' => 100000, 'crystal' => 50000, 'deuterium' => 50000, 'energy' => 5000];
        $report->ships = ['light_fighter' => 10];
        $report->defense = ['rocket_launcher' => 10];
        $report->player_info = ['player_name' => 'Target', 'player_status' => 'active'];
        $report->counter_espionage_chance = 12;
        $report->save();

        $messageModel = $messageService->sendEspionageReportMessageToPlayer($viewer, $report->id);
        $espionageMessage = GameMessageFactory::createGameMessage($messageModel);
        $body = $espionageMessage->getBody();

        // Standard 50% loot: 100,000 total -> 20 small cargos (5k) or 4 large cargos (25k).
        $this->assertStringContainsString('General', $body);
        $this->assertStringContainsString('Loot: 50%', $body);
        $this->assertStringContainsString('Loot: 100,000', $body);
        $this->assertStringContainsString('S.Cargo: 20', $body);
        $this->assertStringContainsString('L.Cargo: 4', $body);
        $this->assertStringContainsString('am202=20', $body);
        $this->assertStringContainsString('am203=4', $body);
        $this->assertStringContainsString('Fleets: 40,000', $body);
        $this->assertStringContainsString('Defense: 20,000', $body);
        $this->assertStringNotContainsString('#TODO', $body);
        $this->assertStringNotContainsString('352,927', $body);

        // Full report uses actual target coordinates in the re-espionage button.
        $fullBody = $espionageMessage->getBodyFull();
        $expectedCoords = sprintf(
            'sendShipsWithPopup(6,%d,%d,%d,%d,0)',
            $report->planet_galaxy,
            $report->planet_system,
            $report->planet_position,
            $report->planet_type
        );
        $this->assertStringContainsString($expectedCoords, $fullBody);

        // Discoverer viewer gets 75% loot -> 150,000 loot -> 30 small cargos / 6 large cargos.
        $viewerUser = $viewer->getUser();
        $viewerUser->character_class = CharacterClass::DISCOVERER->value;
        $viewerUser->save();

        $discovererReport = GameMessageFactory::createGameMessage($messageModel);
        $discovererBody = $discovererReport->getBody();
        $this->assertStringContainsString('Loot: 75%', $discovererBody);
        $this->assertStringContainsString('Loot: 150,000', $discovererBody);
        $this->assertStringContainsString('S.Cargo: 30', $discovererBody);
        $this->assertStringContainsString('L.Cargo: 6', $discovererBody);

        // Unscanned ships & defense render '?' instead of 0.
        $partialReport = new EspionageReport();
        $partialReport->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $partialReport->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $partialReport->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $partialReport->planet_type = 1;
        $partialReport->planet_user_id = $foreignPlayer->getId();
        $partialReport->resources = ['metal' => 1000, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $partialReport->player_info = ['player_name' => 'Target', 'player_status' => 'active'];
        $partialReport->save();

        $partialMessage = GameMessageFactory::createGameMessage(
            $messageService->sendEspionageReportMessageToPlayer($viewer, $partialReport->id)
        );
        $partialBody = $partialMessage->getBody();
        $this->assertStringContainsString('Fleets: ?', $partialBody);
        $this->assertStringContainsString('Defense: ?', $partialBody);
    }

    /**
     * Opening Fleet Dispatch with am{shipId} query params pre-populates shipsToSend clamped to
     * what is actually stationed on the current planet.
     */
    public function testFleetDispatchPreselectsShipsFromQueryParams(): void
    {
        $this->moonService->addUnit('small_cargo', 20);
        $this->moonService->addUnit('large_cargo', 10);

        $response = $this->get(route('fleet.index', [
            'galaxy' => 1,
            'system' => 2,
            'position' => 3,
            'type' => 1,
            'mission' => 1,
            'am202' => 50, // exceeds 20 available -> clamped to 20
            'am203' => 4,  // within 10 available -> 4
        ]));

        $response->assertStatus(200);
        $response->assertViewHas('shipsToSend', [
            ['id' => 202, 'number' => 20],
            ['id' => 203, 'number' => 4],
        ]);
    }

    /**
     * Espionage report reflects actual planet activity (<15m, 15..60m, >60m), unread counts match
     * grouped queries, and the communication tab renders without legacy placeholder scrape HTML.
     */
    public function testEspionageActivityGroupedUnreadCountsAndCleanCommunicationTab(): void
    {
        $messageService = resolve(MessageService::class);
        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $viewer = $this->planetService->getPlayer();
        if ($foreignPlayer === null || $viewer === null) {
            $this->fail('Player not found.');
        }

        // Active within 15 minutes
        $activeReport = new EspionageReport();
        $activeReport->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $activeReport->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $activeReport->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $activeReport->planet_type = 1;
        $activeReport->planet_user_id = $foreignPlayer->getId();
        $activeReport->resources = ['metal' => 1000, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $activeReport->player_info = ['player_name' => 'Target', 'activity_minutes' => '5'];
        $activeReport->save();

        $activeMessage = GameMessageFactory::createGameMessage(
            $messageService->sendEspionageReportMessageToPlayer($viewer, $activeReport->id)
        );
        $this->assertStringContainsString('&lt;15 minutes ago.', $activeMessage->getBody());
        $this->assertStringContainsString('within the last 15 minutes', $activeMessage->getBodyFull());

        // Mid-range activity (27 minutes ago)
        $midReport = new EspionageReport();
        $midReport->planet_galaxy = $foreignPlanet->getPlanetCoordinates()->galaxy;
        $midReport->planet_system = $foreignPlanet->getPlanetCoordinates()->system;
        $midReport->planet_position = $foreignPlanet->getPlanetCoordinates()->position;
        $midReport->planet_type = 1;
        $midReport->planet_user_id = $foreignPlayer->getId();
        $midReport->resources = ['metal' => 1000, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $midReport->player_info = ['player_name' => 'Target', 'activity_minutes' => '27'];
        $midReport->save();

        $midMessage = GameMessageFactory::createGameMessage(
            $messageService->sendEspionageReportMessageToPlayer($viewer, $midReport->id)
        );
        $this->assertStringContainsString('27 minutes ago.', $midMessage->getBody());
        $this->assertStringContainsString('within the last 27 minutes', $midMessage->getBodyFull());

        // Grouped unread counts match per-tab query counts
        $tabCounts = $messageService->getUnreadMessagesCountsByTab();
        $this->assertSame($messageService->getUnreadMessagesCountForTab('fleets'), $tabCounts['fleets']);
        $subtabCounts = $messageService->getUnreadMessagesCountsBySubTab('fleets');
        $this->assertSame($messageService->getUnreadMessagesCountForSubTab('fleets', 'espionage'), $subtabCounts['espionage']);

        // Communication tab has no leftover President Hati2 / #TODO placeholders
        $commResponse = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'communication']));
        $commResponse->assertStatus(200);
        $commResponse->assertDontSee('President Hati2');
        $commResponse->assertDontSee('#TODO');
    }

    /**
     * Individual espionage report cards and full detail overlays in /messages expose
     * 1-click Raid (LC/SC), expandable Plan Waves, and Open in Intel Board shortcuts.
     */
    public function testEspionageReportCardRendersRaidWaveAndIntelShortcuts(): void
    {
        $messageService = resolve(MessageService::class);
        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $viewer = $this->planetService->getPlayer();
        if ($foreignPlayer === null || $viewer === null) {
            $this->fail('Player not found.');
        }

        $coords = $foreignPlanet->getPlanetCoordinates();
        $coordsString = $coords->asString();

        // 400,000 metal -> Standard 50% loot:
        // Wave 1 = 200,000 (8 LC / 40 SC), Wave 2 = 100,000 (4 LC / 20 SC), Wave 3 = 50,000 (2 LC / 10 SC)
        $report = new EspionageReport();
        $report->planet_galaxy = $coords->galaxy;
        $report->planet_system = $coords->system;
        $report->planet_position = $coords->position;
        $report->planet_type = 1;
        $report->planet_user_id = $foreignPlayer->getId();
        $report->resources = ['metal' => 400000, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $report->ships = [];
        $report->defense = [];
        $report->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '75'];
        $report->counter_espionage_chance = 0;
        $report->save();

        $messageModel = $messageService->sendEspionageReportMessageToPlayer($viewer, $report->id);

        $expectedRaidLcUrl = route('fleet.index', [
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => $coords->position,
            'type' => 1,
            'mission' => 1,
            'am203' => 8,
        ]);
        $expectedRaidScUrl = route('fleet.index', [
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => $coords->position,
            'type' => 1,
            'mission' => 1,
            'am202' => 40,
        ]);
        $expectedWave2LcUrl = route('fleet.index', [
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => $coords->position,
            'type' => 1,
            'mission' => 1,
            'am203' => 4,
        ]);
        $expectedWave3ScUrl = route('fleet.index', [
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => $coords->position,
            'type' => 1,
            'mission' => 1,
            'am202' => 10,
        ]);
        $expectedIntelUrl = route('intel.index', ['search' => $coordsString]);

        // 1. Espionage subtab AJAX response renders inline card shortcuts & Plan Waves disclosure
        $tabResponse = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'espionage']));
        $tabResponse->assertStatus(200);
        $tabResponse->assertSee('ia-msg-spy-bar', false);
        $tabResponse->assertSee(__('t_ingame.messages.spy_raid_lc', ['count' => 8]), false);
        $tabResponse->assertSee(__('t_ingame.messages.spy_raid_sc', ['count' => 40]), false);
        $tabResponse->assertSee($expectedRaidLcUrl);
        $tabResponse->assertSee($expectedRaidScUrl);
        $tabResponse->assertSee(__('t_ingame.messages.spy_open_intel'), false);
        $tabResponse->assertSee($expectedIntelUrl);
        $tabResponse->assertSee('<details class="ia-msg-waves-details">', false);
        $tabResponse->assertSee(__('t_ingame.messages.spy_plan_waves', ['count' => 3, 'pct' => 87.5]), false);
        $tabResponse->assertSee('W1', false);
        $tabResponse->assertSee('W2', false);
        $tabResponse->assertSee('W3', false);
        $tabResponse->assertSee($expectedWave2LcUrl);
        $tabResponse->assertSee($expectedWave3ScUrl);

        // 2. Full espionage report overlay endpoint also renders the shortcuts & Plan Waves disclosure
        $fullResponse = $this->get(route('messages.ajax.getmessage', ['messageId' => $messageModel->id]));
        $fullResponse->assertStatus(200);
        $fullResponse->assertSee('ia-msg-spy-bar', false);
        $fullResponse->assertSee($expectedRaidLcUrl);
        $fullResponse->assertSee($expectedIntelUrl);
        $fullResponse->assertSee('<details class="ia-msg-waves-details">', false);

        // 3. Zero-resource report omits Raid LC/SC & Plan Waves while keeping Open in Intel Board & Simulate
        $emptyReport = new EspionageReport();
        $emptyReport->planet_galaxy = $coords->galaxy;
        $emptyReport->planet_system = $coords->system;
        $emptyReport->planet_position = $coords->position;
        $emptyReport->planet_type = 1;
        $emptyReport->planet_user_id = $foreignPlayer->getId();
        $emptyReport->resources = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $emptyReport->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '75'];
        $emptyReport->save();

        $emptyMsg = $messageService->sendEspionageReportMessageToPlayer($viewer, $emptyReport->id);
        $emptyBody = GameMessageFactory::createGameMessage($emptyMsg)->getBody();
        $this->assertStringContainsString(__('t_ingame.messages.spy_open_intel'), $emptyBody);
        $this->assertStringContainsString('/simulator?espionage_report=' . $emptyReport->id, $emptyBody);
        $this->assertStringNotContainsString('ia-msg-waves-details', $emptyBody);
        $this->assertStringNotContainsString('is-raid', $emptyBody);
    }

    /**
     * Battle Report cards and full overlays in /messages expose 1-click Dispatch Recyclers
     * (mission=8, type=2, exact am209 count for remaining debris), inline AJAX Re-spy, and
     * Open in Intel Board shortcuts while respecting own-planet and expedition edge cases.
     */
    public function testBattleReportCardAndFullOverlayRenderRecyclerRespyAndIntelShortcuts(): void
    {
        $messageService = resolve(MessageService::class);
        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $viewer = $this->planetService->getPlayer();
        if ($foreignPlayer === null || $viewer === null) {
            $this->fail('Player not found.');
        }

        $targetCoords = $foreignPlanet->getPlanetCoordinates();
        $targetCoordsStr = $targetCoords->asString();

        // 1. Attacker battle report with 95,000 total debris (15,000 collected by Reapers -> 80,000 remaining -> 4 Recyclers at 20k cap)
        $report = new BattleReport();
        $report->planet_galaxy = $targetCoords->galaxy;
        $report->planet_system = $targetCoords->system;
        $report->planet_position = $targetCoords->position;
        $report->planet_type = 1;
        $report->planet_user_id = $foreignPlayer->getId();
        $report->general = ['moon_existed' => false, 'moon_chance' => 1];
        $report->attacker = [
            'player_id' => $viewer->getId(),
            'planet_id' => $this->planetService->getPlanetId(),
            'resource_loss' => 10000,
            'units' => ['battle_ship' => 20],
        ];
        $report->defender = [
            'player_id' => $foreignPlayer->getId(),
            'resource_loss' => 300000,
            'units' => ['light_fighter' => 25],
        ];
        $report->loot = ['percentage' => 50, 'metal' => 10000, 'crystal' => 5000, 'deuterium' => 0];
        $report->debris = [
            'metal' => 65000,
            'crystal' => 30000,
            'deuterium' => 0,
            'collected_metal' => 10000,
            'collected_crystal' => 5000,
            'collected_deuterium' => 0,
        ];
        $report->repaired_defenses = [];
        $report->wreckage = [];
        $report->rounds = [];
        $report->save();

        $messageModel = $messageService->sendBattleReportMessageToPlayer($viewer, $report->id);

        $expectedRecycleUrl = route('fleet.index', [
            'galaxy' => $targetCoords->galaxy,
            'system' => $targetCoords->system,
            'position' => $targetCoords->position,
            'type' => 2,
            'mission' => 8,
            'am209' => 4,
        ]);
        $expectedIntelUrl = route('intel.index', ['search' => $targetCoordsStr]);

        // Inline combat_reports subtab card renders Recycler, Re-spy, and Intel Board shortcuts
        $tabResponse = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'combat_reports']));
        $tabResponse->assertStatus(200);
        $tabResponse->assertSee('ia-msg-battle-bar', false);
        $tabResponse->assertSee(__('t_ingame.messages.battle_dispatch_recyclers', ['count' => '4']), false);
        $tabResponse->assertSee($expectedRecycleUrl);
        $tabResponse->assertSee('js-msg-quick-respy', false);
        $tabResponse->assertSee('data-coords="' . $targetCoordsStr . '"', false);
        $tabResponse->assertSee(__('t_ingame.messages.spy_open_intel'), false);
        $tabResponse->assertSee($expectedIntelUrl);

        // Full detail overlay endpoint also renders the exact same shortcuts
        $fullResponse = $this->get(route('messages.ajax.getmessage', ['messageId' => $messageModel->id]));
        $fullResponse->assertStatus(200);
        $fullResponse->assertSee('ia-msg-battle-bar', false);
        $fullResponse->assertSee($expectedRecycleUrl);
        $fullResponse->assertSee('js-msg-quick-respy', false);
        $fullResponse->assertSee($expectedIntelUrl);

        // Following the Recycler dispatch URL on /fleet pre-selects exact am209=4
        $this->moonService->addUnit('recycler', 10);
        $fleetResponse = $this->get($expectedRecycleUrl);
        $fleetResponse->assertStatus(200);
        $fleetResponse->assertViewHas('shipsToSend', [
            ['id' => 209, 'number' => 4],
        ]);
        $fleetResponse->assertSee('"id":209,"number":4', false);

        // 2. Battle with 100% Reaper-collected debris (0 remaining) omits Dispatch Recyclers while keeping Re-spy & Intel
        $collectedReport = new BattleReport();
        $collectedReport->planet_galaxy = $targetCoords->galaxy;
        $collectedReport->planet_system = $targetCoords->system;
        $collectedReport->planet_position = $targetCoords->position;
        $collectedReport->planet_type = 1;
        $collectedReport->planet_user_id = $foreignPlayer->getId();
        $collectedReport->general = ['moon_existed' => false, 'moon_chance' => 0];
        $collectedReport->attacker = ['player_id' => $viewer->getId(), 'resource_loss' => 0, 'units' => ['reaper' => 5]];
        $collectedReport->defender = ['player_id' => $foreignPlayer->getId(), 'resource_loss' => 20000, 'units' => []];
        $collectedReport->loot = ['percentage' => 50, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $collectedReport->debris = [
            'metal' => 10000,
            'crystal' => 10000,
            'deuterium' => 0,
            'collected_metal' => 10000,
            'collected_crystal' => 10000,
            'collected_deuterium' => 0,
        ];
        $collectedReport->repaired_defenses = [];
        $collectedReport->wreckage = [];
        $collectedReport->rounds = [];
        $collectedReport->save();

        $collectedMsg = $messageService->sendBattleReportMessageToPlayer($viewer, $collectedReport->id);
        $collectedBody = GameMessageFactory::createGameMessage($collectedMsg)->getBody();
        $this->assertStringNotContainsString('is-recycle', $collectedBody);
        $this->assertStringContainsString('js-msg-quick-respy', $collectedBody);
        $this->assertStringContainsString(__('t_ingame.messages.spy_open_intel'), $collectedBody);

        // 3. Defender viewing report on their OWN planet sees Dispatch Recyclers (1 Recycler) & attacker Intel link, NOT Re-spy
        $ownCoords = $this->planetService->getPlanetCoordinates();
        $defenseReport = new BattleReport();
        $defenseReport->planet_galaxy = $ownCoords->galaxy;
        $defenseReport->planet_system = $ownCoords->system;
        $defenseReport->planet_position = $ownCoords->position;
        $defenseReport->planet_type = 1;
        $defenseReport->planet_user_id = $viewer->getId();
        $defenseReport->general = ['moon_existed' => false, 'moon_chance' => 0];
        $defenseReport->attacker = [
            'player_id' => $foreignPlayer->getId(),
            'planet_id' => $foreignPlanet->getPlanetId(),
            'resource_loss' => 40000,
            'units' => ['cruiser' => 5],
        ];
        $defenseReport->defender = ['player_id' => $viewer->getId(), 'resource_loss' => 0, 'units' => []];
        $defenseReport->loot = ['percentage' => 50, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $defenseReport->debris = ['metal' => 12000, 'crystal' => 3000, 'deuterium' => 0];
        $defenseReport->repaired_defenses = [];
        $defenseReport->wreckage = [];
        $defenseReport->rounds = [];
        $defenseReport->save();

        $defenseMsg = $messageService->sendBattleReportMessageToPlayer($viewer, $defenseReport->id);
        $defenseBody = GameMessageFactory::createGameMessage($defenseMsg)->getBody();
        $this->assertStringContainsString(__('t_ingame.messages.battle_dispatch_recyclers_one'), $defenseBody);
        $this->assertStringContainsString('am209=1', $defenseBody);
        $this->assertStringContainsString('type=2', $defenseBody);
        $this->assertStringContainsString('mission=8', $defenseBody);
        $this->assertStringNotContainsString('js-msg-quick-respy', $defenseBody);
        $this->assertStringContainsString(e($expectedIntelUrl), $defenseBody);

        // 4. Expedition battle at position 16 omits planet Re-spy, Recycler, and Intel shortcuts
        $expReport = new BattleReport();
        $expReport->planet_galaxy = $ownCoords->galaxy;
        $expReport->planet_system = $ownCoords->system;
        $expReport->planet_position = 16;
        $expReport->planet_type = 1;
        $expReport->planet_user_id = null;
        $expReport->general = ['expedition_battle' => true, 'moon_existed' => false, 'moon_chance' => 0];
        $expReport->attacker = ['player_id' => $viewer->getId(), 'resource_loss' => 10000, 'units' => ['light_fighter' => 10]];
        $expReport->defender = ['player_id' => -1, 'resource_loss' => 10000, 'units' => []];
        $expReport->loot = ['percentage' => 0, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $expReport->debris = ['metal' => 30000, 'crystal' => 10000, 'deuterium' => 0];
        $expReport->repaired_defenses = [];
        $expReport->wreckage = [];
        $expReport->rounds = [];
        $expReport->save();

        $expMsg = $messageService->sendBattleReportMessageToPlayer($viewer, $expReport->id);
        $expBody = GameMessageFactory::createGameMessage($expMsg)->getBody();
        $this->assertStringNotContainsString('ia-msg-battle-bar', $expBody);
    }

    /**
     * Espionage report cards and full detail overlays in /messages expose an inline AJAX
     * 1-click Re-spy button (highlighting stale >24h scans) alongside existing actions,
     * keeping Re-spy on zero-resource reports, omitting it for the commander's own world,
     * and dispatching probes via the mini-fleet endpoint.
     */
    public function testEspionageReportCardAndFullOverlayRenderQuickRespyShortcut(): void
    {
        $messageService = resolve(MessageService::class);
        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $viewer = $this->planetService->getPlayer();
        if ($foreignPlayer === null || $viewer === null) {
            $this->fail('Player not found.');
        }

        $coords = $foreignPlanet->getPlanetCoordinates();
        $coordsStr = $coords->asString();

        // 1. Fresh (<24h) foreign espionage report renders .js-msg-quick-respy without stale highlight
        $freshReport = new EspionageReport();
        $freshReport->planet_galaxy = $coords->galaxy;
        $freshReport->planet_system = $coords->system;
        $freshReport->planet_position = $coords->position;
        $freshReport->planet_type = 1;
        $freshReport->planet_user_id = $foreignPlayer->getId();
        $freshReport->resources = ['metal' => 120000, 'crystal' => 60000, 'deuterium' => 0, 'energy' => 0];
        $freshReport->ships = [];
        $freshReport->defense = [];
        $freshReport->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '70'];
        $freshReport->counter_espionage_chance = 0;
        $freshReport->save();

        $freshMsg = $messageService->sendEspionageReportMessageToPlayer($viewer, $freshReport->id);

        $tabResponse = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'espionage']));
        $tabResponse->assertStatus(200);
        $tabResponse->assertSee('ia-msg-spy-bar', false);
        $tabResponse->assertSee('js-msg-quick-respy', false);
        $tabResponse->assertSee('data-galaxy="' . $coords->galaxy . '"', false);
        $tabResponse->assertSee('data-system="' . $coords->system . '"', false);
        $tabResponse->assertSee('data-position="' . $coords->position . '"', false);
        $tabResponse->assertSee('data-type="1"', false);
        $tabResponse->assertSee('data-coords="' . $coordsStr . '"', false);
        $tabResponse->assertSee(__('t_ingame.messages.battle_respy'), false);
        $tabResponse->assertSee(__('t_ingame.messages.battle_respy_title', ['coords' => $coordsStr]), false);
        $tabResponse->assertSee('js-msg-respy-status', false);
        $tabResponse->assertDontSee('is-stale-target', false);

        $fullResponse = $this->get(route('messages.ajax.getmessage', ['messageId' => $freshMsg->id]));
        $fullResponse->assertStatus(200);
        $fullResponse->assertSee('js-msg-quick-respy', false);
        $fullResponse->assertSee('data-coords="' . $coordsStr . '"', false);
        $fullResponse->assertSee('js-msg-respy-status', false);
        $fullResponse->assertDontSee('is-stale-target', false);

        // 2. Stale (>24h) foreign espionage report highlights the Re-spy button as stale
        $staleReport = new EspionageReport();
        $staleReport->planet_galaxy = $coords->galaxy;
        $staleReport->planet_system = $coords->system;
        $staleReport->planet_position = $coords->position;
        $staleReport->planet_type = 1;
        $staleReport->planet_user_id = $foreignPlayer->getId();
        $staleReport->resources = ['metal' => 50000, 'crystal' => 25000, 'deuterium' => 0, 'energy' => 0];
        $staleReport->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '90'];
        $staleReport->counter_espionage_chance = 0;
        $staleReport->save();
        EspionageReport::where('id', $staleReport->id)->update([
            'created_at' => Date::now()->subHours(30),
        ]);

        $staleMsg = $messageService->sendEspionageReportMessageToPlayer($viewer, $staleReport->id);
        $staleGameMsg = GameMessageFactory::createGameMessage($staleMsg);
        $staleBody = $staleGameMsg->getBody();
        $this->assertStringContainsString('js-msg-quick-respy is-stale-target', $staleBody);
        $this->assertStringContainsString(__('t_ingame.intel.stale_badge_title'), $staleBody);

        $staleFullResponse = $this->get(route('messages.ajax.getmessage', ['messageId' => $staleMsg->id]));
        $staleFullResponse->assertStatus(200);
        $staleFullResponse->assertSee('js-msg-quick-respy is-stale-target', false);
        $staleFullResponse->assertSee(__('t_ingame.intel.stale_badge_title'), false);

        // 3. Zero-resource foreign report keeps Re-spy while omitting Raid LC/SC & Plan Waves
        $emptyReport = new EspionageReport();
        $emptyReport->planet_galaxy = $coords->galaxy;
        $emptyReport->planet_system = $coords->system;
        $emptyReport->planet_position = $coords->position;
        $emptyReport->planet_type = 1;
        $emptyReport->planet_user_id = $foreignPlayer->getId();
        $emptyReport->resources = ['metal' => 0, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $emptyReport->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '70'];
        $emptyReport->save();

        $emptyMsg = $messageService->sendEspionageReportMessageToPlayer($viewer, $emptyReport->id);
        $emptyBody = GameMessageFactory::createGameMessage($emptyMsg)->getBody();
        $this->assertStringContainsString('js-msg-quick-respy', $emptyBody);
        $this->assertStringNotContainsString('is-raid', $emptyBody);
        $this->assertStringNotContainsString('ia-msg-waves-details', $emptyBody);

        // 4. Own-planet espionage report omits the Re-spy shortcut
        $ownCoords = $this->planetService->getPlanetCoordinates();
        $ownReport = new EspionageReport();
        $ownReport->planet_galaxy = $ownCoords->galaxy;
        $ownReport->planet_system = $ownCoords->system;
        $ownReport->planet_position = $ownCoords->position;
        $ownReport->planet_type = 1;
        $ownReport->planet_user_id = $viewer->getId();
        $ownReport->resources = ['metal' => 10000, 'crystal' => 5000, 'deuterium' => 0, 'energy' => 0];
        $ownReport->player_info = ['player_name' => $viewer->getUsername(), 'activity_minutes' => '5'];
        $ownReport->save();

        $ownMsg = $messageService->sendEspionageReportMessageToPlayer($viewer, $ownReport->id);
        $ownBody = GameMessageFactory::createGameMessage($ownMsg)->getBody();
        $this->assertStringNotContainsString('js-msg-quick-respy', $ownBody);
        $this->assertStringNotContainsString('js-msg-respy-status', $ownBody);

        // 5. Submitting the inline Re-spy payload to the mini-fleet endpoint dispatches probes cleanly
        $this->moonService->addUnit('espionage_probe', 5);
        $this->moonService->addResources(new Resources(0, 0, 50000, 0));

        $spyDispatch = $this->postJson(route('fleet.dispatch.sendminifleet'), [
            'mission' => 6,
            'galaxy' => $coords->galaxy,
            'system' => $coords->system,
            'position' => $coords->position,
            'type' => 1,
            'shipCount' => 1,
            'speed' => 10,
        ]);
        $spyDispatch->assertStatus(200);
        $spyDispatch->assertJsonPath('response.success', true);
    }

    /**
     * Espionage subtab renders the Quick Triage Filter Bar with accurate server-side counts,
     * data-triage-* attributes (respecting unscanned ships/defense, debris, staleness, and
     * alliance share status), and omits the bar on non-triage subtabs.
     */
    public function testEspionageSubtabRendersQuickTriageBarWithAccurateCountsAndAttributes(): void
    {
        $messageService = resolve(MessageService::class);
        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $viewer = $this->planetService->getPlayer();
        if ($foreignPlayer === null || $viewer === null) {
            $this->fail('Player not found.');
        }

        // Put viewer in an alliance so the Unshared filter pill is active.
        $alliance = new Alliance();
        $alliance->alliance_name = 'Triage Vanguard ' . $viewer->getId();
        $alliance->alliance_tag = 'TRG' . ($viewer->getId() % 100);
        $alliance->founder_user_id = $viewer->getId();
        $alliance->save();

        $viewerUser = $viewer->getUser();
        $viewerUser->alliance_id = $alliance->id;
        $viewerUser->save();

        $coords = $foreignPlanet->getPlanetCoordinates();

        // Report A: High Loot (200k @ 50%), Undefended (0 ships, 0 def), Has Debris (40k), Fresh, Unshared
        $reportA = new EspionageReport();
        $reportA->planet_galaxy = $coords->galaxy;
        $reportA->planet_system = $coords->system;
        $reportA->planet_position = $coords->position;
        $reportA->planet_type = 1;
        $reportA->planet_user_id = $foreignPlayer->getId();
        $reportA->resources = ['metal' => 300000, 'crystal' => 100000, 'deuterium' => 0, 'energy' => 0];
        $reportA->debris = ['metal' => 25000, 'crystal' => 15000, 'deuterium' => 0];
        $reportA->ships = [];
        $reportA->defense = [];
        $reportA->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '75'];
        $reportA->save();
        $msgA = $messageService->sendEspionageReportMessageToPlayer($viewer, $reportA->id);

        // Report B: Low Loot (30k @ 50%), Defended, No Debris, Stale (>24h), Shared to Alliance
        $reportB = new EspionageReport();
        $reportB->planet_galaxy = $coords->galaxy;
        $reportB->planet_system = $coords->system;
        $reportB->planet_position = $coords->position;
        $reportB->planet_type = 1;
        $reportB->planet_user_id = $foreignPlayer->getId();
        $reportB->resources = ['metal' => 40000, 'crystal' => 20000, 'deuterium' => 0, 'energy' => 0];
        $reportB->ships = ['light_fighter' => 10];
        $reportB->defense = ['rocket_launcher' => 5];
        $reportB->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '10'];
        $reportB->save();
        EspionageReport::where('id', $reportB->id)->update([
            'created_at' => Date::now()->subHours(30),
        ]);
        $msgB = $messageService->sendEspionageReportMessageToPlayer($viewer, $reportB->id);

        $shared = new AllianceSharedIntel();
        $shared->alliance_id = $alliance->id;
        $shared->espionage_report_id = $reportB->id;
        $shared->shared_by_user_id = $viewer->getId();
        $shared->expires_at = Date::now()->addHours(24);
        $shared->save();

        // Report C: High Loot (120k @ 50%), Unscanned ships/defense (must NOT count as Undefended), Fresh, Unshared
        $reportC = new EspionageReport();
        $reportC->planet_galaxy = $coords->galaxy;
        $reportC->planet_system = $coords->system;
        $reportC->planet_position = $coords->position;
        $reportC->planet_type = 1;
        $reportC->planet_user_id = $foreignPlayer->getId();
        $reportC->resources = ['metal' => 240000, 'crystal' => 0, 'deuterium' => 0, 'energy' => 0];
        $reportC->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '90'];
        $reportC->save();
        $msgC = $messageService->sendEspionageReportMessageToPlayer($viewer, $reportC->id);

        // Verify triage metadata directly on GameMessage objects
        $triageA = GameMessageFactory::createGameMessage($msgA)->getTriageAttributes();
        $this->assertSame('espionage', $triageA['kind']);
        $this->assertSame(1, $triageA['high_loot']);
        $this->assertSame(1, $triageA['undefended']);
        $this->assertSame(1, $triageA['has_debris']);
        $this->assertSame(0, $triageA['stale']);
        $this->assertSame(1, $triageA['can_share']);
        $this->assertSame(0, $triageA['shared']);
        $this->assertSame(1, $triageA['unshared']);

        $triageB = GameMessageFactory::createGameMessage($msgB)->getTriageAttributes();
        $this->assertSame(0, $triageB['high_loot']);
        $this->assertSame(0, $triageB['undefended']);
        $this->assertSame(0, $triageB['has_debris']);
        $this->assertSame(1, $triageB['stale']);
        $this->assertSame(1, $triageB['shared']);
        $this->assertSame(0, $triageB['unshared']);

        $triageC = GameMessageFactory::createGameMessage($msgC)->getTriageAttributes();
        $this->assertSame(1, $triageC['high_loot']);
        $this->assertSame(0, $triageC['undefended']);
        $this->assertSame(1, $triageC['unshared']);

        // Verify rendered HTML in espionage subtab
        $response = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'espionage']));
        $response->assertStatus(200);
        $response->assertSee('id="iaMsgTriageBar-espionage"', false);
        $response->assertSee(__('t_ingame.messages.triage_high_loot'));
        $response->assertSee(__('t_ingame.messages.triage_undefended'));
        $response->assertSee(__('t_ingame.messages.triage_has_debris'));
        $response->assertSee(__('t_ingame.messages.triage_unshared'));
        $response->assertSee(__('t_ingame.messages.triage_stale'));
        $response->assertSee('data-count-for="all">3<', false);
        $response->assertSee('data-count-for="high_loot">2<', false);
        $response->assertSee('data-count-for="undefended">1<', false);
        $response->assertSee('data-count-for="has_debris">1<', false);
        $response->assertSee('data-count-for="unshared">2<', false);
        $response->assertSee('data-count-for="stale">1<', false);
        $response->assertSee(__('t_ingame.messages.triage_showing', ['visible' => 3, 'total' => 3]));
        $response->assertSee('js-msg-triage-empty', false);

        // Non-triage subtab (e.g. "other") must not render the triage bar
        $otherResponse = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'other']));
        $otherResponse->assertStatus(200);
        $otherResponse->assertDontSee('ia-msg-triage-bar', false);

        // Solo commander (no alliance) omits the Unshared pill while keeping all other espionage pills
        $viewerUser->alliance_id = null;
        $viewerUser->save();
        $soloResponse = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'espionage']));
        $soloResponse->assertStatus(200);
        $soloResponse->assertSee('id="iaMsgTriageBar-espionage"', false);
        $soloResponse->assertDontSee('data-triage-filter="unshared"', false);
    }

    /**
     * Combat Reports subtab renders the Quick Triage Filter Bar with accurate Has Debris (>0),
     * High Loot (>100K), and Moon Formed counts, ignoring Reaper-cleared debris and expedition battles.
     */
    public function testCombatSubtabRendersQuickTriageBarWithDebrisLootAndMoonCounts(): void
    {
        $messageService = resolve(MessageService::class);
        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $viewer = $this->planetService->getPlayer();
        if ($foreignPlayer === null || $viewer === null) {
            $this->fail('Player not found.');
        }

        $targetCoords = $foreignPlanet->getPlanetCoordinates();

        // Battle 1: High Loot (120k), Remaining Debris (80k), Moon Created
        $battle1 = new BattleReport();
        $battle1->planet_galaxy = $targetCoords->galaxy;
        $battle1->planet_system = $targetCoords->system;
        $battle1->planet_position = $targetCoords->position;
        $battle1->planet_type = 1;
        $battle1->planet_user_id = $foreignPlayer->getId();
        $battle1->general = ['moon_existed' => false, 'moon_chance' => 20, 'moon_created' => true];
        $battle1->attacker = ['player_id' => $viewer->getId(), 'planet_id' => $this->planetService->getPlanetId(), 'resource_loss' => 5000, 'units' => ['battle_ship' => 30]];
        $battle1->defender = ['player_id' => $foreignPlayer->getId(), 'resource_loss' => 250000, 'units' => ['light_fighter' => 40]];
        $battle1->loot = ['percentage' => 50, 'metal' => 80000, 'crystal' => 40000, 'deuterium' => 0];
        $battle1->debris = ['metal' => 60000, 'crystal' => 20000, 'deuterium' => 0];
        $battle1->repaired_defenses = [];
        $battle1->wreckage = [];
        $battle1->rounds = [];
        $battle1->save();
        $msg1 = $messageService->sendBattleReportMessageToPlayer($viewer, $battle1->id);

        // Battle 2: Low Loot (10k), 100% Reaper-collected Debris (0 remaining), No Moon
        $battle2 = new BattleReport();
        $battle2->planet_galaxy = $targetCoords->galaxy;
        $battle2->planet_system = $targetCoords->system;
        $battle2->planet_position = $targetCoords->position;
        $battle2->planet_type = 1;
        $battle2->planet_user_id = $foreignPlayer->getId();
        $battle2->general = ['moon_existed' => false, 'moon_chance' => 0, 'moon_created' => false];
        $battle2->attacker = ['player_id' => $viewer->getId(), 'planet_id' => $this->planetService->getPlanetId(), 'resource_loss' => 0, 'units' => ['reaper' => 5]];
        $battle2->defender = ['player_id' => $foreignPlayer->getId(), 'resource_loss' => 20000, 'units' => []];
        $battle2->loot = ['percentage' => 50, 'metal' => 10000, 'crystal' => 0, 'deuterium' => 0];
        $battle2->debris = ['metal' => 20000, 'crystal' => 0, 'deuterium' => 0, 'collected_metal' => 20000, 'collected_crystal' => 0, 'collected_deuterium' => 0];
        $battle2->repaired_defenses = [];
        $battle2->wreckage = [];
        $battle2->rounds = [];
        $battle2->save();
        $msg2 = $messageService->sendBattleReportMessageToPlayer($viewer, $battle2->id);

        // Battle 3: Expedition battle at pos 16 (debris not harvestable by regular Recyclers)
        $ownCoords = $this->planetService->getPlanetCoordinates();
        $battle3 = new BattleReport();
        $battle3->planet_galaxy = $ownCoords->galaxy;
        $battle3->planet_system = $ownCoords->system;
        $battle3->planet_position = 16;
        $battle3->planet_type = 1;
        $battle3->planet_user_id = null;
        $battle3->general = ['expedition_battle' => true, 'moon_existed' => false, 'moon_chance' => 0, 'moon_created' => false];
        $battle3->attacker = ['player_id' => $viewer->getId(), 'resource_loss' => 5000, 'units' => ['light_fighter' => 10]];
        $battle3->defender = ['player_id' => -1, 'resource_loss' => 10000, 'units' => []];
        $battle3->loot = ['percentage' => 0, 'metal' => 0, 'crystal' => 0, 'deuterium' => 0];
        $battle3->debris = ['metal' => 30000, 'crystal' => 10000, 'deuterium' => 0];
        $battle3->repaired_defenses = [];
        $battle3->wreckage = [];
        $battle3->rounds = [];
        $battle3->save();
        $msg3 = $messageService->sendBattleReportMessageToPlayer($viewer, $battle3->id);

        $triage1 = GameMessageFactory::createGameMessage($msg1)->getTriageAttributes();
        $this->assertSame('combat', $triage1['kind']);
        $this->assertSame(1, $triage1['high_loot']);
        $this->assertSame(1, $triage1['has_debris']);
        $this->assertSame(1, $triage1['moon_created']);

        $triage2 = GameMessageFactory::createGameMessage($msg2)->getTriageAttributes();
        $this->assertSame(0, $triage2['high_loot']);
        $this->assertSame(0, $triage2['has_debris']);
        $this->assertSame(0, $triage2['moon_created']);

        $triage3 = GameMessageFactory::createGameMessage($msg3)->getTriageAttributes();
        $this->assertSame(0, $triage3['has_debris']);

        $response = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'combat_reports']));
        $response->assertStatus(200);
        $response->assertSee('id="iaMsgTriageBar-combat_reports"', false);
        $response->assertSee(__('t_ingame.messages.triage_has_debris'));
        $response->assertSee(__('t_ingame.messages.triage_high_loot'));
        $response->assertSee(__('t_ingame.messages.triage_moon_created'));
        $response->assertDontSee('data-triage-filter="undefended"', false);
        $response->assertDontSee('data-triage-filter="unshared"', false);
        $response->assertSee('data-count-for="all">3<', false);
        $response->assertSee('data-count-for="has_debris">1<', false);
        $response->assertSee('data-count-for="high_loot">1<', false);
        $response->assertSee('data-count-for="moon_created">1<', false);
        $response->assertSee(__('t_ingame.messages.triage_showing', ['visible' => 3, 'total' => 3]));
        $response->assertSee('js-msg-bulk-delete', false);
        $response->assertDontSee('js-msg-bulk-share', false);
    }

    /**
     * Quick Triage Bar renders bulk Share All Visible Unshared (alliance commanders only) and
     * Delete Filtered/Visible actions, and both batch endpoints strictly enforce message and
     * espionage report ownership while rejecting empty or unauthorized payloads.
     */
    public function testQuickTriageBulkShareAndDeleteEndpointsEnforceOwnershipAndRenderButtons(): void
    {
        $messageService = resolve(MessageService::class);
        $foreignPlanet = $this->createForeignPlanet();
        $foreignPlayer = $foreignPlanet->getPlayer();
        $viewer = $this->planetService->getPlayer();
        if ($foreignPlayer === null || $viewer === null) {
            $this->fail('Player not found.');
        }

        // Put viewer in an alliance so Share All Visible Unshared is rendered and authorized.
        $alliance = new Alliance();
        $alliance->alliance_name = 'Bulk Triage Pact ' . $viewer->getId();
        $alliance->alliance_tag = 'BTP' . ($viewer->getId() % 100);
        $alliance->founder_user_id = $viewer->getId();
        $alliance->save();

        $viewerUser = $viewer->getUser();
        $viewerUser->alliance_id = $alliance->id;
        $viewerUser->save();

        $coords = $foreignPlanet->getPlanetCoordinates();

        // Create 3 espionage reports owned by viewer (1 already shared, 2 unshared)
        $report1 = new EspionageReport();
        $report1->planet_galaxy = $coords->galaxy;
        $report1->planet_system = $coords->system;
        $report1->planet_position = $coords->position;
        $report1->planet_type = 1;
        $report1->planet_user_id = $foreignPlayer->getId();
        $report1->resources = ['metal' => 260000, 'crystal' => 40000, 'deuterium' => 0, 'energy' => 0];
        $report1->ships = [];
        $report1->defense = [];
        $report1->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '75'];
        $report1->save();
        $msg1 = $messageService->sendEspionageReportMessageToPlayer($viewer, $report1->id);

        $report2 = new EspionageReport();
        $report2->planet_galaxy = $coords->galaxy;
        $report2->planet_system = $coords->system;
        $report2->planet_position = $coords->position;
        $report2->planet_type = 1;
        $report2->planet_user_id = $foreignPlayer->getId();
        $report2->resources = ['metal' => 320000, 'crystal' => 80000, 'deuterium' => 0, 'energy' => 0];
        $report2->ships = [];
        $report2->defense = [];
        $report2->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '80'];
        $report2->save();
        $msg2 = $messageService->sendEspionageReportMessageToPlayer($viewer, $report2->id);

        $report3 = new EspionageReport();
        $report3->planet_galaxy = $coords->galaxy;
        $report3->planet_system = $coords->system;
        $report3->planet_position = $coords->position;
        $report3->planet_type = 1;
        $report3->planet_user_id = $foreignPlayer->getId();
        $report3->resources = ['metal' => 20000, 'crystal' => 10000, 'deuterium' => 0, 'energy' => 0];
        $report3->player_info = ['player_name' => $foreignPlayer->getUsername(), 'activity_minutes' => '90'];
        $report3->save();
        $msg3 = $messageService->sendEspionageReportMessageToPlayer($viewer, $report3->id);

        $existingShare = new AllianceSharedIntel();
        $existingShare->alliance_id = $alliance->id;
        $existingShare->espionage_report_id = $report3->id;
        $existingShare->shared_by_user_id = $viewer->getId();
        $existingShare->expires_at = Date::now()->addHours(24);
        $existingShare->save();

        // Create a foreign player's espionage report & message that the viewer does NOT own
        $foreignReport = new EspionageReport();
        $foreignReport->planet_galaxy = $coords->galaxy;
        $foreignReport->planet_system = $coords->system;
        $foreignReport->planet_position = $coords->position;
        $foreignReport->planet_type = 1;
        $foreignReport->planet_user_id = $viewer->getId();
        $foreignReport->resources = ['metal' => 50000, 'crystal' => 50000, 'deuterium' => 0, 'energy' => 0];
        $foreignReport->player_info = ['player_name' => $viewer->getUsername(), 'activity_minutes' => '15'];
        $foreignReport->save();
        $foreignMsg = $messageService->sendEspionageReportMessageToPlayer($foreignPlayer, $foreignReport->id);

        // 1. Espionage subtab renders bulk share (2 unshared) and bulk delete (3 visible) buttons + data-triage-report-id
        $tabResponse = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'espionage']));
        $tabResponse->assertStatus(200);
        $tabResponse->assertSee('js-msg-bulk-share', false);
        $tabResponse->assertSee(__('t_ingame.messages.triage_bulk_share', ['count' => 2]));
        $tabResponse->assertSee('js-msg-bulk-delete', false);
        $tabResponse->assertSee(__('t_ingame.messages.triage_bulk_delete_visible', ['count' => 3]));
        $tabResponse->assertSee('data-triage-report-id="' . $report1->id . '"', false);
        $tabResponse->assertSee('data-triage-report-id="' . $report2->id . '"', false);

        // 2. Bulk share shares the 2 owned reports and ignores the foreign report ID
        $bulkShare = $this->postJson(route('intel.share.bulk'), [
            'espionage_report_ids' => [$report1->id, $report2->id, $foreignReport->id],
            'ttl_hours' => 48,
        ]);
        $bulkShare->assertStatus(200);
        $bulkShare->assertJsonPath('success', true);
        $bulkShare->assertJsonPath('shared_count', 2);
        $bulkShare->assertJsonPath('failed_count', 1);
        $this->assertEqualsCanonicalizing([$report1->id, $report2->id], $bulkShare->json('shared_report_ids'));

        $this->assertTrue(AllianceSharedIntel::where('alliance_id', $alliance->id)->where('espionage_report_id', $report1->id)->exists());
        $this->assertTrue(AllianceSharedIntel::where('alliance_id', $alliance->id)->where('espionage_report_id', $report2->id)->exists());
        $this->assertFalse(AllianceSharedIntel::where('espionage_report_id', $foreignReport->id)->exists());

        // After bulk share, Unshared count drops to 0 on subtab render
        $afterShareResponse = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'espionage']));
        $afterShareResponse->assertStatus(200);
        $afterShareResponse->assertSee('data-count-for="unshared">0<', false);
        $afterShareResponse->assertSee(__('t_ingame.messages.triage_bulk_share', ['count' => 0]));

        // Empty bulk share payload returns 422
        $emptyShare = $this->postJson(route('intel.share.bulk'), ['espionage_report_ids' => []]);
        $emptyShare->assertStatus(422);
        $emptyShare->assertJsonPath('success', false);

        // 3. Bulk delete removes owned messages and refuses to touch the foreign player's message
        $bulkDelete = $this->postJson(route('messages.ajax.bulk_delete'), [
            'message_ids' => [$msg1->id, $msg2->id, $foreignMsg->id],
        ]);
        $bulkDelete->assertStatus(200);
        $bulkDelete->assertJsonPath('success', true);
        $bulkDelete->assertJsonPath('deleted_count', 2);
        $this->assertEqualsCanonicalizing([$msg1->id, $msg2->id], $bulkDelete->json('deleted_ids'));

        $this->assertNull(Message::find($msg1->id));
        $this->assertNull(Message::find($msg2->id));
        $this->assertNotNull(Message::find($msg3->id));
        $this->assertNotNull(Message::find($foreignMsg->id));

        // Bulk delete with only foreign or empty IDs returns 422 and preserves the foreign message
        $foreignOnlyDelete = $this->postJson(route('messages.ajax.bulk_delete'), [
            'message_ids' => [$foreignMsg->id],
        ]);
        $foreignOnlyDelete->assertStatus(422);
        $foreignOnlyDelete->assertJsonPath('success', false);
        $this->assertNotNull(Message::find($foreignMsg->id));

        // 4. Solo commander (no alliance) omits bulk share button and gets 422 on bulk share endpoint
        $viewerUser->alliance_id = null;
        $viewerUser->save();

        $soloTab = $this->get(route('messages.ajax.gettabcontents', ['tab' => 'fleets', 'subtab' => 'espionage']));
        $soloTab->assertStatus(200);
        $soloTab->assertDontSee('js-msg-bulk-share', false);
        $soloTab->assertSee('js-msg-bulk-delete', false);

        $soloShare = $this->postJson(route('intel.share.bulk'), [
            'espionage_report_ids' => [$report3->id],
        ]);
        $soloShare->assertStatus(422);
        $soloShare->assertJsonPath('success', false);
    }
}
