<?php

namespace OGame\Enums;

enum AllianceClass: int
{
    case WARRIORS = 1;
    case TRADERS = 2;
    case RESEARCHERS = 3;

    public const CHANGE_COST = 400000;

    public function getName(): string
    {
        return match ($this) {
            self::WARRIORS => __('t_ingame.alliance.class_warriors'),
            self::TRADERS => __('t_ingame.alliance.class_traders'),
            self::RESEARCHERS => __('t_ingame.alliance.class_researchers'),
        };
    }

    /**
     * CSS class matching Iron Armada's alliance class emblems (warrior, trader, explorer).
     */
    public function getMachineName(): string
    {
        return match ($this) {
            self::WARRIORS => 'warrior',
            self::TRADERS => 'trader',
            self::RESEARCHERS => 'explorer',
        };
    }
}
