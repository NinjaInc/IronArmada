<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use OGame\Factories\PlanetServiceFactory;
use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Enums\PlanetType;
use OGame\Models\FleetMission;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use Throwable;

/**
 * Fleet behaviour of regular (non-pirate) bots: colonising free planet slots and raiding.
 *
 * Both actions go through FleetMissionService like a human player's fleet, so travel time,
 * fuel, battles, loot and reports all use the normal game code.
 *
 * Raid rules (kept conservative on purpose):
 *  - only "raider" personality bots raid;
 *  - targets are other bots (never pirates) in the same galaxy, and only when the bot's attack fleet
 *    is at least twice as strong as the target's ships + defence;
 *  - raiding real players is OFF by default (setting "bots_raid_players"); when enabled the same
 *    protection rules as pirate raids apply (minimum points, account age, cooldown, no admins);
 *  - one raid at a time per bot and a per-target cooldown with random jitter so attacks don't lockstep.
 */
class BotFleetService
{
    /** Ships that take part in a raid. */
    private const ATTACK_SHIPS = ['light_fighter', 'heavy_fighter', 'cruiser', 'battle_ship', 'battlecruiser', 'bomber', 'destroyer'];

    /** Ships eligible to join a bot expedition (non-espionage portion, capped per type). */
    private const EXPEDITION_SHIPS = ['large_cargo', 'small_cargo', 'pathfinder', 'light_fighter', 'heavy_fighter', 'cruiser'];

    /** Max ships per type sent on a single bot expedition so a black hole never wipes the bot. */
    private const EXPEDITION_MAX_PER_SHIP = 50;

    /** Own attack fleet must be worth at least this many times the target's military + defence value. */
    private const MIN_STRENGTH_RATIO = 2.0;

    /** Minimum per-target cooldown (seconds) for bot-vs-bot raids. */
    private const TARGET_COOLDOWN_SECONDS = 6 * 3600;

    /** Maximum extra random cooldown (seconds) added per bot target on top of TARGET_COOLDOWN_SECONDS. */
    private const TARGET_COOLDOWN_JITTER_SECONDS = 6 * 3600;

    /** How long an espionage mission counts as fresh intel before raiding the same planet (seconds). */
    private const ESPIONAGE_FRESH_SECONDS = 2 * 3600;

    /** Chance (%) a raider bot attempts a raid (or scouting probe) on an eligible turn. */
    private const RAID_CHANCE_PERCENT = 15;

    /** Chance (%) a non-pirate bot launches an expedition on an eligible turn. */
    private const EXPEDITION_CHANCE_PERCENT = 20;

    /** How far (in systems) a bot looks for a free colony slot around its home system. */
    private const COLONY_SEARCH_RADIUS = 12;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly PlayerServiceFactory $playerServiceFactory,
        private readonly PlanetServiceFactory $planetServiceFactory,
        private readonly UnitQueueService $unitQueueService,
        private readonly PirateService $pirateService,
    ) {
    }

    public function coloniseEnabled(): bool
    {
        return $this->settings->get('bots_colonise_enabled', 1) === '1';
    }

    public function raidEnabled(): bool
    {
        return $this->settings->get('bots_raid_enabled', 1) === '1';
    }

    public function raidPlayersEnabled(): bool
    {
        return $this->settings->get('bots_raid_players', 0) === '1';
    }

    public function espionageEnabled(): bool
    {
        return $this->settings->get('bots_espionage_enabled', 1) === '1';
    }

    public function expeditionEnabled(): bool
    {
        return $this->settings->get('bots_expedition_enabled', 1) === '1';
    }

    /**
     * One fleet decision for a bot. Safe to call every turn: it does at most one thing.
     */
    public function takeTurn(User $bot, PlayerService $player, string $personality, bool $force = false): void
    {
        try {
            $home = null;
            foreach ($player->planets->allPlanets() as $planet) {
                if (!$planet->isMoon()) {
                    $home = $planet;
                    break;
                }
            }
            if ($home === null) {
                return;
            }

            if ($player->getFleetSlotsInUse() >= $player->getFleetSlotsMax()) {
                return;
            }

            if ($this->coloniseEnabled() && $this->tryColonise($bot, $player, $home)) {
                return;
            }

            if ($personality === 'raider' && $this->raidEnabled() && $this->tryRaid($bot, $player, $home, $force)) {
                return;
            }

            if ($this->expeditionEnabled()) {
                $this->tryExpedition($player, $home, $force);
            }
        } catch (Throwable $e) {
            Log::info('Bot fleet turn failed for bot ' . $bot->id . ': ' . $e->getMessage());
        }
    }

    /**
     * Send a colony ship to a free slot, or queue one if the bot wants a colony but has no ship.
     */
    private function tryColonise(User $bot, PlayerService $player, PlanetService $home): bool
    {
        if ($player->planets->planetCount() >= $player->getMaxPlanetAmount()) {
            return false;
        }

        // A colony ship already on its way.
        if (FleetMission::where('user_id', $bot->id)->where('mission_type', 7)->where('processed', 0)->exists()) {
            return false;
        }

        $ships = $home->getShipUnits();
        if ($ships->getAmountByMachineName('colony_ship') < 1) {
            $this->queueColonyShip($home);
            return false;
        }

        $target = $this->findFreeSlot($player, $home);
        if ($target === null) {
            return false;
        }

        $fleet = new UnitCollection();
        $fleet->addUnit(ObjectService::getUnitObjectByMachineName('colony_ship'), 1);

        return $this->dispatch($home, $player, $target, 7, $fleet);
    }

    private function queueColonyShip(PlanetService $home): void
    {
        if ($home->getObjectLevel('shipyard') < 4) {
            return;
        }
        if (!ObjectService::objectRequirementsMet('colony_ship', $home)) {
            return;
        }
        if ($this->unitQueueService->retrieveQueue($home)->count() > 0) {
            return;
        }
        if (ObjectService::getObjectMaxBuildAmount('colony_ship', $home, true) < 1) {
            return;
        }

        try {
            $this->unitQueueService->add($home, ObjectService::getObjectByMachineName('colony_ship')->id, 1);
        } catch (Exception $e) {
            Log::info('Bot colony ship not queued: ' . $e->getMessage());
        }
    }

    /**
     * A free planet slot near home that the bot's astrophysics level allows.
     */
    private function findFreeSlot(PlayerService $player, PlanetService $home): Coordinate|null
    {
        $homeCoordinate = $home->getPlanetCoordinates();

        for ($attempt = 0; $attempt < 25; $attempt++) {
            $system = $homeCoordinate->system + random_int(-self::COLONY_SEARCH_RADIUS, self::COLONY_SEARCH_RADIUS);
            $position = random_int(4, 12);
            if ($system < 1 || $system > 499) {
                continue;
            }
            if (!$player->canColonizePosition($position)) {
                continue;
            }

            $coordinate = new Coordinate($homeCoordinate->galaxy, $system, $position);
            if ($this->planetServiceFactory->planetExistsAtCoordinate($coordinate)) {
                continue;
            }

            return $coordinate;
        }

        return null;
    }

    /**
     * Raid a clearly weaker target with the ships already on the bot's home planet.
     * When espionage is enabled, raider bots probe an unscouted target first so defenders get
     * genuine espionage warnings and counter-espionage chances before an attack fleet launches.
     */
    private function tryRaid(User $bot, PlayerService $player, PlanetService $home, bool $force = false): bool
    {
        if (FleetMission::where('user_id', $bot->id)->where('mission_type', 1)->where('processed', 0)->exists()) {
            return false;
        }
        if (!$force && random_int(1, 100) > self::RAID_CHANCE_PERCENT) {
            return false;
        }

        $fleet = new UnitCollection();
        foreach ($home->getShipUnits()->units as $entry) {
            if ($entry->amount > 0 && in_array($entry->unitObject->machine_name, self::ATTACK_SHIPS, true)) {
                $fleet->addUnit($entry->unitObject, $entry->amount);
            }
        }
        if ($fleet->getAmount() < 1) {
            return false;
        }

        $fleetValue = $this->unitValue($fleet);

        // Follow up on a target this bot freshly scouted if it is weak enough and off cooldown.
        if ($this->espionageEnabled()) {
            $scoutedTarget = $this->pickRecentlyScoutedTarget($bot, $home, $fleetValue, $force);
            if ($scoutedTarget !== null) {
                return $this->dispatch($home, $player, $scoutedTarget->getPlanetCoordinates(), 1, $fleet);
            }
        }

        $target = $this->pickTarget($bot, $home, $force);
        if ($target === null) {
            return false;
        }

        // Scout the target with espionage probes before committing the attack fleet.
        if ($this->espionageEnabled() && $this->tryScoutTarget($bot, $player, $home, $target)) {
            return true;
        }

        $targetValue = $this->unitValue($target->getShipUnits()) + $this->unitValue($target->getDefenseUnits());
        if ($fleetValue < $targetValue * self::MIN_STRENGTH_RATIO) {
            return false;
        }

        return $this->dispatch($home, $player, $target->getPlanetCoordinates(), 1, $fleet);
    }

    /**
     * Find a planet this bot probed within ESPIONAGE_FRESH_SECONDS that is still a valid,
     * off-cooldown, and sufficiently weaker target to follow up with an attack fleet.
     */
    private function pickRecentlyScoutedTarget(User $bot, PlanetService $home, float $fleetValue, bool $force): PlanetService|null
    {
        $now = (int)Date::now()->timestamp;
        $recentProbePlanetIds = FleetMission::where('user_id', $bot->id)
            ->where('mission_type', 6)
            ->whereNull('parent_id')
            ->whereNotNull('planet_id_to')
            ->where('time_departure', '>=', $now - self::ESPIONAGE_FRESH_SECONDS)
            ->orderByDesc('time_departure')
            ->limit(10)
            ->pluck('planet_id_to')
            ->unique()
            ->all();

        foreach ($recentProbePlanetIds as $planetId) {
            $planet = $this->planetServiceFactory->make((int)$planetId, true);
            if ($planet === null || $planet->isMoon()) {
                continue;
            }

            $planetPlayer = $planet->getPlayer();
            if ($planetPlayer === null) {
                continue;
            }
            $owner = $planetPlayer->getUser();
            if ($owner->id === $bot->id) {
                continue;
            }

            if ($owner->is_bot) {
                if ($owner->bot_personality === 'pirate') {
                    continue;
                }
                if ($planet->getPlanetCoordinates()->galaxy !== $home->getPlanetCoordinates()->galaxy) {
                    continue;
                }
                if ($this->isBotTargetOnCooldown($bot, $planet->getPlanetId(), $now)) {
                    continue;
                }
            } else {
                if (
                    !$this->raidPlayersEnabled()
                    || !$this->pirateService->isEnabled()
                    || (!$force && !$this->pirateService->isRaidWindowOpen())
                    || !$this->pirateService->isPlayerEligibleForRaid($owner)
                ) {
                    continue;
                }
            }

            $targetValue = $this->unitValue($planet->getShipUnits()) + $this->unitValue($planet->getDefenseUnits());
            if ($fleetValue < $targetValue * self::MIN_STRENGTH_RATIO) {
                continue;
            }

            return $planet;
        }

        return null;
    }

    /**
     * Send 1-3 espionage probes to a target if the bot has not probed it recently.
     * Returns true when a probe fleet was dispatched (so the raid waits for a later turn).
     */
    private function tryScoutTarget(User $bot, PlayerService $player, PlanetService $home, PlanetService $target): bool
    {
        $now = (int)Date::now()->timestamp;
        $recentlyProbed = FleetMission::where('user_id', $bot->id)
            ->where('mission_type', 6)
            ->where('planet_id_to', $target->getPlanetId())
            ->whereNull('parent_id')
            ->where('time_departure', '>=', $now - self::ESPIONAGE_FRESH_SECONDS)
            ->exists();
        if ($recentlyProbed) {
            return false;
        }

        $probesAvailable = $home->getShipUnits()->getAmountByMachineName('espionage_probe');
        if ($probesAvailable < 1) {
            $this->queueShip($home, 'espionage_probe', 3);

            return false;
        }

        $probeFleet = new UnitCollection();
        $probeFleet->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), min(3, $probesAvailable));

        return $this->dispatch($home, $player, $target->getPlanetCoordinates(), 6, $probeFleet);
    }

    /**
     * Send a modest expedition fleet to position 16 (1-hour hold) when Astrophysics is unlocked.
     */
    private function tryExpedition(PlayerService $player, PlanetService $home, bool $force = false): bool
    {
        if ($player->getResearchLevel('astrophysics') < 1) {
            return false;
        }
        if ($player->getExpeditionSlotsInUse() >= $player->getExpeditionSlotsMax()) {
            return false;
        }
        if (!$force && random_int(1, 100) > self::EXPEDITION_CHANCE_PERCENT) {
            return false;
        }

        $ships = $home->getShipUnits();
        $fleet = new UnitCollection();
        foreach (self::EXPEDITION_SHIPS as $machineName) {
            $available = $ships->getAmountByMachineName($machineName);
            if ($available < 1) {
                continue;
            }
            $send = min(self::EXPEDITION_MAX_PER_SHIP, max(1, (int)floor($available * 0.5)));
            $fleet->addUnit(ObjectService::getUnitObjectByMachineName($machineName), $send);
        }

        if (!$fleet->hasNonEspionageUnit()) {
            $this->queueShip($home, 'small_cargo', 3);

            return false;
        }

        // Bring along 1 espionage probe when available (classic OGame exhaustion check).
        if ($ships->getAmountByMachineName('espionage_probe') >= 1) {
            $fleet->addUnit(ObjectService::getUnitObjectByMachineName('espionage_probe'), 1);
        }

        $homeCoord = $home->getPlanetCoordinates();
        $target = new Coordinate($homeCoord->galaxy, $homeCoord->system, 16);

        return $this->dispatch($home, $player, $target, 15, $fleet, PlanetType::DeepSpace, 1);
    }

    /**
     * Queue up to $desired ships of $machineName if requirements are met and the shipyard queue is idle.
     */
    private function queueShip(PlanetService $home, string $machineName, int $desired): void
    {
        if ($home->getObjectLevel('shipyard') < 1) {
            return;
        }
        if (!ObjectService::objectRequirementsMet($machineName, $home)) {
            return;
        }
        if ($this->unitQueueService->retrieveQueue($home)->count() > 0) {
            return;
        }
        $maxBuild = ObjectService::getObjectMaxBuildAmount($machineName, $home, true);
        $amount = min($desired, $maxBuild);
        if ($amount < 1) {
            return;
        }

        try {
            $this->unitQueueService->add($home, ObjectService::getObjectByMachineName($machineName)->id, $amount);
        } catch (Exception $e) {
            Log::info('Bot ship not queued (' . $machineName . '): ' . $e->getMessage());
        }
    }

    /**
     * Another bot's planet in the same galaxy that has not been raided by this bot recently.
     * Real players are only considered when the admin switched that on.
     */
    private function pickTarget(User $bot, PlanetService $home, bool $force = false): PlanetService|null
    {
        if (
            $this->raidPlayersEnabled()
            && $this->pirateService->isEnabled()
            && ($force || $this->pirateService->isRaidWindowOpen())
            && random_int(1, 4) === 1
        ) {
            $planet = $this->pirateService->pickTarget();
            if ($planet !== null) {
                return $planet;
            }
        }

        $now = (int)Date::now()->timestamp;
        $candidates = User::where('is_bot', true)
            ->where('id', '!=', $bot->id)
            ->where(function ($query) {
                $query->whereNull('bot_personality')->orWhere('bot_personality', '!=', 'pirate');
            })
            ->inRandomOrder()
            ->limit(10)
            ->get();

        foreach ($candidates as $candidate) {
            $otherPlayer = $this->playerServiceFactory->make($candidate->id);
            $planets = [];
            foreach ($otherPlayer->planets->allPlanets() as $planet) {
                if (!$planet->isMoon() && $planet->getPlanetCoordinates()->galaxy === $home->getPlanetCoordinates()->galaxy) {
                    $planets[] = $planet;
                }
            }
            if (empty($planets)) {
                continue;
            }

            $planet = $planets[array_rand($planets)];

            if ($this->isBotTargetOnCooldown($bot, $planet->getPlanetId(), $now)) {
                continue;
            }

            return $planet;
        }

        return null;
    }

    private function isBotTargetOnCooldown(User $bot, int $planetId, int $now): bool
    {
        $lastRaid = FleetMission::where('user_id', $bot->id)
            ->where('mission_type', 1)
            ->where('planet_id_to', $planetId)
            ->whereNull('parent_id')
            ->orderByDesc('time_departure')
            ->first(['id', 'time_departure']);

        if ($lastRaid === null) {
            return false;
        }

        $cooldownSeconds = $this->computeBotTargetCooldownSeconds($lastRaid->id);

        return $lastRaid->time_departure >= $now - $cooldownSeconds;
    }

    /**
     * Effective cooldown for a bot-vs-bot raid target: base cooldown plus stable per-mission jitter.
     */
    private function computeBotTargetCooldownSeconds(int $lastMissionId): int
    {
        $hashInt = intval(substr(hash('sha256', 'bot-cooldown:' . $lastMissionId), 0, 7), 16);
        $jitter = $hashInt % (self::TARGET_COOLDOWN_JITTER_SECONDS + 1);

        return self::TARGET_COOLDOWN_SECONDS + $jitter;
    }

    private function unitValue(UnitCollection $units): float
    {
        $resources = $units->toResources();

        return $resources->metal->get() + $resources->crystal->get() + $resources->deuterium->get();
    }

    private function dispatch(
        PlanetService $home,
        PlayerService $player,
        Coordinate $target,
        int $missionType,
        UnitCollection $fleet,
        PlanetType $targetType = PlanetType::Planet,
        int $holdingHours = 0,
    ): bool {
        /** @var FleetMissionService $fleetMissionService */
        $fleetMissionService = app()->makeWith(FleetMissionService::class, ['player' => $player]);

        try {
            $fleetMissionService->createNewFromPlanet(
                $home,
                $target,
                $targetType,
                $missionType,
                $fleet,
                new Resources(0, 0, 0, 0),
                10,
                $holdingHours
            );
        } catch (Exception $e) {
            // Typically not enough deuterium or no free slot: just try again on a later turn.
            Log::info('Bot fleet not dispatched: ' . $e->getMessage());
            return false;
        }

        return true;
    }
}
