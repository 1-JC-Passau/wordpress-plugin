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
    /** Merkt sich die Auswahl „einzelne unterrichtsfreie Tage einbeziehen" */
    private const OPTION_SINGLE_DAYS = 'jc_passau_ferien_single_days';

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

        $year       = isset($_POST['year']) ? (int) $_POST['year'] : 0;
        $singleDays = ! empty($_POST['single_days']);
        update_option(self::OPTION_SINGLE_DAYS, $singleDays ? '1' : '0', false);

        $result = in_array($year, self::years(), true)
            ? $this->importer->import($year, $singleDays)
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

        echo '<p>Gleicht die bayerischen Schulferien des gewählten Jahres mit den Squadeno-Schließzeiten (gültig für alle Sportarten) ab: '
            . 'fehlende Ferien werden angelegt, geänderte Termine korrigiert und abgewählte importierte Schließzeiten in den Papierkorb verschoben. '
            . 'Der Import kann jederzeit erneut ausgeführt werden. Von Hand angelegte Schließzeiten bleiben unverändert. '
            . 'Quelle: <a href="https://www.km.bayern.de/termine/ferien-und-feiertage" target="_blank" rel="noopener">Bayerisches Staatsministerium für Unterricht und Kultus</a>.</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(self::ACTION);
        echo '<p><label for="jc-ferien-year">Jahr </label><select id="jc-ferien-year" name="year">';
        foreach (self::years() as $year) {
            echo '<option value="' . esc_attr((string) $year) . '">' . esc_html((string) $year) . '</option>';
        }
        echo '</select></p>';
        echo '<p><label><input type="checkbox" name="single_days" value="1"' . checked(get_option(self::OPTION_SINGLE_DAYS) === '1', true, false) . '> '
            . 'Einzelne unterrichtsfreie Tage einbeziehen (z. B. Buß- und Bettag)</label></p><p>';
        submit_button('Ferien abgleichen', 'primary', 'submit', false);
        echo '</p></form>';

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
            'Ferien %d: %d neu, %d aktualisiert, %d entfernt, %d unverändert.',
            (int) $notice['year'],
            count($result['created']),
            count($result['updated']),
            count($result['removed']),
            count($result['unchanged'])
        );
        echo '<div class="notice notice-success"><p>' . esc_html($message) . '</p>';
        $labels = ['created' => 'Neu', 'updated' => 'Aktualisiert', 'removed' => 'In den Papierkorb verschoben'];
        foreach ($labels as $key => $label) {
            if ($result[$key] !== []) {
                echo '<p>' . esc_html($label . ': ' . implode(', ', $result[$key])) . '</p>';
            }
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
