<?php

declare(strict_types=1);

namespace JcPassau\Ferien;

use JcPassau\Admin\Menu;
use WP_Error;

/**
 * Admin-Seite „1. JC Passau → Schulferien": Jahr wählen, Import auslösen.
 */
final class ImportPage
{
    public const SLUG   = 'jc-passau-ferien';
    private const ACTION = 'jc_passau_ferien_import';

    public function __construct(private readonly Importer $importer)
    {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage']);
        add_action('admin_post_' . self::ACTION, [$this, 'handle']);
    }

    public function addPage(): void
    {
        add_submenu_page(Menu::SLUG, 'Schulferien', 'Schulferien', Importer::CAPABILITY, self::SLUG, [$this, 'render']);
    }

    public function handle(): void
    {
        if (! current_user_can(Importer::CAPABILITY)) {
            wp_die('Keine Berechtigung.', 403);
        }
        check_admin_referer(self::ACTION);

        $year   = isset($_POST['year']) ? (int) $_POST['year'] : 0;
        $result = in_array($year, self::years(), true)
            ? $this->importer->import($year)
            : new WP_Error('jc_ferien_year', 'Ungültiges Jahr.');

        set_transient(self::noticeKey(), ['year' => $year, 'result' => $result], 60);

        wp_safe_redirect(admin_url('admin.php?page=' . self::SLUG));
        exit;
    }

    public function render(): void
    {
        echo '<div class="wrap"><h1>Bayerische Schulferien importieren</h1>';

        $this->renderNotice();

        if (! Importer::squadenoActive()) {
            echo '<div class="notice notice-warning"><p>Squadeno ist nicht aktiv – Schließzeiten können nicht angelegt werden.</p></div></div>';

            return;
        }

        echo '<p>Legt alle bayerischen Schulferien des gewählten Jahres als Squadeno-Schließzeiten (gültig für alle Sportarten) an. '
            . 'Bereits importierte Ferien werden übersprungen, von Hand angelegte Schließzeiten bleiben unverändert. Quelle: ferien-api.de.</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
        echo '<label for="jc-ferien-year">Jahr </label><select id="jc-ferien-year" name="year">';
        foreach (self::years() as $year) {
            echo '<option value="' . esc_attr((string) $year) . '">' . esc_html((string) $year) . '</option>';
        }
        echo '</select> ';
        submit_button('Ferien importieren', 'primary', 'submit', false);
        echo '</form>';

        echo '<p><a href="' . esc_url(admin_url('edit.php?post_type=' . Importer::POST_TYPE)) . '">Zu den Schließzeiten</a></p></div>';
    }

    private function renderNotice(): void
    {
        $notice = get_transient(self::noticeKey());
        if (! is_array($notice)) {
            return;
        }
        delete_transient(self::noticeKey());

        $result = $notice['result'];
        if ($result instanceof WP_Error) {
            echo '<div class="notice notice-error"><p>' . esc_html($result->get_error_message()) . '</p></div>';

            return;
        }

        $message = sprintf(
            'Ferien %d: %d importiert, %d bereits vorhanden.',
            (int) $notice['year'],
            count($result['imported']),
            count($result['skipped'])
        );
        echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p>';
        if ($result['imported'] !== []) {
            echo '<p>' . esc_html('Neu: ' . implode(', ', $result['imported'])) . '</p>';
        }
        echo '</div>';
    }


    /** @return list<int> */
    private static function years(): array
    {
        $current = (int) wp_date('Y');

        return [$current, $current + 1];
    }

    private static function noticeKey(): string
    {
        return 'jc_passau_ferien_notice_' . get_current_user_id();
    }
}
