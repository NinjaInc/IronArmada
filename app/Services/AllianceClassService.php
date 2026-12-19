<?php

namespace OGame\Services;

use OGame\Enums\AllianceClass;
use OGame\Models\Alliance;
use OGame\Models\User;

/**
 * Stateless resolver for OGame-accurate Alliance Class passive gameplay bonuses.
 *
 * Queries alliance_id / alliance_class directly to avoid stale singleton caches
 * across queue workers, long-running processes, and mid-request class switches.
 */
class AllianceClassService
{
    public function getAllianceClass(User $user): AllianceClass|null
    {
        if ($user->id <= 0) {
            return null;
        }

        $allianceId = User::where('id', $user->id)->value('alliance_id');
        if ($allianceId === null) {
            return null;
        }

        $classValue = Alliance::where('id', (int)$allianceId)->value('alliance_class');
        if ($classValue === null) {
            return null;
        }

        return AllianceClass::tryFrom((int)$classValue);
    }

    public function isWarriors(User $user): bool
    {
        return $this->getAllianceClass($user) === AllianceClass::WARRIORS;
    }

    public function isTraders(User $user): bool
    {
        return $this->getAllianceClass($user) === AllianceClass::TRADERS;
    }

    public function isResearchers(User $user): bool
    {
        return $this->getAllianceClass($user) === AllianceClass::RESEARCHERS;
    }

    /**
     * Traders: +5% mine production (returns 0.05 or 0.0).
     */
    public function getMineProductionBonusRatio(User $user): float
    {
        return $this->isTraders($user) ? 0.05 : 0.0;
    }

    /**
     * Traders: +5% energy production (returns 0.05 or 0.0).
     */
    public function getEnergyProductionBonusRatio(User $user): float
    {
        return $this->isTraders($user) ? 0.05 : 0.0;
    }

    /**
     * Traders: +10% planet and moon storage capacity (returns 1.10 or 1.0).
     */
    public function getStorageCapacityMultiplier(User $user): float
    {
        return $this->isTraders($user) ? 1.10 : 1.0;
    }

    /**
     * Traders: +10% speed for transporters (Small Cargo, Large Cargo).
     */
    public function getTransporterSpeedBonusPercent(User $user): int
    {
        return $this->isTraders($user) ? 10 : 0;
    }

    /**
     * Warriors: +1 combat research levels (Weapons, Shielding, Armour).
     */
    public function getAdditionalCombatResearchLevels(User $user): int
    {
        return $this->isWarriors($user) ? 1 : 0;
    }

    /**
     * Warriors: +1 espionage research level.
     */
    public function getAdditionalEspionageResearchLevels(User $user): int
    {
        return $this->isWarriors($user) ? 1 : 0;
    }

    /**
     * Warriors: +10% speed for ships flying between alliance members.
     */
    public function getAllianceFlightSpeedMultiplier(User $sender, User|null $targetOwner): float
    {
        if ($sender->id <= 0 || $targetOwner === null || $targetOwner->id <= 0 || $sender->id === $targetOwner->id) {
            return 1.0;
        }

        $senderAllianceId = User::where('id', $sender->id)->value('alliance_id');
        if ($senderAllianceId === null) {
            return 1.0;
        }

        $targetAllianceId = User::where('id', $targetOwner->id)->value('alliance_id');
        if ($targetAllianceId === null || (int)$senderAllianceId !== (int)$targetAllianceId) {
            return 1.0;
        }

        $classValue = Alliance::where('id', (int)$senderAllianceId)->value('alliance_class');
        if ($classValue !== null && AllianceClass::tryFrom((int)$classValue) === AllianceClass::WARRIORS) {
            return 1.10;
        }

        return 1.0;
    }

    /**
     * Researchers: +5% larger colonised planets (returns 0.05 or 0.0).
     */
    public function getPlanetSizeBonusRatio(User $user): float
    {
        return $this->isResearchers($user) ? 0.05 : 0.0;
    }

    /**
     * Researchers: +10% speed to expedition destination (returns 1.10 or 1.0).
     */
    public function getExpeditionSpeedMultiplier(User $user): float
    {
        return $this->isResearchers($user) ? 1.10 : 1.0;
    }
}
