<?php

namespace OGame\GameObjects\Services\Properties;

use OGame\GameObjects\Services\Properties\Abstracts\ObjectPropertyService;
use OGame\Services\AllianceClassService;
use OGame\Services\PlayerService;

/**
 * Class AttackPropertyService.
 *
 * @package OGame\Services
 */
class AttackPropertyService extends ObjectPropertyService
{
    protected string $propertyName = 'attack';

    /**
     * @inheritdoc
     */
    protected function getBonusPercentage(PlayerService $player): int
    {
        $weapons_technology_level = $player->getResearchLevel('weapon_technology')
            + app(AllianceClassService::class)->getAdditionalCombatResearchLevels($player->getUser());
        // Every level technology gives 10% bonus.
        return $weapons_technology_level * 10;
    }
}
