<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Manages admin-toggleable temporary Universe Events (2x Expeditions, Bonus Debris Field,
 * 2x Directive Dark Matter) with automatic expiration, HUD banner summary, and Discord announcements.
 */
class UniverseEventService
{
    public const KEY_ENABLED = 'universe_event_enabled';
    public const KEY_TITLE = 'universe_event_title';
    public const KEY_ENDS_AT = 'universe_event_ends_at';
    public const KEY_EXPEDITION_MULT = 'universe_event_expedition_mult';
    public const KEY_DEBRIS_BONUS_PCT = 'universe_event_debris_bonus_pct';
    public const KEY_DIRECTIVE_MULT = 'universe_event_directive_mult';

    public function __construct(
        private SettingsService $settings,
        private DiscordNotifier $discord,
    ) {
    }

    public function isActive(): bool
    {
        if ($this->settings->get(self::KEY_ENABLED, '0') !== '1') {
            return false;
        }

        $endsAt = (int)$this->settings->get(self::KEY_ENDS_AT, 0);
        if ($endsAt > 0 && $endsAt <= Date::now()->timestamp) {
            return false;
        }

        return $this->rawExpeditionMultiplier() > 1.0
            || $this->rawDebrisBonusPercentage() > 0
            || $this->rawDirectiveMultiplier() > 1.0;
    }

    public function getExpeditionMultiplier(): float
    {
        return $this->isActive() ? $this->rawExpeditionMultiplier() : 1.0;
    }

    public function getDebrisBonusPercentage(): int
    {
        return $this->isActive() ? $this->rawDebrisBonusPercentage() : 0;
    }

    public function getDirectiveRewardMultiplier(): float
    {
        return $this->isActive() ? $this->rawDirectiveMultiplier() : 1.0;
    }

    /**
     * Raw configuration for the admin form (even if expired/inactive).
     *
     * @return array{enabled: bool, active: bool, title: string, ends_at: int, expedition_mult: float, debris_bonus_pct: int, directive_mult: float}
     */
    public function getConfig(): array
    {
        return [
            'enabled' => $this->settings->get(self::KEY_ENABLED, '0') === '1',
            'active' => $this->isActive(),
            'title' => (string)$this->settings->get(self::KEY_TITLE, 'Iron Armada Weekend Surge'),
            'ends_at' => (int)$this->settings->get(self::KEY_ENDS_AT, 0),
            'expedition_mult' => $this->rawExpeditionMultiplier(),
            'debris_bonus_pct' => $this->rawDebrisBonusPercentage(),
            'directive_mult' => $this->rawDirectiveMultiplier(),
        ];
    }

    /**
     * Active event banner payload for the in-game HUD, or null when no event is running.
     *
     * @return array{title: string, ends_at: int, remaining_seconds: int|null, badges: list<string>}|null
     */
    public function getActiveSummary(): array|null
    {
        if (!$this->isActive()) {
            return null;
        }

        $badges = [];
        $expMult = $this->rawExpeditionMultiplier();
        if ($expMult > 1.0) {
            $badges[] = $this->formatMultiplier($expMult) . 'x ' . __('t_ingame.events.badge_expeditions');
        }
        $debrisBonus = $this->rawDebrisBonusPercentage();
        if ($debrisBonus > 0) {
            $badges[] = '+' . $debrisBonus . '% ' . __('t_ingame.events.badge_debris');
        }
        $dirMult = $this->rawDirectiveMultiplier();
        if ($dirMult > 1.0) {
            $badges[] = $this->formatMultiplier($dirMult) . 'x ' . __('t_ingame.events.badge_directives');
        }

        $endsAt = (int)$this->settings->get(self::KEY_ENDS_AT, 0);
        $remaining = $endsAt > 0 ? max(0, $endsAt - (int)Date::now()->timestamp) : null;

        return [
            'title' => trim((string)$this->settings->get(self::KEY_TITLE, '')) ?: __('t_ingame.events.default_title'),
            'ends_at' => $endsAt,
            'remaining_seconds' => $remaining,
            'badges' => $badges,
        ];
    }

    /**
     * Save event settings and optionally announce activation to Discord.
     */
    public function saveEvent(
        bool $enabled,
        string $title,
        int $durationHours,
        float $expeditionMult,
        int $debrisBonusPct,
        float $directiveMult,
        bool $announceDiscord = false,
    ): bool {
        $cleanTitle = trim($title) !== '' ? mb_substr(trim($title), 0, 80) : __('t_ingame.events.default_title');
        $expMult = max(1.0, min(5.0, round($expeditionMult, 2)));
        $debrisPct = max(0, min(50, $debrisBonusPct));
        $dirMult = max(1.0, min(5.0, round($directiveMult, 2)));
        $endsAt = ($enabled && $durationHours > 0)
            ? (int)Date::now()->timestamp + (min(720, $durationHours) * 3600)
            : 0;

        $this->settings->set(self::KEY_ENABLED, $enabled ? '1' : '0');
        $this->settings->set(self::KEY_TITLE, $cleanTitle);
        $this->settings->set(self::KEY_ENDS_AT, $endsAt);
        $this->settings->set(self::KEY_EXPEDITION_MULT, (string)$expMult);
        $this->settings->set(self::KEY_DEBRIS_BONUS_PCT, $debrisPct);
        $this->settings->set(self::KEY_DIRECTIVE_MULT, (string)$dirMult);

        if ($enabled && $announceDiscord && $this->isActive()) {
            return $this->announceToDiscord();
        }

        return false;
    }

    public function stopEvent(): void
    {
        $this->settings->set(self::KEY_ENABLED, '0');
        $this->settings->set(self::KEY_ENDS_AT, 0);
    }

    private function announceToDiscord(): bool
    {
        try {
            if (!$this->discord->enabled()) {
                return false;
            }

            $summary = $this->getActiveSummary();
            if ($summary === null) {
                return false;
            }

            $lines = [
                ':zap: **Universe Event Live: ' . $summary['title'] . '**',
                'Active bonuses: **' . implode(' • ', $summary['badges']) . '**',
            ];
            if ($summary['ends_at'] > 0) {
                $lines[] = 'Ends: <t:' . $summary['ends_at'] . ':R> (' . Date::createFromTimestamp($summary['ends_at'])->utc()->format('Y-m-d H:i') . ' UTC)';
            }

            $this->discord->send(implode("\n", $lines));

            return true;
        } catch (Throwable $e) {
            Log::info('Universe event Discord announcement failed: ' . $e->getMessage());

            return false;
        }
    }

    private function rawExpeditionMultiplier(): float
    {
        return max(1.0, min(5.0, (float)$this->settings->get(self::KEY_EXPEDITION_MULT, '1')));
    }

    private function rawDebrisBonusPercentage(): int
    {
        return max(0, min(50, (int)$this->settings->get(self::KEY_DEBRIS_BONUS_PCT, 0)));
    }

    private function rawDirectiveMultiplier(): float
    {
        return max(1.0, min(5.0, (float)$this->settings->get(self::KEY_DIRECTIVE_MULT, '1')));
    }

    private function formatMultiplier(float $mult): string
    {
        return floor($mult) === $mult ? (string)(int)$mult : rtrim(rtrim(number_format($mult, 2, '.', ''), '0'), '.');
    }
}
