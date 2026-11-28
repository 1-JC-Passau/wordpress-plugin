<?php

declare(strict_types=1);

namespace JcPassau\Admin;

/**
 * Eigenes Top-Level-Menü „1. JC Passau" mit einer Übersichtsseite;
 * Features hängen sich über add_submenu_page(Menu::SLUG, ...) als Unterseiten ein.
 */
final class Menu
{
    public const SLUG = 'jc-passau';

    public function register(): void
    {
        // Priorität 9: das Top-Level-Menü muss vor den Unterseiten der Features existieren.
        add_action('admin_menu', [$this, 'addMenu'], 9);
    }

    public function addMenu(): void
    {
        add_menu_page('1. JC Passau', '1. JC Passau', 'edit_posts', self::SLUG, [$this, 'render'], 'dashicons-groups', 58);
        add_submenu_page(self::SLUG, 'Übersicht', 'Übersicht', 'edit_posts', self::SLUG, [$this, 'render']);
    }

    public function render(): void
    {
        global $submenu;

        echo '<div class="wrap"><h1>1. JC Passau</h1><p>Vereinsspezifische Erweiterungen der Website.</p><ul>';
        foreach ($submenu[self::SLUG] ?? [] as $item) {
            if ($item[2] === self::SLUG || ! current_user_can($item[1])) {
                continue;
            }
            echo '<li><a href="' . esc_url(admin_url('admin.php?page=' . $item[2])) . '">' . esc_html($item[0]) . '</a></li>';
        }
        echo '</ul></div>';
    }
}
