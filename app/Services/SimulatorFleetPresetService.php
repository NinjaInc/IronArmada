<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use OGame\Models\User;

/**
 * Manages reusable per-commander attacker fleet preset profiles for the Combat Simulator,
 * persisted inside the existing users.preferences JSON column (no schema migration required).
 */
class SimulatorFleetPresetService
{
    public const PREFERENCES_KEY = 'simulator_fleet_presets';
    public const MAX_PRESETS = 12;
    public const MAX_NAME_LENGTH = 36;
    public const MAX_UNIT_AMOUNT = 500000;

    public function __construct(private CombatSimulatorService $simulator)
    {
    }

    /**
     * Return all valid saved attacker fleet presets for the given commander.
     *
     * @return array<int, array{
     *     id: string,
     *     name: string,
     *     units: array<string, int>,
     *     total_ships: int,
     *     updated_at: int
     * }>
     */
    public function listForUser(User $user): array
    {
        $prefs = is_array($user->preferences) ? $user->preferences : [];
        $rawPresets = $prefs[self::PREFERENCES_KEY] ?? [];
        if (!is_array($rawPresets)) {
            return [];
        }

        $allowedShips = $this->allowedShipMachineNames();
        $result = [];

        foreach ($rawPresets as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $id = isset($entry['id']) && is_string($entry['id']) ? trim($entry['id']) : '';
            $name = isset($entry['name']) && is_string($entry['name']) ? $this->sanitizeName($entry['name']) : '';
            $rawUnits = isset($entry['units']) && is_array($entry['units']) ? $entry['units'] : [];
            $units = $this->sanitizeUnits($rawUnits, $allowedShips);

            if ($id === '' || $name === '' || $units === []) {
                continue;
            }

            $result[] = [
                'id' => $id,
                'name' => $name,
                'units' => $units,
                'total_ships' => array_sum($units),
                'updated_at' => isset($entry['updated_at']) ? (int)$entry['updated_at'] : 0,
            ];
        }

        return $result;
    }

    /**
     * Create or update a saved attacker fleet preset for the commander.
     *
     * @param array<string, mixed> $rawUnits
     * @return array{
     *     preset: array{id: string, name: string, units: array<string, int>, total_ships: int, updated_at: int},
     *     presets: array<int, array{id: string, name: string, units: array<string, int>, total_ships: int, updated_at: int}>
     * }
     * @throws InvalidArgumentException
     */
    public function saveForUser(
        User $user,
        string $rawName,
        array $rawUnits,
        string|null $presetId = null
    ): array {
        $name = $this->sanitizeName($rawName);
        if ($name === '') {
            throw new InvalidArgumentException((string)__('t_ingame.simulator.preset_error_name'));
        }

        $allowedShips = $this->allowedShipMachineNames();
        $units = $this->sanitizeUnits($rawUnits, $allowedShips);
        if ($units === []) {
            throw new InvalidArgumentException((string)__('t_ingame.simulator.preset_error_units'));
        }

        $presets = $this->listForUser($user);
        $targetId = $presetId !== null ? trim($presetId) : '';
        $nameLower = mb_strtolower($name);
        $nowTs = (int)Date::now()->timestamp;

        $matchIndex = null;
        foreach ($presets as $idx => $existing) {
            if ($targetId !== '' && $existing['id'] === $targetId) {
                $matchIndex = $idx;
                break;
            }
            if (mb_strtolower($existing['name']) === $nameLower) {
                $matchIndex = $idx;
            }
        }

        if ($matchIndex === null && count($presets) >= self::MAX_PRESETS) {
            throw new InvalidArgumentException((string)__('t_ingame.simulator.preset_error_limit', [
                'max' => self::MAX_PRESETS,
            ]));
        }

        $savedPreset = [
            'id' => $matchIndex !== null ? $presets[$matchIndex]['id'] : bin2hex(random_bytes(6)),
            'name' => $name,
            'units' => $units,
            'total_ships' => array_sum($units),
            'updated_at' => $nowTs,
        ];

        if ($matchIndex !== null) {
            $presets[$matchIndex] = $savedPreset;
        } else {
            $presets[] = $savedPreset;
        }

        $this->persistPresets($user, $presets);

        return [
            'preset' => $savedPreset,
            'presets' => array_values($presets),
        ];
    }

    /**
     * Delete a saved preset owned by the commander.
     *
     * @return array<int, array{id: string, name: string, units: array<string, int>, total_ships: int, updated_at: int}>
     * @throws InvalidArgumentException
     */
    public function deleteForUser(User $user, string $presetId): array
    {
        $cleanId = trim($presetId);
        $presets = $this->listForUser($user);
        $remaining = [];
        $found = false;

        foreach ($presets as $existing) {
            if ($cleanId !== '' && $existing['id'] === $cleanId) {
                $found = true;
                continue;
            }
            $remaining[] = $existing;
        }

        if (!$found) {
            throw new InvalidArgumentException((string)__('t_ingame.simulator.preset_error_not_found'));
        }

        $this->persistPresets($user, $remaining);

        return $remaining;
    }

    /**
     * @return array<string, true>
     */
    private function allowedShipMachineNames(): array
    {
        $allowed = [];
        foreach ($this->simulator->getAttackerShipCatalog() as $ship) {
            $allowed[$ship['machine_name']] = true;
        }

        return $allowed;
    }

    private function sanitizeName(string $name): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', '', $name) ?? '';
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? '';
        if (mb_strlen($clean) > self::MAX_NAME_LENGTH) {
            $clean = trim(mb_substr($clean, 0, self::MAX_NAME_LENGTH));
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $rawUnits
     * @param array<string, true> $allowedShips
     * @return array<string, int>
     */
    private function sanitizeUnits(array $rawUnits, array $allowedShips): array
    {
        $units = [];
        foreach ($rawUnits as $machineName => $amount) {
            if (!is_string($machineName) || !isset($allowedShips[$machineName])) {
                continue;
            }
            $qty = min(self::MAX_UNIT_AMOUNT, max(0, (int)$amount));
            if ($qty > 0) {
                $units[$machineName] = $qty;
            }
        }

        return $units;
    }

    /**
     * @param array<int, array{id: string, name: string, units: array<string, int>, total_ships: int, updated_at: int}> $presets
     */
    private function persistPresets(User $user, array $presets): void
    {
        $prefs = is_array($user->preferences) ? $user->preferences : [];
        $stored = [];
        foreach ($presets as $preset) {
            $stored[] = [
                'id' => $preset['id'],
                'name' => $preset['name'],
                'units' => $preset['units'],
                'updated_at' => $preset['updated_at'],
            ];
        }
        $prefs[self::PREFERENCES_KEY] = $stored;
        $user->preferences = $prefs;
        $user->save();
    }
}
