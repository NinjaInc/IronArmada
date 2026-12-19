<?php

namespace OGame\Services;

use OGame\Enums\CharacterClass;

/**
 * In-memory PlayerService used by the Combat Simulator.
 * Never persists to the database and uses negative IDs so tactical retreat and DB lookups stay isolated.
 */
class SimulatedPlayerService extends PlayerService
{
    public function __construct(
        private int $simId,
        private string $simName,
        private int $weaponTech,
        private int $shieldTech,
        private int $armorTech,
        private int $hyperspaceTech = 0,
        int|null $characterClassValue = null,
    ) {
        parent::__construct(0);

        if ($characterClassValue !== null && CharacterClass::tryFrom($characterClassValue) !== null) {
            $this->getUser()->character_class = $characterClassValue;
        } else {
            $this->getUser()->character_class = null;
        }
    }

    public function getResearchLevel(string $machine_name): int
    {
        return match ($machine_name) {
            'weapon_technology' => $this->weaponTech,
            'shielding_technology' => $this->shieldTech,
            'armor_technology' => $this->armorTech,
            'hyperspace_technology' => $this->hyperspaceTech,
            default => 0,
        };
    }

    public function getId(): int
    {
        return $this->simId;
    }

    public function getUsername(bool $formatted = true): string
    {
        return $this->simName;
    }
}
