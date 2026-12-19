<?php

namespace OGame\Services;

use OGame\Factories\PlayerServiceFactory;
use OGame\GameObjects\Models\Units\UnitCollection;
use OGame\Models\Resources;

/**
 * In-memory PlanetService used by the Combat Simulator.
 * Wraps a base planet ID for constructor compatibility while completely isolating units, resources, and writes.
 */
class SimulatedPlanetService extends PlanetService
{
    /**
     * @var array<string, int>
     */
    private array $unitAmounts = [];

    public function __construct(
        PlayerServiceFactory $playerServiceFactory,
        SettingsService $settingsService,
        private SimulatedPlayerService $simPlayer,
        private UnitCollection $simShips,
        private UnitCollection $simDefenses,
        private Resources $simResources,
        private bool $simIsMoon,
        int $basePlanetId,
    ) {
        parent::__construct($playerServiceFactory, $settingsService, null, null, $basePlanetId);

        foreach ($this->simShips->units as $entry) {
            $this->unitAmounts[$entry->unitObject->machine_name] = $entry->amount;
        }
        foreach ($this->simDefenses->units as $entry) {
            $this->unitAmounts[$entry->unitObject->machine_name] = $entry->amount;
        }
    }

    public function getPlayer(): PlayerService
    {
        return $this->simPlayer;
    }

    public function getShipUnits(): UnitCollection
    {
        return clone $this->simShips;
    }

    public function getDefenseUnits(): UnitCollection
    {
        return clone $this->simDefenses;
    }

    public function getObjectAmount(string $machine_name): int
    {
        return $this->unitAmounts[$machine_name] ?? 0;
    }

    public function getObjectLevel(string $machine_name): int
    {
        return 0;
    }

    public function getResources(): Resources
    {
        return clone $this->simResources;
    }

    public function isMoon(): bool
    {
        return $this->simIsMoon;
    }

    public function hasMoon(): bool
    {
        return $this->simIsMoon;
    }

    public function planet(): PlanetService
    {
        return $this;
    }

    public function deductResources(Resources $resources, bool $save = true): void
    {
        // Never mutate real planet resources during simulations.
    }
}
