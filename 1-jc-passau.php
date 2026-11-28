<?php
/**
 * Plugin Name:       1. JC Passau
 * Description:       Vereinsspezifische Erweiterungen für die Website des 1. JC Passau (u. a. Import der bayerischen Schulferien als Squadeno-Schließzeiten).
 * Version:           1.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            1. JC Passau
 * License:           GPL-2.0-or-later
 * Text Domain:       1-jc-passau
 */

declare(strict_types=1);

namespace JcPassau;

if (! defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/src/Admin/Menu.php';
require_once __DIR__ . '/src/Ferien/Importer.php';
require_once __DIR__ . '/src/Ferien/ImportPage.php';

if (is_admin()) {
    (new Admin\Menu())->register();
    (new Ferien\ImportPage(new Ferien\Importer()))->register();
}
