<?php
// Reads policy values from libsys_settings. Never hardcode a policy number.

function setting(string $key): string
{
    static $settings = null;

    if ($settings === null) {
        $settings = db()->query('SELECT setting_key, setting_value FROM dbo.libsys_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    if (!array_key_exists($key, $settings)) {
        throw new InvalidArgumentException("Unknown setting: $key");
    }

    return (string) $settings[$key];
}

function setting_int(string $key): int
{
    return (int) setting($key);
}
