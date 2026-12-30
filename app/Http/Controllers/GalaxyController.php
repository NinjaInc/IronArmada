<?php

namespace OGame\Http\Controllers;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;
use Log;
use OGame\Facades\AppUtil;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\Alliance;
use OGame\Models\AllianceRelation;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport;
use OGame\Models\FleetMission;
use OGame\Models\FleetTemplate;
use OGame\Models\Highscore;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Services\AllianceDiplomacyService;
use OGame\Services\BuddyService;
use OGame\Services\CharacterClassService;
use OGame\Services\DebrisFieldService;
use OGame\Services\EspionageIntelService;
use OGame\Services\PhalanxService;
use OGame\Services\PlanetMoveService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use OGame\Services\UserPreferencesService;

class GalaxyController extends OGameController
{
    /**
     * @var PlayerService
     */
    private PlayerService $playerService;

    /**
     * @var PlanetServiceFactory
     */
    private PlanetServiceFactory $planetServiceFactory;

    /**
     * @var BuddyService
     */
    private BuddyService $buddyService;

    /**
     * Active alliance diplomacy map for the current viewer: [other_alliance_id => 'war'|'allied'|'nap'].
     *
     * @var array<int, string>
     */
    private array $diplomacyMap = [];

    /**
     * Viewer's latest accessible espionage report metadata per target in the currently viewed system:
     * ["{position}:{planet_type}" => ['id' => int, 'created_at_ts' => int, 'source' => 'personal'|'alliance']].
     *
     * @var array<string, array{id: int, created_at_ts: int, source: string}>
     */
    private array $espionageReportMap = [];

    /**
     * Shows the galaxy index page.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param SettingsService $settingsService
     * @param PlanetServiceFactory $planetServiceFactory
     * @return View
     */
    public function index(Request $request, PlayerService $player, SettingsService $settingsService, PlanetServiceFactory $planetServiceFactory): View
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Get current galaxy and system from current planet.
        $planet = $player->planets->current();
        $coordinates = $planet->getPlanetCoordinates();
        $galaxy = $coordinates->galaxy;
        $system = $coordinates->system;

        // Get galaxy and system querystring params if set instead.
        $galaxy_qs = $request->input('galaxy', '0');
        $system_qs = $request->input('system', '0');
        if (!empty($galaxy_qs) && !empty($system_qs)) {
            $galaxy = (int)$galaxy_qs;
            $system = (int)$system_qs;
        }

        // The player's standard fleets double as expedition fleet templates.
        $expeditionFleetTemplates = FleetTemplate::where('user_id', $player->getId())
            ->orderBy('id')
            ->get(['id', 'name', 'ships'])
            ->map(fn (FleetTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'ships' => $template->ships,
                'fleetSpeed' => 100,
                'expeditionTime' => 1,
            ])
            ->all();

        return view('ingame.galaxy.index')->with([
            'expedition_fleet_templates' => $expeditionFleetTemplates,
            'current_galaxy' => $galaxy,
            'current_system' => $system,
            'espionage_probe_count' => $planet->getObjectAmount('espionage_probe'),
            'default_probe_count' => max(1, $player->getEspionageProbesAmount()),
            'max_probe_count' => EspionageIntelService::MAX_PROBE_COUNT,
            'sweep_mode' => UserPreferencesService::getGalaxySweepMode($player->getUser()),
            'espionage_tech_level' => $player->getResearchLevel('espionage_technology'),
            'recycler_count' => $planet->getObjectAmount('recycler'),
            'interplanetary_missiles_count' => $planet->getObjectAmount('interplanetary_missile'),
            'used_slots' => $player->getFleetSlotsInUse(),
            'max_slots' => $player->getFleetSlotsMax(),
            'max_galaxies' => $settingsService->numberOfGalaxies(),
            'is_in_vacation_mode' => $player->isInVacationMode(),
            'planet_relocation_cost' => (int)$settingsService->get('planet_relocation_cost', 240000),
        ]);
    }

    /**
     * Get galaxy table (used for both static and AJAX requests).
     *
     * @param int $galaxy
     * @param int $system
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PhalanxService $phalanxService
     *
     * @return array<mixed>
     * @throws Exception
     */
    public function getGalaxyArray(int $galaxy, int $system, PlayerService $player, PlanetServiceFactory $planetServiceFactory, PhalanxService $phalanxService): array
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Preload viewer's active alliance diplomatic statuses and accessible espionage reports for this system in batch queries.
        $viewerAllianceId = $player->getUser()->alliance_id;
        $viewerAllianceIdInt = $viewerAllianceId !== null ? (int)$viewerAllianceId : null;
        $this->diplomacyMap = $viewerAllianceIdInt !== null
            ? app(AllianceDiplomacyService::class)->getAllianceRelationMap($viewerAllianceIdInt)
            : [];
        $this->espionageReportMap = $this->loadEspionageReportMap($player->getId(), $viewerAllianceIdInt, $galaxy, $system);

        // Retrieve all planets from this galaxy and system.
        $planet_list = Planet::where([
            'galaxy' => $galaxy,
            'system' => $system,
            'planet_type' => PlanetType::Planet->value
        ])->get();

        $planets = [];
        foreach ($planet_list as $planet) {
            $planetService = $planetServiceFactory->makeFromModel($planet);
            $planets[$planet->planet] = $planetService;
        }

        // Render galaxy rows.
        $galaxy_rows = [];
        for ($i = 1; $i <= 15; $i++) {
            if (!empty($planets[$i])) {
                $galaxy_rows[] = $this->createPlanetRow($galaxy, $system, $i, $planets[$i], $phalanxService);
            } else {
                $galaxy_rows[] = $this->createEmptySpaceRow($galaxy, $system, $i);
            }
        }

        // Add position 16 (expedition position) with debris field if Discoverer class
        $characterClassService = app(CharacterClassService::class);
        if ($characterClassService->hasExpeditionDebrisFieldsVisible($player->getUser())) {
            $expeditionDebrisRow = $this->createExpeditionDebrisRow($galaxy, $system, 16);
            // Only add the row if there's actually debris at position 16
            if ($expeditionDebrisRow['planets'] !== null) {
                $galaxy_rows[] = $expeditionDebrisRow;
            }
        }

        return $galaxy_rows;
    }

    /**
     * Creates a row for a planet in the galaxy view.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PlanetService $planet
     * @param PhalanxService $phalanxService
     * @return array<string, mixed>
     */
    private function createPlanetRow(int $galaxy, int $system, int $position, PlanetService $planet, PhalanxService $phalanxService): array
    {
        $isDestroyed = $planet->isDestroyed();
        $availableMissions = $isDestroyed ? [] : $this->getAvailableMissions($galaxy, $system, $position, $planet);
        $planets_array = $this->createPlanetsArray($planet, $availableMissions, $galaxy, $system, $position);

        $planetPlayer = $planet->getPlayer();

        return [
            'actions' => $isDestroyed ? [] : $this->getPlanetActions($planet, $galaxy, $system, $position, $phalanxService),
            'availableMissions' => [],
            'galaxy' => $galaxy,
            'planets' => $planets_array,
            'player' => $isDestroyed
                ? ['playerId' => 99999, 'playerName' => 'Deep space']
                : ($planetPlayer !== null ? $this->getPlayerInfo($planetPlayer, $galaxy, $system, $position) : []),
            'position' => $position,
            'positionFilters' => '',
            'system' => $system,
            'playerId' => $isDestroyed ? 99999 : $planetPlayer?->getId(),
            'playerName' => $isDestroyed ? 'Deep space' : ($planetPlayer?->getUsername() ?? ''),
        ];
    }

    /**
     * Creates an array of planets for the galaxy view.
     *
     * @param PlanetService $planet
     * @param array<int, array<string, string>> $availableMissions
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return array<int, mixed>
     */
    private function createPlanetsArray(PlanetService $planet, array $availableMissions, int $galaxy, int $system, int $position): array
    {
        $isDestroyed = $planet->isDestroyed();
        $planetPlayerId = $planet->getPlayer()?->getId();
        $isForeignPlayer = $planetPlayerId !== null && $planetPlayerId !== $this->playerService->getId();

        $planets_array = [
            [
                'activity' => $isDestroyed ? null : $this->getPlanetActivityStatus($planet),
                'availableMissions' => $availableMissions,
                'fleet' => [],
                'imageInformation' => $planet->getPlanetBiomeType() . '_' . $planet->getPlanetImageType(),
                'intel' => $isDestroyed ? null : $this->buildTargetIntel($galaxy, $system, $position, PlanetType::Planet->value, $isForeignPlayer),
                'isDestroyed' => $isDestroyed,
                'planetId' => $planet->getPlanetId(),
                'planetName' => $isDestroyed ? __('t_galaxy.planet.destroyed') : $planet->getPlanetName(),
                'playerId' => $isDestroyed ? 99999 : $planetPlayerId,
                'planetType' => 1,
            ]
        ];

        $debrisField = app(DebrisFieldService::class);
        $debrisFieldExists = $debrisField->loadForCoordinates($planet->getPlanetCoordinates());
        if ($debrisFieldExists && $debrisField->getResources()->any()) {
            $planets_array[] = $this->createDebrisFieldArray($debrisField);
        }

        if ($planet->hasMoon()) {
            $planets_array[] = $this->createMoonArray($planet->moon());
        }

        return $planets_array;
    }

    /**
     * Creates an array for a debris field in the galaxy view.
     *
     * @param DebrisFieldService $debrisField
     * @return array<string, mixed>
     */
    private function createDebrisFieldArray(DebrisFieldService $debrisField): array
    {
        $debrisResources = $debrisField->getResources();

        return [
            'planetId' => 0,
            'planetName' => 'debris_field',
            'imageInformation' => 'debris_1',
            'availableMissions' => [
                [
                    'missionType' => 8,
                    'name' => __('t_ingame.galaxy.mission_harvest'),
                ],
            ],
            'requiredShips' => $debrisField->calculateRequiredRecyclers(),
            'planetType' => 2,
            'resources' => [
                'metal' => [
                    'name' => 'Metal',
                    'amount' => $debrisResources->metal->get(),
                ],
                'crystal' => [
                    'name' => 'Crystal',
                    'amount' => $debrisResources->crystal->get(),
                ],
                'deuterium' => [
                    'name' => 'Deuterium',
                    'amount' => $debrisResources->deuterium->get(),
                ],
            ],
            'recyclePossible' => true,
        ];
    }

    /**
     * Creates an array for a moon in the galaxy view.
     *
     * @param PlanetService $moon
     * @return array<string, mixed>
     */
    private function createMoonArray(PlanetService $moon): array
    {
        $isDestroyed = $moon->isDestroyed();
        $coords = $moon->getPlanetCoordinates();
        $availableMissions = $isDestroyed ? [] : $this->getAvailableMissions(
            $coords->galaxy,
            $coords->system,
            $coords->position,
            $moon
        );
        $moonPlayerId = $moon->getPlayer()?->getId();
        $isForeignPlayer = $moonPlayerId !== null && $moonPlayerId !== $this->playerService->getId();

        return [
            'activity' => $isDestroyed ? null : $this->getPlanetActivityStatus($moon),
            'availableMissions' => $availableMissions,
            'fleet' => [],
            // Destroyed moons use the red-border moon_c sprite.
            'imageInformation' => $isDestroyed ? 'moon_c' : 'moon_a',
            'intel' => $isDestroyed ? null : $this->buildTargetIntel($coords->galaxy, $coords->system, $coords->position, PlanetType::Moon->value, $isForeignPlayer),
            'isDestroyed' => $isDestroyed,
            'planetId' => $moon->getPlanetId(),
            'planetName' => $moon->getPlanetName(),
            'playerId' => $isDestroyed ? 99999 : $moonPlayerId,
            'planetType' => 3,
            'size' => $moon->getPlanetDiameter(),
            'tooltipInfo' => [
                'diameter' => $moon->getPlanetDiameter(),
                'name' => $moon->getPlanetName(),
            ],
        ];
    }

    /**
     * Gets available missions for a planet
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PlanetService $planet
     * @return array<int, mixed>
     */
    private function getAvailableMissions(int $galaxy, int $system, int $position, PlanetService $planet): array
    {
        $this->buddyService = app(BuddyService::class);
        $availableMissions = [];

        // Transport.
        $availableMissions[] = [
            'missionType' => 3,
            'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 3]),
            'name' => __('t_ingame.fleet.mission_transport'),
        ];

        $targetPlayer = $planet->getPlayer();
        if ($targetPlayer === null) {
            return $availableMissions;
        }

        if ($targetPlayer->getId() !== $this->playerService->getId()) {
            // Skip aggressive missions (Espionage, Attack) against Legor
            $isLegor = $targetPlayer->getUsername(false) === 'Legor';

            if (!$isLegor) {
                // Espionage (only if foreign planet and not Legor).
                $availableMissions[] = [
                    'missionType' => 6,
                    'canSpy' => true,
                    'reportId' => '',
                    'reportLink' => '',
                    'link' => route('fleet.dispatch.sendfleet', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 6, 'am210' => 1]),
                    'name' => __('t_ingame.fleet.mission_espionage'),
                ];

                // Attack (only if foreign planet and not Legor).
                $availableMissions[] = [
                    'missionType' => 1,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 1]),
                    'name' => __('t_ingame.fleet.mission_attack'),
                ];
            }

            // Check if target player is a buddy or ally member
            $currentUserId = $this->playerService->getUser()->id;
            $targetUserId = $targetPlayer->getUser()->id;

            $isBuddy = $this->buddyService->areBuddies($currentUserId, $targetUserId);

            // ACS Defend (only if target is buddy or ally member).
            if ($isBuddy) {
                $availableMissions[] = [
                    'missionType' => 5,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 5]),
                    'name' => __('t_ingame.fleet.mission_acs_defend'),
                ];
            }

            // Moon destruction (only if planet is a moon).
            if ($planet->isMoon()) {
                $availableMissions[] = [
                    'missionType' => 10,
                    'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 10]),
                    'name' => __('t_ingame.fleet.mission_destroy_moon'),
                ];
            }
        } else {
            // Deployment (only if own planet).
            $availableMissions[] = [
                'missionType' => 4,
                'link' => route('fleet.index', ['galaxy' => $galaxy, 'system' => $system, 'position' => $position, 'type' => $planet->getPlanetType()->value, 'mission' => 4]),
                'name' => __('t_ingame.fleet.mission_deploy'),
            ];
        }

        return $availableMissions;
    }

    /**
     * Gets available actions for a planet.
     *
     * @param PlanetService $planet
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @param PhalanxService $phalanxService
     * @return array<string, bool|string>
     */
    private function getPlanetActions(PlanetService $planet, int $galaxy, int $system, int $position, PhalanxService $phalanxService): array
    {
        // Check if the current planet of the player has enough espionage probes and research level
        // to be able to spy on the target planet.
        $canEspionage = $this->playerService->planets->current()->getObjectAmount('espionage_probe') > 0 && $this->playerService->getResearchLevel('espionage_technology') > 0;

        // Check if current planet is a moon with sensor phalanx and target is in range
        // Note: Moons cannot be scanned (OGame rule)
        // Note: Cannot scan own planets
        // Note: Admin planets cannot be scanned
        $can_phalanx = false;
        $phalanx_inactive_reason = '';
        $current_planet = $this->playerService->planets->current();

        // Check if phalanx can be used: must be on moon, target must be planet, not own planet, not admin
        if ($current_planet->isMoon()
            && !$planet->isMoon()
            && $planet->getPlayer()?->getId() !== $this->playerService->getId()
            && !$planet->getPlayer()?->isAdmin()) {
            // All basic checks passed, now check phalanx level and range
            $phalanx_level = $current_planet->getObjectLevel('sensor_phalanx');
            if ($phalanx_level > 0) {
                $target_coordinate = new Coordinate($galaxy, $system, $position);
                $moon_coordinates = $current_planet->getPlanetCoordinates();
                $in_range = $phalanxService->canScanTarget(
                    $moon_coordinates->galaxy,
                    $moon_coordinates->system,
                    $phalanx_level,
                    $target_coordinate
                );

                if ($in_range) {
                    // Check deuterium
                    $has_deuterium = $phalanxService->hasEnoughDeuterium($current_planet->deuterium()->get());
                    if ($has_deuterium) {
                        $can_phalanx = true;
                    } else {
                        $phalanx_inactive_reason = __('t_ingame.galaxy.phalanx_no_deut');
                    }
                }
            }
        }

        // Check if buddy request can be sent:
        // - Must be foreign planet (not own)
        // - Target player must not be admin (can't send requests to admins)
        $canBuddyRequest = $planet->getPlayer()?->getId() !== $this->playerService->getId()
            && !$planet->getPlayer()?->isAdmin();

        // Check if missile attack is possible:
        // - Must be foreign planet (not own)
        // - Target must be within range (missiles = 0 is allowed: overlay shows disabled button)
        $canMissileAttack = false;
        $missileAttackLink = route('galaxy.index');

        if ($planet->getPlayer()?->getId() !== $this->playerService->getId()) {
            $currentPlanet = $this->playerService->planets->current();
            $missileRange = $this->playerService->getMissileRange();
            $targetCoordinate = new Coordinate($galaxy, $system, $position);
            $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);

            if ($distance <= $missileRange) {
                $canMissileAttack = true;
                $missileAttackLink = route('galaxy.missile-attack.overlay', [
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'position' => $position,
                    'type' => $planet->getPlanetType()->value,
                ]);
            }
        }

        return [
            'canBeIgnored' => false,
            'canBuddyRequests' => $canBuddyRequest,
            'canEspionage' => $canEspionage,
            'canMissileAttack' => $canMissileAttack,
            'canPhalanx' => $can_phalanx || !empty($phalanx_inactive_reason),
            'phalanxActive' => $can_phalanx,
            'phalanxInactive' => !empty($phalanx_inactive_reason),
            'phalanxInactiveReason' => $phalanx_inactive_reason,
            'canSendProbes' => $canEspionage,
            'canWrite' => false,
            'discoveryUnlocked' => __('t_galaxy.discovery.locked'),
            'missileAttackLink' => $missileAttackLink,
        ];
    }

    /**
     * Gets player information for the galaxy view.
     *
     * @param PlayerService $player
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return array<string, mixed>
     */
    private function getPlayerInfo(PlayerService $player, int $galaxy, int $system, int $position): array
    {
        // Check if this is a foreign player (not self)
        $isForeignPlayer = $player->getId() !== $this->playerService->getId();

        // Check if target player is admin (cannot send buddy requests or ignore admins)
        $isTargetAdmin = $player->isAdmin();

        // Get player's highscore rank
        /** @var Highscore|null $highscore */
        $highscore = $player->getUser()->highscore;
        $playerRank = $highscore?->general_rank;

        // Calculate which page this player is on in the highscore (100 players per page)
        $highscorePage = $playerRank !== null ? (int)ceil($playerRank / 100) : 1;

        // Get player's alliance information
        $alliance = null;
        $allianceTag = null;
        $allianceName = null;
        $allianceData = null;
        $diplomacyStatus = null;
        $diplomacyBadge = null;
        $diplomacyLabel = null;
        $diplomacyLink = null;

        if ($player->getUser()->alliance_id) {
            $alliance = Alliance::with(['highscore', 'members'])->withCount('members')->find($player->getUser()->alliance_id);
            if ($alliance) {
                $allianceTag = $alliance->alliance_tag;
                $allianceName = $alliance->alliance_name;

                // Get member count
                $memberCount = $alliance->members_count;

                // Get highscore rank (default to general rank)
                $highscoreRank = $alliance->highscore->general_rank ?? '?';

                // Calculate which page this alliance is on in the highscore
                $allianceHighscorePage = $highscoreRank !== '?' ? (int)ceil($highscoreRank / 100) : 1;

                // Check if current player is in same alliance
                $isAllianceMember = $player->getUser()->alliance_id === $this->playerService->getUser()->alliance_id;

                if (!$isAllianceMember) {
                    $rawStatus = $this->diplomacyMap[$alliance->id] ?? null;
                    if ($rawStatus !== null) {
                        $diplomacyStatus = $rawStatus;
                        $diplomacyBadge = match ($rawStatus) {
                            AllianceRelation::TYPE_WAR => __('t_ingame.galaxy.diplomacy_badge_war'),
                            AllianceRelation::TYPE_ALLIED => __('t_ingame.galaxy.diplomacy_badge_allied'),
                            AllianceRelation::TYPE_NAP => __('t_ingame.galaxy.diplomacy_badge_nap'),
                            default => null,
                        };
                        $diplomacyLabel = match ($rawStatus) {
                            AllianceRelation::TYPE_WAR => __('t_ingame.galaxy.diplomacy_status_war'),
                            AllianceRelation::TYPE_ALLIED => __('t_ingame.galaxy.diplomacy_status_allied'),
                            AllianceRelation::TYPE_NAP => __('t_ingame.galaxy.diplomacy_status_nap'),
                            default => null,
                        };
                        $diplomacyLink = $rawStatus === AllianceRelation::TYPE_WAR
                            ? route('wars.index')
                            : route('alliance.index');
                    }
                }

                $allianceData = [
                    'available' => true,
                    'allianceId' => $alliance->id,
                    'allianceTag' => $allianceTag,
                    'allianceName' => $allianceName,
                    'memberCount' => $memberCount,
                    'highscoreLink' => route('highscore.index', ['category' => 2, 'page' => $allianceHighscorePage]),
                    'highscoreTitle' => (string)$highscoreRank,
                    'infoPageLink' => route('alliance.index'),
                    'infoPageTitle' => __('t_ingame.galaxy.alliance_page'),
                    'diplomacyStatus' => $diplomacyStatus,
                    'diplomacyBadge' => $diplomacyBadge,
                    'diplomacyLabel' => $diplomacyLabel,
                    'diplomacyLink' => $diplomacyLink,
                    // Alliance class not implemented yet
                    'allianceClassName' => null,
                    'allianceClassCss' => null,
                    // Application link - show if alliance is open and player is not in an alliance
                    'applicationLink' => (!$this->playerService->getUser()->alliance_id && $alliance->is_open)
                        ? route('alliance.index', ['alliance_id' => $alliance->id])
                        : null,
                    'applicationTitle' => (!$this->playerService->getUser()->alliance_id && $alliance->is_open)
                        ? __('t_ingame.galaxy.apply')
                        : null,
                ];
            }
        }

        $planetIntel = $this->buildTargetIntel($galaxy, $system, $position, PlanetType::Planet->value, $isForeignPlayer);

        return [
            'actions' => [
                'alliance' => $allianceData ?? [
                    'available' => false,
                ],
                'buddies' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => 'javascript:void(0);',
                    'title' => __('t_buddies.ui.buddy_request_to_player'),
                    'playerName' => $player->getUsername(),
                ],
                'ignore' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => 'javascript:void(0);',
                    'title' => __('t_buddies.ui.ignore_player_title'),
                    'playerName' => $player->getUsername(),
                ],
                'support' => [
                    'available' => $isTargetAdmin,
                    'playerId' => $player->getId(),
                    'link' => 'javascript:void(0);', // TODO: Implement proper support contact link when messaging system is ready
                    'title' => __('t_ingame.galaxy.contact_support'),
                    'playerName' => $player->getUsername(),
                ],
                'highscore' => [
                    'available' => $playerRank !== null,
                    'rank' => $playerRank,
                    'title' => __('t_ingame.galaxy.ranking'),
                    'link' => route('highscore.index', ['category' => 1, 'page' => $highscorePage]),
                ],
                'profile' => [
                    'available' => true,
                    'title' => __('t_ingame.profile.view_dossier'),
                    'link' => route('profile.show', ['userId' => $player->getId()]),
                ],
                'simulate' => [
                    'available' => $planetIntel['simulateAvailable'],
                    'title' => $planetIntel['simulateTitle'],
                    'link' => $planetIntel['simulateLink'],
                    'hasSpyReport' => $planetIntel['hasSpyReport'],
                    'spyReportId' => $planetIntel['spyReportId'],
                ],
                'flightCalc' => [
                    'available' => true,
                    'title' => $planetIntel['flightCalcTitle'],
                    'link' => $planetIntel['flightCalcLink'],
                ],
                'intelBoard' => [
                    'available' => $planetIntel['hasSpyReport'],
                    'title' => $planetIntel['intelBoardTitle'],
                    'link' => $planetIntel['intelBoardLink'],
                    'scanAgeShort' => $planetIntel['scanAgeShort'],
                    'scanIsStale' => $planetIntel['scanIsStale'],
                    'scanSource' => $planetIntel['spySource'],
                    'scanBadgeLabel' => $planetIntel['scanBadgeLabel'],
                    'scanBadgeTitle' => $planetIntel['scanBadgeTitle'],
                ],
                'message' => [
                    'available' => $isForeignPlayer && !$isTargetAdmin,
                    'disabledChatBar' => false,
                    'title' => __('t_ingame.highscore.write_message'),
                    'link' => 'javascript:void(0);',
                    'playerId' => $player->getId(),
                ],
            ],
            'playerId' => $player->getId(),
            'playerName' => $player->getUsername(),
            'isAdmin' => $player->isAdmin(),
            'isInactive' => $player->isInactive(),
            'isLongInactive' => $player->isLongInactive(),
            'isNewbie' => $player->isNewbie($this->playerService),
            'isStrong' => $player->isStrong($this->playerService),
            'isOnVacation' => $player->isInVacationMode(),
            'allianceId' => $alliance?->id,
            'allianceTag' => $allianceTag,
            'allianceName' => $allianceName,
            'isAllianceMember' => $alliance !== null && $player->getUser()->alliance_id === $this->playerService->getUser()->alliance_id,
            'diplomacyStatus' => $diplomacyStatus,
            'diplomacyBadge' => $diplomacyBadge,
            'diplomacyLabel' => $diplomacyLabel,
            'diplomacyLink' => $diplomacyLink,

            'isBanned' => $player->isBanned(),
            // Not implemented yet:
            //'isHonorableTarget' => $player->isHonorableTarget(),
            //'isOutlaw' => $player->isOutlaw(),
        ];
    }

    /**
     * Load the viewer's most recent accessible espionage report (personal owned or active non-expired
     * alliance-shared) per planet/moon in the viewed system.
     *
     * @return array<string, array{id: int, created_at_ts: int, source: string}> Map of "{position}:{planet_type}" => report meta
     */
    private function loadEspionageReportMap(int $viewerUserId, int|null $viewerAllianceId, int $galaxy, int $system): array
    {
        $rows = EspionageReport::query()
            ->join('messages', 'messages.espionage_report_id', '=', 'espionage_reports.id')
            ->where('messages.user_id', $viewerUserId)
            ->where('espionage_reports.planet_galaxy', $galaxy)
            ->where('espionage_reports.planet_system', $system)
            ->orderByDesc('espionage_reports.id')
            ->get([
                'espionage_reports.id',
                'espionage_reports.planet_position',
                'espionage_reports.planet_type',
                'espionage_reports.created_at',
            ]);

        $map = [];
        foreach ($rows as $row) {
            $key = $row->planet_position . ':' . $row->planet_type;
            if (!isset($map[$key])) {
                $createdTs = $row->created_at !== null
                    ? (int)$row->created_at->timestamp
                    : (int)Date::now()->timestamp;
                $map[$key] = [
                    'id' => (int)$row->id,
                    'created_at_ts' => $createdTs,
                    'source' => 'personal',
                ];
            }
        }

        if ($viewerAllianceId !== null && $viewerAllianceId > 0) {
            $sharedRows = EspionageReport::query()
                ->join('alliance_shared_intels', 'alliance_shared_intels.espionage_report_id', '=', 'espionage_reports.id')
                ->where('alliance_shared_intels.alliance_id', $viewerAllianceId)
                ->where('alliance_shared_intels.expires_at', '>', Date::now())
                ->where('espionage_reports.planet_galaxy', $galaxy)
                ->where('espionage_reports.planet_system', $system)
                ->orderByDesc('espionage_reports.id')
                ->get([
                    'espionage_reports.id',
                    'espionage_reports.planet_position',
                    'espionage_reports.planet_type',
                    'espionage_reports.created_at',
                ]);

            foreach ($sharedRows as $sharedRow) {
                $key = $sharedRow->planet_position . ':' . $sharedRow->planet_type;
                $sharedTs = $sharedRow->created_at !== null
                    ? (int)$sharedRow->created_at->timestamp
                    : (int)Date::now()->timestamp;

                // Use active alliance shared scan when no personal scan exists or when it is strictly newer.
                if (!isset($map[$key]) || $sharedTs > $map[$key]['created_at_ts']) {
                    $map[$key] = [
                        'id' => (int)$sharedRow->id,
                        'created_at_ts' => $sharedTs,
                        'source' => 'alliance',
                    ];
                }
            }
        }

        return $map;
    }

    /**
     * Build quick target intelligence shortcuts (Combat Simulator + Flight Calculator + Open in Intel Board
     * + scan age freshness pill) for a planet or moon.
     *
     * @return array{
     *     flightCalcLink: string,
     *     flightCalcTitle: string,
     *     simulateAvailable: bool,
     *     simulateLink: string|null,
     *     simulateTitle: string|null,
     *     hasSpyReport: bool,
     *     spyReportId: int|null,
     *     spySource: string|null,
     *     scanAgeSeconds: int|null,
     *     scanAgeShort: string|null,
     *     scanIsStale: bool,
     *     scanBadgeLabel: string|null,
     *     scanBadgeTitle: string|null,
     *     intelBoardLink: string|null,
     *     intelBoardTitle: string|null
     * }
     */
    private function buildTargetIntel(int $galaxy, int $system, int $position, int $planetType, bool $isForeignPlayer): array
    {
        $reportMeta = $isForeignPlayer
            ? ($this->espionageReportMap[$position . ':' . $planetType] ?? null)
            : null;
        $spyReportId = $reportMeta !== null ? $reportMeta['id'] : null;

        $defaultMission = $isForeignPlayer ? 1 : 3;
        $flightCalcLink = route('fleet.calculator.index', [
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => $position,
            'type' => $planetType,
            'mission' => $defaultMission,
        ]);

        $simulateLink = null;
        $simulateTitle = null;
        $spySource = null;
        $scanAgeSeconds = null;
        $scanAgeShort = null;
        $scanIsStale = false;
        $scanBadgeLabel = null;
        $scanBadgeTitle = null;
        $intelBoardLink = null;
        $intelBoardTitle = null;

        if ($isForeignPlayer) {
            $simulateLink = $spyReportId !== null
                ? route('simulator.index', ['espionage_report' => $spyReportId])
                : route('simulator.index');
            $simulateTitle = $spyReportId !== null
                ? (string)__('t_ingame.galaxy.action_simulate_spy')
                : (string)__('t_ingame.galaxy.action_simulate');

            if ($reportMeta !== null) {
                $nowTs = (int)Date::now()->timestamp;
                $scanAgeSeconds = max(0, $nowTs - $reportMeta['created_at_ts']);
                $scanAgeShort = $this->formatScanAgeShort($scanAgeSeconds);
                $scanIsStale = $scanAgeSeconds >= EspionageIntelService::STALE_AGE_SECONDS;
                $spySource = $reportMeta['source'];
                $scanBadgeLabel = $scanIsStale
                    ? (string)__('t_ingame.galaxy.scan_badge_stale', ['age' => $scanAgeShort])
                    : $scanAgeShort;

                $scannedUtc = Date::createFromTimestamp($reportMeta['created_at_ts'], 'UTC')->format('Y-m-d H:i') . ' UTC';
                $titleKey = $spySource === 'alliance'
                    ? 't_ingame.galaxy.scan_badge_title_alliance'
                    : 't_ingame.galaxy.scan_badge_title_personal';
                $scanBadgeTitle = (string)__($titleKey, [
                    'age' => $scanAgeShort,
                    'utc' => $scannedUtc,
                ]);

                $coords = $galaxy . ':' . $system . ':' . $position;
                $intelBoardLink = $spySource === 'alliance'
                    ? route('intel.index', ['scope' => EspionageIntelService::SCOPE_ALLIANCE, 'search' => $coords])
                    : route('intel.index', ['search' => $coords]);
                $intelBoardTitle = (string)__('t_ingame.galaxy.action_open_intel');
            }
        }

        return [
            'flightCalcLink' => $flightCalcLink,
            'flightCalcTitle' => (string)__('t_ingame.galaxy.action_flight_calc'),
            'simulateAvailable' => $isForeignPlayer,
            'simulateLink' => $simulateLink,
            'simulateTitle' => $simulateTitle,
            'hasSpyReport' => $spyReportId !== null,
            'spyReportId' => $spyReportId,
            'spySource' => $spySource,
            'scanAgeSeconds' => $scanAgeSeconds,
            'scanAgeShort' => $scanAgeShort,
            'scanIsStale' => $scanIsStale,
            'scanBadgeLabel' => $scanBadgeLabel,
            'scanBadgeTitle' => $scanBadgeTitle,
            'intelBoardLink' => $intelBoardLink,
            'intelBoardTitle' => $intelBoardTitle,
        ];
    }

    /**
     * Format a scan age in seconds into a compact badge string (e.g. "<1m", "15m", "4h", "2d").
     */
    private function formatScanAgeShort(int $ageSeconds): string
    {
        if ($ageSeconds < 60) {
            return '<1m';
        }
        if ($ageSeconds < 3600) {
            return intdiv($ageSeconds, 60) . 'm';
        }
        if ($ageSeconds < 86400) {
            return intdiv($ageSeconds, 3600) . 'h';
        }

        return intdiv($ageSeconds, 86400) . 'd';
    }

    /**
     * Creates a row for an empty space in the galaxy view.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return array<string, mixed>
     */
    private function createEmptySpaceRow(int $galaxy, int $system, int $position): array
    {
        $planet_description = $this->planetServiceFactory->getPlanetDescription(new Coordinate($galaxy, $system, $position));
        $has_colonize_ship = $this->playerService->planets->current()->getObjectAmount('colony_ship') > 0;
        $colonize_ship_message = "<br><div><img src='/img/galaxy/activity.gif' />" . __('t_galaxy.mission.colonize.no_ship') . "</div>";

        $astrophysicsLevel = $this->playerService->getResearchLevel('astrophysics');
        $canColonizePosition = $this->playerService->canColonizePosition($position);
        $usedFleetSlots = $this->playerService->getFleetSlotsInUse();
        $maximumFleetSlots = $this->playerService->getFleetSlotsMax();
        $canFly = $usedFleetSlots < $maximumFleetSlots;
        $hasAdmiral = $this->playerService->hasAdmiral();

        $description = __('t_galaxy.mission.colonize.name') . "<br>{$planet_description}";
        if (!$has_colonize_ship) {
            $description .= $colonize_ship_message;
        }
        if ($astrophysicsLevel === 0 || !$canColonizePosition) {
            $description .= '<br>' . __('t_ingame.galaxy.astro_required');
        }
        if (!$canFly) {
            $description .= '<br>' . __('t_ingame.fleet.no_free_slots');
            if (!$hasAdmiral) {
                $description .= '<br>' . __('t_ingame.galaxy.hire_admiral');
            }
        }

        $canColonize = $has_colonize_ship
            && $astrophysicsLevel > 0
            && $canColonizePosition
            && $canFly;

        // Check if the current planet already has a pending move.
        $planetMoveService = app(PlanetMoveService::class);
        $activeMove = $planetMoveService->getActiveMoveForPlanet($this->playerService->planets->current());
        $planetMovePossible = $activeMove === null;

        $missions_available = [
            [
                'missionType' => 0,
                'planetMovePossible' => $planetMovePossible,
                'moveAction' => 'prepareMove',
                'moveLink' => route('planetMove.move'),
                'galaxyLink' => route('galaxy.index', ['galaxy' => $galaxy, 'system' => $system]),
                'title' => __('t_ingame.galaxy.relocate_action')
            ],
            [
                'missionType' => 7,
                'link' => $canColonize ? "/fleet?galaxy={$galaxy}&system={$system}&position={$position}&type=1&mission=7" : '#',
                'description' => $description,
            ]
        ];

        return [
            'actions' => [],
            'availableMissions' => $missions_available,
            'galaxy' => $galaxy,
            'planets' => [],
            'player' => [
                'playerId' => 99999,
                'playerName' => __('t_ingame.fleet.deep_space')
            ],
            'playerId' => 99999,
            'playerName' => __('t_ingame.fleet.deep_space'),
            'position' => $position,
            'positionFilters' => 'empty_filter',
            'system' => $system
        ];
    }

    /**
     * Creates a row for the expedition position (16) with debris field if it exists.
     * Only visible to Discoverer class.
     *
     * @param int $galaxy
     * @param int $system
     * @param int $position
     * @return array<string, mixed>
     */
    private function createExpeditionDebrisRow(int $galaxy, int $system, int $position): array
    {
        // Check if there's a debris field at position 16
        $debrisField = app(DebrisFieldService::class);
        $debrisFieldExists = $debrisField->loadForCoordinates(new Coordinate($galaxy, $system, $position));

        // For expedition debris (position 16), the JavaScript expects 'planets' to be a single debris field object,
        // not an array. This is different from normal positions where 'planets' is an array.
        $debrisFieldObject = null;
        if ($debrisFieldExists && $debrisField->getResources()->any()) {
            $debrisFieldObject = $this->createDebrisFieldArray($debrisField);
        }

        return [
            'actions' => [],
            'availableMissions' => [],
            'galaxy' => $galaxy,
            'planets' => $debrisFieldObject,
            'player' => [
                'playerId' => 99999,
                'playerName' => __('t_ingame.fleet.deep_space')
            ],
            'playerId' => 99999,
            'playerName' => __('t_ingame.fleet.deep_space'),
            'position' => $position,
            'positionFilters' => 'expedition_debris',
            'system' => $system
        ];
    }

    /**
     * Handles AJAX requests for the galaxy view.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @param PhalanxService $phalanxService
     * @return JsonResponse
     */
    public function ajax(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, PhalanxService $phalanxService): JsonResponse
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        if ($player->isInVacationMode()) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.vacation_error'),
            ], 403);
        }

        $planet = $player->planets->current();
        $galaxy = $request->input('galaxy');
        $system = $request->input('system');
        $galaxyContent = $this->getGalaxyArray($galaxy, $system, $player, $planetServiceFactory, $phalanxService);
        $slotsColonized = $this->calculateColonizedSlots($galaxyContent);

        // Check if current planet is a moon with sensor phalanx
        $can_system_phalanx = false;
        if ($planet->isMoon()) {
            $phalanx_level = $planet->getObjectLevel('sensor_phalanx');
            $can_system_phalanx = $phalanx_level > 0;
        }

        $usedFleetSlots = $player->getFleetSlotsInUse();
        $maximumFleetSlots = $player->getFleetSlotsMax();
        $defaultProbeCount = max(1, $player->getEspionageProbesAmount());
        $espionageTechLevel = $player->getResearchLevel('espionage_technology');
        $sweepTargets = $this->buildSystemSweepTargets($galaxyContent, $player->getId());
        $sweepInactiveCount = 0;
        $sweepUnscoutedCount = 0;
        foreach ($sweepTargets as $sweepTarget) {
            if ($sweepTarget['isInactive']) {
                $sweepInactiveCount++;
            }
            if ($sweepTarget['isUnscouted']) {
                $sweepUnscoutedCount++;
            }
        }

        return response()->json([
            'components' => [],
            'filterSettings' => [],
            'lifeformEnabled' => false,
            'newAjaxToken' => csrf_token(),
            'reservedPositions' => $this->getReservedPositions($galaxy, $system),
            'success' => true,
            'system' => [
                'availableMissiles' => $planet->getObjectAmount('interplanetary_missile'),
                'availablePathfinders' => $planet->getObjectAmount('pathfinder'),
                'availableProbes' => $planet->getObjectAmount('espionage_probe'),
                'availableRecyclers' => $planet->getObjectAmount('recycler'),
                'canColonize' => $player->getResearchLevel('astrophysics') > 0,
                'canExpedition' => true,
                'canFly' => $usedFleetSlots < $maximumFleetSlots,
                'canSendSystemDiscovery' => true,
                'canSwitchGalaxy' => true,
                'canSystemEspionage' => false,
                'canSystemPhalanx' => $can_system_phalanx,
                'currentPlanetId' => $planet->getPlanetId(),
                'deuteriumInDebris' => true,
                'espionageTechLevel' => $espionageTechLevel,
                'galaxy' => $galaxy,
                'system' => $system,
                'galaxyContent' => $galaxyContent,
                'hasAdmiral' => $player->hasAdmiral(),
                'hasBirthdayPlanet' => false,
                'isOutlaw' => false,
                'maximumFleetSlots' => $maximumFleetSlots,
                'playerId' => $player->getId(),
                'settingsProbeCount' => $defaultProbeCount,
                'showOutlawWarning' => true,
                'slotsColonized' => $slotsColonized,
                'sweepSummary' => [
                    'total' => count($sweepTargets),
                    'inactiveCount' => $sweepInactiveCount,
                    'unscoutedCount' => $sweepUnscoutedCount,
                    'probesPerMission' => $defaultProbeCount,
                    'sweepMode' => UserPreferencesService::getGalaxySweepMode($player->getUser()),
                    'canEspionage' => $espionageTechLevel > 0,
                ],
                'sweepTargets' => $sweepTargets,
                'switchGalaxyDeuteriumCosts' => 10,
                'toGalaxyLink' => route('galaxy.index', ['galaxy' => $galaxy, 'system' => $system]),
                'usedFleetSlots' => $usedFleetSlots,
            ],
        ]);
    }

    /**
     * Persist the commander's preferred Galaxy Quick-Spy System Sweep target filter mode.
     *
     * @param Request $request
     * @param PlayerService $player
     * @return JsonResponse
     */
    public function updateSweepMode(Request $request, PlayerService $player): JsonResponse
    {
        $rawMode = $request->input('mode');
        $mode = is_string($rawMode) ? trim($rawMode) : '';

        if (!UserPreferencesService::isValidGalaxySweepMode($mode)) {
            return response()->json([
                'success' => false,
                'message' => (string)__('t_ingame.galaxy.sweep_mode_invalid'),
                'newAjaxToken' => csrf_token(),
            ], 422);
        }

        $saved = UserPreferencesService::setGalaxySweepMode($player->getUser(), $mode);

        $modeLabel = match ($saved) {
            'inactive' => (string)__('t_ingame.galaxy.sweep_mode_inactive'),
            'unscouted' => (string)__('t_ingame.galaxy.sweep_mode_unscouted'),
            default => (string)__('t_ingame.galaxy.sweep_mode_both'),
        };

        return response()->json([
            'success' => true,
            'mode' => $saved,
            'message' => (string)__('t_ingame.galaxy.sweep_mode_saved', ['mode' => $modeLabel]),
            'newAjaxToken' => csrf_token(),
        ]);
    }

    /**
     * Build the ordered list of eligible inactive or unscouted planet targets for the
     * Galaxy Quick-Spy System Sweep in the currently viewed system.
     *
     * Skips own planets, destroyed planets, admins, vacation mode, noob/strong protected players,
     * alliance teammates, buddies, and Allied/NAP diplomatic partners.
     *
     * @param array<int, array<string, mixed>> $galaxyContent
     * @param int $viewerUserId
     * @return array<int, array{
     *     galaxy: int,
     *     system: int,
     *     position: int,
     *     type: int,
     *     coords: string,
     *     planetName: string,
     *     playerName: string,
     *     isInactive: bool,
     *     isUnscouted: bool
     * }>
     */
    private function buildSystemSweepTargets(array $galaxyContent, int $viewerUserId): array
    {
        $targets = [];

        foreach ($galaxyContent as $row) {
            $position = (int)($row['position'] ?? 0);
            if ($position < 1 || $position > 15) {
                continue;
            }

            $planets = $row['planets'] ?? [];
            if (!is_array($planets) || $planets === []) {
                continue;
            }

            $planetObj = null;
            foreach ($planets as $spaceObj) {
                if (is_array($spaceObj) && (int)($spaceObj['planetType'] ?? 0) === PlanetType::Planet->value) {
                    $planetObj = $spaceObj;
                    break;
                }
            }

            if ($planetObj === null || !empty($planetObj['isDestroyed'])) {
                continue;
            }

            $rowPlayer = is_array($row['player'] ?? null) ? $row['player'] : [];
            $targetPlayerId = (int)($rowPlayer['playerId'] ?? 0);
            if ($targetPlayerId <= 0 || $targetPlayerId === $viewerUserId || $targetPlayerId === 99999) {
                continue;
            }

            if (
                !empty($rowPlayer['isAdmin'])
                || !empty($rowPlayer['isOnVacation'])
                || !empty($rowPlayer['isNewbie'])
                || !empty($rowPlayer['isStrong'])
                || !empty($rowPlayer['isAllianceMember'])
                || !empty($rowPlayer['isBuddy'])
            ) {
                continue;
            }

            $diplomacyStatus = $rowPlayer['diplomacyStatus'] ?? null;
            if (in_array($diplomacyStatus, [AllianceRelation::TYPE_ALLIED, AllianceRelation::TYPE_NAP], true)) {
                continue;
            }

            $isInactive = !empty($rowPlayer['isInactive']) || !empty($rowPlayer['isLongInactive']);
            $intel = is_array($planetObj['intel'] ?? null) ? $planetObj['intel'] : [];
            $isUnscouted = empty($intel['hasSpyReport']);

            if (!$isInactive && !$isUnscouted) {
                continue;
            }

            $rowGalaxy = (int)($row['galaxy'] ?? 0);
            $rowSystem = (int)($row['system'] ?? 0);

            $targets[] = [
                'galaxy' => $rowGalaxy,
                'system' => $rowSystem,
                'position' => $position,
                'type' => PlanetType::Planet->value,
                'coords' => $rowGalaxy . ':' . $rowSystem . ':' . $position,
                'planetName' => (string)($planetObj['planetName'] ?? ''),
                'playerName' => (string)($rowPlayer['playerName'] ?? ''),
                'isInactive' => $isInactive,
                'isUnscouted' => $isUnscouted,
            ];
        }

        return $targets;
    }

    /**
     * Get the activity status of the planet based on the last update time.
     *
     * @param PlanetService $planet
     * @return array{
     *     idleTime: int|null,
     *     showActivity: int|bool,
     *     showMinutes: bool
     * }
     */
    private function getPlanetActivityStatus(PlanetService $planet): array
    {
        $lastActivity = $planet->getMinutesSinceLastUpdate();

        $result = [
            'showMinutes' => UserPreferencesService::get($this->playerService->getUser(), 'showActivityMinutes') === 1,
        ];

        if ($lastActivity > 60) {
            $result['idleTime'] = null;
            $result['showActivity'] = false;
        } elseif ($lastActivity >= 15) {
            $result['idleTime'] = $lastActivity;
            $result['showActivity'] = 60;
        } else {
            $result['idleTime'] = null;
            $result['showActivity'] = 15;
        }

        return $result;
    }

    /**
     * Calculate the number of colonized slots in the galaxy.
     *
     * @param array<int, array<string, mixed>> $galaxyContent
     * @return int
     */
    private function calculateColonizedSlots(array $galaxyContent): int
    {
        $slotsColonized = 0;

        foreach ($galaxyContent as $record) {
            if (!empty($record['planets'])) {
                $activePlanets = array_filter($record['planets'], function ($planet) {
                    return empty($planet['isDestroyed']) && !empty($planet['playerId']);
                });
                $slotsColonized += count($activePlanets);
            }
        }

        return $slotsColonized;
    }

    /**
     * Get reserved positions for a galaxy+system (positions with pending planet moves).
     *
     * @param int $galaxy
     * @param int $system
     * @return array<int, array<string, mixed>>
     */
    private function getReservedPositions(int $galaxy, int $system): array
    {
        $planetMoveService = app(PlanetMoveService::class);
        $activeMoves = $planetMoveService->getActiveMovesForSystem($galaxy, $system);

        $reserved = [];
        foreach ($activeMoves as $move) {
            $planet = Planet::find($move->planet_id);
            $reserved[$move->target_position] = [
                'isReserved' => true,
                'user_id' => $planet?->user_id,
                'cooldown' => max(0, $move->time_arrive - time()),
            ];
        }

        return $reserved;
    }

    /**
     * Shows the missile attack overlay.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @return View
     */
    public function missileAttackOverlay(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, SettingsService $settingsService): View
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Get target coordinates from request
        $galaxy = (int)$request->input('galaxy');
        $system = (int)$request->input('system');
        $position = (int)$request->input('position');
        $type = (int)$request->input('type', PlanetType::Planet->value);

        $data = [
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => $position,
            'type' => $type,
            'target_coords' => "$galaxy:$system:$position",
            'target_planet_name' => '',
            'target_player_name' => '',
            'available_missiles' => 0,
            'missile_range' => 0,
            'target_abm_count' => 0,
            'error' => null,
        ];

        // Get current planet and missile info
        $currentPlanet = $player->planets->current();
        $data['available_missiles'] = $currentPlanet->getObjectAmount('interplanetary_missile');
        $data['missile_range'] = $player->getMissileRange();

        // Load target planet
        $targetCoordinate = new Coordinate($galaxy, $system, $position);
        $targetPlanetType = PlanetType::from($type);
        $targetPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetPlanetType);

        if ($targetPlanet === null) {
            $data['error'] = __('Target planet does not exist');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Check if target is own planet
        if ($currentPlanet->getPlayer()?->equals($targetPlanet->getPlayer())) {
            $data['error'] = __('You cannot attack your own planet');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Check if target is within range
        $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);
        if ($distance > $data['missile_range']) {
            $data['error'] = __('Target is out of missile range');
            return view('ingame.galaxy.missileattack', $data);
        }

        // Get target info
        $data['target_planet_name'] = $targetPlanet->getPlanetName();
        $data['target_player_name'] = $targetPlanet->getPlayer()?->getUsername() ?? '';

        // Get ABM count for warning
        $targetAbmCount = $targetPlanet->getObjectAmount('anti_ballistic_missile');

        // If target is a moon, also count parent planet's ABMs
        if ($targetPlanet->isMoon()) {
            $parentPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, PlanetType::Planet);
            if ($parentPlanet !== null) {
                $targetAbmCount += $parentPlanet->getObjectAmount('anti_ballistic_missile');
            }
        }

        $data['target_abm_count'] = $targetAbmCount;

        // Calculate flight time: (30 + 60 × distance) / fleet_speed_war seconds
        $universeSpeed = max(1, $settingsService->fleetSpeedWar());
        $flightTime = max(1, (int)((30 + 60 * $distance) / $universeSpeed));
        $arrivalTime = time() + $flightTime;

        $data['flight_duration'] = $flightTime;
        $data['flight_duration_formatted'] = AppUtil::formatTimeDuration($flightTime);
        $data['arrival_time'] = date('d.m.y H:i:s', $arrivalTime);

        return view('ingame.galaxy.missileattack', $data);
    }

    /**
     * Handles missile attack submission.
     *
     * @param Request $request
     * @param PlayerService $player
     * @param PlanetServiceFactory $planetServiceFactory
     * @return JsonResponse
     */
    public function missileAttack(Request $request, PlayerService $player, PlanetServiceFactory $planetServiceFactory, SettingsService $settingsService): JsonResponse
    {
        $this->playerService = $player;
        $this->planetServiceFactory = $planetServiceFactory;

        // Validate input
        $validated = $request->validate([
            'galaxy' => 'required|integer|min:1',
            'system' => 'required|integer|min:1',
            'position' => 'required|integer|min:1|max:15',
            'type' => 'required|integer',
            'missile_count' => 'required|integer|min:0',
            'target_priority' => 'required|integer|min:0|max:7',
        ]);

        $galaxy = $validated['galaxy'];
        $system = $validated['system'];
        $position = $validated['position'];
        $type = $validated['type'];
        $missileCount = $validated['missile_count'];
        $targetPriority = $validated['target_priority'];

        // Get current planet
        $currentPlanet = $player->planets->current();

        // Check if player has enough missiles
        $availableMissiles = $currentPlanet->getObjectAmount('interplanetary_missile');
        if ($missileCount === 0 || $availableMissiles === 0) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.insufficient_range'),
                'close_overlay' => true,
            ], 400);
        }
        if ($missileCount > $availableMissiles) {
            return response()->json([
                'success' => false,
                'error' => __('t_ingame.galaxy.not_enough_missiles'),
            ], 400);
        }

        // Load target planet
        $targetCoordinate = new Coordinate($galaxy, $system, $position);
        $targetPlanetType = PlanetType::from($type);
        $targetPlanet = $planetServiceFactory->makeForCoordinate($targetCoordinate, true, $targetPlanetType);

        if ($targetPlanet === null) {
            return response()->json([
                'success' => false,
                'error' => __('Target planet does not exist'),
            ], 400);
        }

        // Check if target is own planet
        if ($currentPlanet->getPlayer()?->equals($targetPlanet->getPlayer())) {
            return response()->json([
                'success' => false,
                'error' => __('You cannot attack your own planet'),
            ], 403);
        }

        // Check range
        $missileRange = $player->getMissileRange();
        $distance = $this->calculateSystemDistance($currentPlanet->getPlanetCoordinates(), $targetCoordinate);
        if ($distance > $missileRange) {
            return response()->json([
                'success' => false,
                'error' => __('Target is out of missile range'),
            ], 400);
        }

        // Calculate flight time: (30 + 60 × distance) / fleet_speed_war seconds
        $universeSpeed = max(1, $settingsService->fleetSpeedWar());
        $flightTime = max(1, (int)((30 + 60 * $distance) / $universeSpeed));

        // Create fleet mission
        $mission = new FleetMission();
        $mission->user_id = $player->getId();
        $mission->planet_id_from = $currentPlanet->getPlanetId();
        $mission->planet_id_to = $targetPlanet->getPlanetId();
        $mission->galaxy_from = $currentPlanet->getPlanetCoordinates()->galaxy;
        $mission->system_from = $currentPlanet->getPlanetCoordinates()->system;
        $mission->position_from = $currentPlanet->getPlanetCoordinates()->position;
        $mission->galaxy_to = $galaxy;
        $mission->system_to = $system;
        $mission->position_to = $position;
        $mission->type_from = $currentPlanet->getPlanetType()->value;
        $mission->type_to = $type;
        $mission->mission_type = 10; // Missile attack mission
        $mission->time_departure = time();
        $mission->time_arrival = time() + $flightTime;
        $mission->canceled = 0;
        $mission->processed = 0;

        // Store missile count and priority in dedicated columns
        $mission->interplanetary_missile = $missileCount;
        $mission->target_priority = $targetPriority;

        // Save mission
        $mission->save();

        // Remove missiles from planet
        $currentPlanet->removeUnit('interplanetary_missile', $missileCount);
        $currentPlanet->save();

        Log::info('Missile Attack Launched', [
            'player_id' => $player->getId(),
            'mission_id' => $mission->id,
            'from' => $currentPlanet->getPlanetCoordinates()->asString(),
            'to' => "$galaxy:$system:$position",
            'missile_count' => $missileCount,
            'target_priority' => $targetPriority,
            'flight_time' => $flightTime,
        ]);

        return response()->json([
            'success' => true,
            'message' => __('Missiles launched successfully!'),
            'mission_id' => $mission->id,
            'arrival_time' => $mission->time_arrival,
        ]);
    }

    /**
     * Calculate distance in systems between two coordinates.
     *
     * @param Coordinate $from
     * @param Coordinate $to
     * @return int
     */
    private function calculateSystemDistance(Coordinate $from, Coordinate $to): int
    {
        // In the same galaxy and system = 0 distance
        if ($from->galaxy === $to->galaxy && $from->system === $to->system) {
            return 0;
        }

        // Different galaxy = not allowed (missiles can't cross galaxies)
        if ($from->galaxy !== $to->galaxy) {
            return PHP_INT_MAX; // Return very large number to make it out of range
        }

        // Same galaxy, different system
        return abs($from->system - $to->system);
    }
}
