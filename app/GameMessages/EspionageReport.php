<?php

namespace OGame\GameMessages;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\URL;
use OGame\GameMessages\Abstracts\GameMessage;
use OGame\Models\Alliance;
use OGame\Models\AllianceSharedIntel;
use OGame\Models\Enums\PlanetType;
use OGame\Models\EspionageReport as EspionageReportModel;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\EspionageIntelService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\RaidWavePlannerService;
use OGame\ViewModels\UnitViewModel;

class EspionageReport extends GameMessage
{
    /**
     * @var EspionageReportModel|null The espionage report model from database.
     */
    private EspionageReportModel|null $espionageReportModel = null;

    /**
     * @var bool|null Cached alliance-shared status for this report and viewer.
     */
    private bool|null $isSharedAllianceCache = null;

    /**
     * @var array<string, int|string>|null Cached triage attributes for the Messages filter bar.
     */
    private array|null $triageAttributesCache = null;

    protected function initialize(): void
    {
        $this->key = 'espionage_report';
        $this->params = [];
        $this->tab = 'fleets';
        $this->subtab = 'espionage';
    }

    /**
     * Load espionage report model from database. If already loaded, return the cached model.
     *
     * @return EspionageReportModel
     */
    private function loadEspionageReportModel(): EspionageReportModel
    {
        if ($this->espionageReportModel !== null) {
            // Already loaded.
            return $this->espionageReportModel;
        }

        // Load espionage report model from database associated with the message.
        $espionageReport = EspionageReportModel::where('id', $this->message->espionage_report_id)->first();
        if ($espionageReport === null) {
            // If espionage report is not found, we use an empty model. This is for testing purposes.
            $this->espionageReportModel = new EspionageReportModel();
        } else {
            $this->espionageReportModel = $espionageReport;
        }

        return $this->espionageReportModel;
    }

    /**
     * Check and cache whether this espionage report is actively shared with the viewer's alliance.
     */
    private function isSharedWithViewerAlliance(EspionageReportModel $espionageReportModel, PlayerService|null $viewer): bool
    {
        if ($this->isSharedAllianceCache !== null) {
            return $this->isSharedAllianceCache;
        }

        $viewerAllianceId = $viewer !== null ? (int)($viewer->getUser()->alliance_id ?? 0) : 0;
        $canShareAlliance = $viewerAllianceId > 0 && !empty($espionageReportModel->id);

        $this->isSharedAllianceCache = $canShareAlliance
            && AllianceSharedIntel::query()
                ->where('alliance_id', $viewerAllianceId)
                ->where('espionage_report_id', $espionageReportModel->id)
                ->where('expires_at', '>', Date::now())
                ->exists();

        return $this->isSharedAllianceCache;
    }

    /**
     * @inheritdoc
     */
    public function getTriageAttributes(): array
    {
        if ($this->triageAttributesCache !== null) {
            return $this->triageAttributesCache;
        }

        $espionageReportModel = $this->loadEspionageReportModel();
        if (empty($espionageReportModel->id)) {
            $this->triageAttributesCache = [];
            return $this->triageAttributesCache;
        }

        $viewer = $this->message->user_id > 0 ? $this->playerServiceFactory->make($this->message->user_id) : null;
        $characterClassService = app(CharacterClassService::class);
        $lootPercentage = $viewer !== null
            ? (int)round($characterClassService->getInactiveLootPercentage($viewer->getUser()) * 100)
            : 50;
        $lootFactor = $lootPercentage / 100;

        $metal = max(0, (float)($espionageReportModel->resources['metal'] ?? 0));
        $crystal = max(0, (float)($espionageReportModel->resources['crystal'] ?? 0));
        $deuterium = max(0, (float)($espionageReportModel->resources['deuterium'] ?? 0));
        $lootTotal = (int)(
            floor($metal * $lootFactor)
            + floor($crystal * $lootFactor)
            + floor($deuterium * $lootFactor)
        );

        $debrisTotal = 0;
        if ($espionageReportModel->debris !== null) {
            $debrisTotal = (int)floor(
                max(0, (float)($espionageReportModel->debris['metal'] ?? 0))
                + max(0, (float)($espionageReportModel->debris['crystal'] ?? 0))
                + max(0, (float)($espionageReportModel->debris['deuterium'] ?? 0))
            );
        }

        $isUndefended = false;
        if ($espionageReportModel->ships !== null && $espionageReportModel->defense !== null) {
            $shipsSum = 0;
            foreach ($espionageReportModel->ships as $amount) {
                $shipsSum += max(0, (int)$amount);
            }
            $defenseSum = 0;
            foreach ($espionageReportModel->defense as $amount) {
                $defenseSum += max(0, (int)$amount);
            }
            $isUndefended = $shipsSum === 0 && $defenseSum === 0;
        }

        $isStale = $espionageReportModel->created_at !== null
            && ((int)Date::now()->timestamp - (int)$espionageReportModel->created_at->timestamp) >= EspionageIntelService::STALE_AGE_SECONDS;

        $viewerAllianceId = $viewer !== null ? (int)($viewer->getUser()->alliance_id ?? 0) : 0;
        $canShareAlliance = $viewerAllianceId > 0 && $espionageReportModel->id > 0;
        $isSharedAlliance = $canShareAlliance && $this->isSharedWithViewerAlliance($espionageReportModel, $viewer);

        $this->triageAttributesCache = [
            'kind' => 'espionage',
            'report_id' => (int)$espionageReportModel->id,
            'loot' => $lootTotal,
            'high_loot' => $lootTotal >= self::TRIAGE_HIGH_LOOT_THRESHOLD ? 1 : 0,
            'undefended' => $isUndefended ? 1 : 0,
            'debris' => $debrisTotal,
            'has_debris' => $debrisTotal > 0 ? 1 : 0,
            'stale' => $isStale ? 1 : 0,
            'can_share' => $canShareAlliance ? 1 : 0,
            'shared' => $isSharedAlliance ? 1 : 0,
            'unshared' => ($canShareAlliance && !$isSharedAlliance) ? 1 : 0,
        ];

        return $this->triageAttributesCache;
    }

    /**
     * @inheritdoc
     */
    public function getSubject(): string
    {
        $espionageReportModel = $this->loadEspionageReportModel();

        // Load the planet name from the references table and return the subject filled with the planet name.
        $coordinate = new Coordinate($espionageReportModel->planet_galaxy, $espionageReportModel->planet_system, $espionageReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($espionageReportModel->planet_type));
        if ($planet) {
            $subject = __('Espionage report from :planet', ['planet' => '[planet]' . $planet->getPlanetId() . '[/planet]']);
        } else {
            $subject = __('Espionage report from :planet', ['planet' => '[coordinates]' . $coordinate->asString() . '[/coordinates]']);
        }

        return $this->replacePlaceholders($subject);
    }

    /**
     * @inheritdoc
     */
    public function getBody(): string
    {
        $espionageReportModel = $this->loadEspionageReportModel();

        // Load planet by coordinate.
        $coordinate = new Coordinate($espionageReportModel->planet_galaxy, $espionageReportModel->planet_system, $espionageReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($espionageReportModel->planet_type));

        if ($planet === null) {
            return __('Planet has been deleted and espionage report is no longer available.');
        }

        $params = $this->getEspionageReportParams();
        return view('ingame.messages.templates.espionage_report', $params)->render();
    }

    /**
     * @inheritdoc
     */
    public function getBodyFull(): string
    {
        $espionageReportModel = $this->loadEspionageReportModel();

        // Load planet by coordinate.
        $coordinate = new Coordinate($espionageReportModel->planet_galaxy, $espionageReportModel->planet_system, $espionageReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($espionageReportModel->planet_type));

        if ($planet === null) {
            return __('Planet has been deleted and espionage report is no longer available.');
        }

        $params = $this->getEspionageReportParams();
        return view('ingame.messages.templates.espionage_report_full', $params)->render();
    }

    /**
     * @inheritdoc
     */
    public function getFooterDetails(): string
    {
        // Show more details link in the footer of the espionage report.
        return ' <a class="fright txt_link msg_action_link overlay"
                   href="' . $this->getFullMessageUrl() . '"
                   data-overlay-title="More details">
                    More details
                </a>';
    }

    /**
     * Get the espionage report params.
     *
     * @return array<string, mixed>
     */
    private function getEspionageReportParams(): array
    {
        // Sanity check to make sure the espionage report model is loaded.
        $espionageReportModel = $this->loadEspionageReportModel();

        // Load planet by coordinate.
        $coordinate = new Coordinate($espionageReportModel->planet_galaxy, $espionageReportModel->planet_system, $espionageReportModel->planet_position);
        $planet = $this->planetServiceFactory->makeForCoordinate($coordinate, true, PlanetType::from($espionageReportModel->planet_type));

        // If planet owner is the same as the player, we load the player by planet owner which is already loaded.
        $planetPlayer = $planet?->getPlayer();
        if ($planetPlayer !== null && $espionageReportModel->planet_user_id === $planetPlayer->getId()) {
            $player = $this->playerServiceFactory->make($planetPlayer->getId());
        } else {
            // It is theoretically possible that the original player has deleted their planet and another user has
            // colonized the same position of the original planet. In that case, we should load the player by user_id
            // from the espionage report.
            $player = $this->playerServiceFactory->make($espionageReportModel->planet_user_id);
        }

        // Extract resources
        $resources = new Resources($espionageReportModel->resources['metal'] ?? 0, $espionageReportModel->resources['crystal'] ?? 0, $espionageReportModel->resources['deuterium'] ?? 0, $espionageReportModel->resources['energy'] ?? 0);

        // Extract debris if available.
        $debris = new Resources(0, 0, 0, 0);
        if ($espionageReportModel->debris !== null) {
            $debris = new Resources($espionageReportModel->debris['metal'] ?? 0, $espionageReportModel->debris['crystal'] ?? 0, $espionageReportModel->debris['deuterium'] ?? 0, 0);
        }

        // Extract ships and calculate total fleet resource value (null when scan level did not reveal ships).
        $ships = [];
        $fleetValue = null;
        if ($espionageReportModel->ships !== null) {
            $fleetValue = 0;
            foreach ($espionageReportModel->ships as $machine_name => $amount) {
                $unit = ObjectService::getUnitObjectByMachineName($machine_name);

                $unitViewModel = new UnitViewModel();
                $unitViewModel->amount = $amount;
                $unitViewModel->object = $unit;

                $ships[$unit->machine_name] = $unitViewModel;
                $fleetValue += (int)(($unit->price->resources->metal->get() + $unit->price->resources->crystal->get() + $unit->price->resources->deuterium->get()) * $amount);
            }
        }

        // Extract defense and calculate total defense resource value (null when scan level did not reveal defense).
        $defense = [];
        $defenseValue = null;
        if ($espionageReportModel->defense !== null) {
            $defenseValue = 0;
            foreach ($espionageReportModel->defense as $machine_name => $amount) {
                $unit = ObjectService::getUnitObjectByMachineName($machine_name);

                $unitViewModel = new UnitViewModel();
                $unitViewModel->amount = $amount;
                $unitViewModel->object = $unit;

                $defense[$unit->machine_name] = $unitViewModel;
                $defenseValue += (int)(($unit->price->resources->metal->get() + $unit->price->resources->crystal->get() + $unit->price->resources->deuterium->get()) * $amount);
            }
        }

        // Extract buildings
        $buildings = [];
        if ($espionageReportModel->buildings !== null) {
            foreach ($espionageReportModel->buildings as $machine_name => $amount) {
                $unit = ObjectService::getObjectByMachineName($machine_name);

                $unitViewModel = new UnitViewModel();
                $unitViewModel->amount = $amount;
                $unitViewModel->object = $unit;

                $buildings[$unit->machine_name] = $unitViewModel;
            }
        }

        // Extract research
        $research = [];
        if ($espionageReportModel->research !== null) {
            foreach ($espionageReportModel->research as $machine_name => $amount) {
                $unit = ObjectService::getObjectByMachineName($machine_name);

                $unitViewModel = new UnitViewModel();
                $unitViewModel->amount = $amount;
                $unitViewModel->object = $unit;

                $research[$unit->machine_name] = $unitViewModel;
            }
        }

        // Compute lootable resources (excluding energy) and exact cargo ships needed for the viewer.
        $characterClassService = app(CharacterClassService::class);
        $viewer = $this->message->user_id > 0 ? $this->playerServiceFactory->make($this->message->user_id) : null;
        $lootPercentage = $viewer !== null
            ? (int)round($characterClassService->getInactiveLootPercentage($viewer->getUser()) * 100)
            : 50;

        $resourcesTotal = (int)floor(
            max(0, $resources->metal->get())
            + max(0, $resources->crystal->get())
            + max(0, $resources->deuterium->get())
        );
        $lootFactor = $lootPercentage / 100;
        $lootTotal = (int)(
            floor(max(0, $resources->metal->get()) * $lootFactor)
            + floor(max(0, $resources->crystal->get()) * $lootFactor)
            + floor(max(0, $resources->deuterium->get()) * $lootFactor)
        );

        $smallCargoObj = ObjectService::getUnitObjectByMachineName('small_cargo');
        $largeCargoObj = ObjectService::getUnitObjectByMachineName('large_cargo');
        $smallCargoCap = $viewer !== null
            ? $smallCargoObj->properties->capacity->calculate($viewer)->totalValue
            : $smallCargoObj->properties->capacity->rawValue;
        $largeCargoCap = $viewer !== null
            ? $largeCargoObj->properties->capacity->calculate($viewer)->totalValue
            : $largeCargoObj->properties->capacity->rawValue;

        $smallCargosNeeded = $lootTotal > 0 && $smallCargoCap > 0 ? (int)ceil($lootTotal / $smallCargoCap) : 0;
        $largeCargosNeeded = $lootTotal > 0 && $largeCargoCap > 0 ? (int)ceil($lootTotal / $largeCargoCap) : 0;

        $targetCharacterClass = $characterClassService->getCharacterClass($player->getUser());
        $playerClass = $targetCharacterClass !== null
            ? $targetCharacterClass->getName()
            : __('t_ingame.messages.spy_no_class');

        $targetAllianceId = User::where('id', $player->getId())->value('alliance_id');
        $targetAlliance = $targetAllianceId !== null ? Alliance::find((int)$targetAllianceId) : null;
        $targetAllianceClass = $targetAlliance?->getAllianceClass();
        $allianceClassName = $targetAllianceClass !== null
            ? $targetAllianceClass->getName()
            : __('t_ingame.messages.spy_no_alliance_class');
        $allianceClassMachine = $targetAllianceClass !== null
            ? $targetAllianceClass->getMachineName()
            : 'none';

        // Activity minutes at scan time (stored in player_info by EspionageMission, fallback to planet).
        $activityMinutes = isset($espionageReportModel->player_info['activity_minutes'])
            ? (int)$espionageReportModel->player_info['activity_minutes']
            : ($planet !== null ? $planet->getMinutesSinceLastUpdate() : 61);

        if ($activityMinutes < 15) {
            $activitySummary = '<15 ' . __('t_ingame.messages.spy_minutes_ago') . '.';
            $activityDetail = __('t_ingame.messages.spy_activity_15');
        } elseif ($activityMinutes <= 60) {
            $activitySummary = $activityMinutes . ' ' . __('t_ingame.messages.spy_minutes_ago') . '.';
            $activityDetail = __('t_ingame.messages.spy_activity_minutes', ['minutes' => $activityMinutes]);
        } else {
            $activitySummary = '>60 ' . __('t_ingame.messages.spy_minutes_ago') . '.';
            $activityDetail = __('t_ingame.messages.spy_no_activity');
        }

        if ($player->isInVacationMode()) {
            $playerStatusClass = 'status_abbr_vacation';
        } elseif ($player->isLongInactive()) {
            $playerStatusClass = 'status_abbr_longinactive';
        } elseif ($player->isInactive()) {
            $playerStatusClass = 'status_abbr_inactive';
        } else {
            $playerStatusClass = 'status_abbr_active';
        }

        $viewerAllianceId = $viewer !== null ? (int)($viewer->getUser()->alliance_id ?? 0) : 0;
        $canShareAlliance = $viewerAllianceId > 0 && $espionageReportModel->id > 0;
        $isSharedAlliance = $canShareAlliance && $this->isSharedWithViewerAlliance($espionageReportModel, $viewer);

        $galaxy = (int)$espionageReportModel->planet_galaxy;
        $system = (int)$espionageReportModel->planet_system;
        $position = (int)$espionageReportModel->planet_position;
        $planetType = (int)$espionageReportModel->planet_type;
        $hasValidCoords = $galaxy > 0 && $system > 0 && $position > 0;
        $coordsString = $hasValidCoords ? ($galaxy . ':' . $system . ':' . $position) : '';

        $raidScUrl = null;
        $raidLcUrl = null;
        $wavePlan = null;
        if ($hasValidCoords && $lootTotal > 0) {
            $raidScUrl = route('fleet.index', [
                'galaxy' => $galaxy,
                'system' => $system,
                'position' => $position,
                'type' => $planetType,
                'mission' => 1,
                'am202' => max(1, $smallCargosNeeded),
            ]);
            $raidLcUrl = route('fleet.index', [
                'galaxy' => $galaxy,
                'system' => $system,
                'position' => $position,
                'type' => $planetType,
                'mission' => 1,
                'am203' => max(1, $largeCargosNeeded),
            ]);

            $wavePlan = app(RaidWavePlannerService::class)->buildPlan(
                (int)floor(max(0, $resources->metal->get())),
                (int)floor(max(0, $resources->crystal->get())),
                (int)floor(max(0, $resources->deuterium->get())),
                $lootPercentage,
                max(1, (int)$smallCargoCap),
                max(1, (int)$largeCargoCap),
                RaidWavePlannerService::DEFAULT_WAVES,
                [
                    'galaxy' => $galaxy,
                    'system' => $system,
                    'position' => $position,
                    'planet_type' => $planetType,
                ]
            );
        }

        $intelUrl = $hasValidCoords
            ? route('intel.index', ['search' => $coordsString])
            : route('intel.index');

        $viewerUserId = (int)$this->message->user_id;
        $isOwnTargetPlanet = $viewerUserId > 0
            && (
                (int)$espionageReportModel->planet_user_id === $viewerUserId
                || ($planetPlayer !== null && $planetPlayer->getId() === $viewerUserId)
            );
        $canRespyTarget = $hasValidCoords && $planet !== null && !$isOwnTargetPlanet;
        $isStaleReport = $espionageReportModel->created_at !== null
            && ((int)Date::now()->timestamp - (int)$espionageReportModel->created_at->timestamp) >= EspionageIntelService::STALE_AGE_SECONDS;

        return [
            'subject' => $this->getSubject(),
            'from' => $this->getFrom(),
            'playername' => $player->getUsername(),
            'player_status_class' => $playerStatusClass,
            'player_class' => $playerClass,
            'alliance_class_name' => $allianceClassName,
            'alliance_class_machine' => $allianceClassMachine,
            'activity_summary' => $activitySummary,
            'activity_detail' => $activityDetail,
            'date' => $this->getDateFormatted(),
            'resources' => $resources,
            'resources_total' => $resourcesTotal,
            'loot_percentage' => $lootPercentage,
            'loot_total' => $lootTotal,
            'small_cargos_needed' => $smallCargosNeeded,
            'large_cargos_needed' => $largeCargosNeeded,
            'debris' => $debris,
            'ships' => $ships,
            'defense' => $defense,
            'fleet_value' => $fleetValue,
            'defense_value' => $defenseValue,
            'buildings' => $buildings,
            'research' => $research,
            'counter_espionage_chance' => $espionageReportModel->counter_espionage_chance ?? 0,
            'galaxy' => $galaxy,
            'system' => $system,
            'position' => $position,
            'planet_type' => $planetType,
            'coords_string' => $coordsString,
            'report_id' => $espionageReportModel->id,
            'can_share_alliance' => $canShareAlliance,
            'is_shared_alliance' => $isSharedAlliance,
            'can_respy_target' => $canRespyTarget,
            'is_stale_report' => $isStaleReport,
            'share_url' => $espionageReportModel->id ? URL::signedRoute('reports.shared.espionage', ['espionageReport' => $espionageReportModel->id]) : null,
            'simulate_url' => $espionageReportModel->id ? route('simulator.index', ['espionage_report' => $espionageReportModel->id]) : null,
            'raid_sc_url' => $raidScUrl,
            'raid_lc_url' => $raidLcUrl,
            'intel_url' => $intelUrl,
            'wave_plan' => $wavePlan,
        ];
    }
}
