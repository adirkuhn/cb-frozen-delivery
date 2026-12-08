<?php

namespace CbFrozenDelivery\Infrastructure;

use CbFrozenDelivery\Domain\Settings;

final class SettingsStore
{
    public const OPTION = 'cb_frozen_delivery_settings';

    public static function load(): Settings
    {
        return Settings::fromArray((array) get_option(self::OPTION, []));
    }

    public static function save(Settings $settings): void
    {
        update_option(self::OPTION, $settings->toArray(), true);
    }
}
