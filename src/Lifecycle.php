<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

class Lifecycle
{
    public static function install(): void
    {
        Store::ensureMainPage();
    }

    public static function upgrade(string $from = '', string $to = ''): void
    {
        Store::ensureMainPage();
    }
}
