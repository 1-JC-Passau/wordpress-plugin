<?php

declare(strict_types=1);

namespace JcPassau\Ferien;

use WP_Error;

/**
 * Gleicht die bayerischen Schulferien eines Jahres mit den Squadeno-Schließzeiten ab.
 *
 * Quelle: der offizielle iCalendar-Feed des Bayerischen Staatsministeriums für Unterricht
 * und Kultus. Jede importierte Schließzeit merkt sich die UID des Kalendereintrags
 * (`km:<UID>`). Ein erneuter Import desselben Jahres legt fehlende Ferien an, korrigiert
 * geänderte Daten und verschiebt importierte einzelne unterrichtsfreie Tage in den Papierkorb,
 * wenn sie abgewählt wurden.
 * Von Hand angelegte Schließzeiten werden nie angefasst.
 */
final class Importer
{
    public const FEED_URL = 'https://www.km.bayern.de/ferientermine-abonnieren';

    /** Squadeno: post type + meta keys (ClubSportsManager\WordPress\Meta\ClosureMeta) */
    public const POST_TYPE    = 'csmgr_schliesszeit';
    public const META_VON     = '_csmgr_schliesszeit_von';
    public const META_BIS     = '_csmgr_schliesszeit_bis';
    public const META_GELTUNG = '_csmgr_schliesszeit_geltung';
    public const CAPABILITY   = 'edit_others_csmgr_schliesszeiten';

    /** Eigener Meta-Key zur Wiedererkennung importierter Ferien */
    public const META_SLUG = '_jc_passau_ferien_slug';

    /** Präfix der Slugs aus dem Kultusministeriums-Feed (ältere Importe stammen von ferien-api.de) */
    private const SLUG_PREFIX = 'km:';

    private const SOURCE = 'Kalender des Kultusministeriums';

    public static function squadenoActive(): bool
    {
        return post_type_exists(self::POST_TYPE);
    }

    /**
     * @return array{created: list<string>, updated: list<string>, removed: list<string>, unchanged: list<string>}|WP_Error
     */
    public function import(int $year, bool $includeSingleDays): array|WP_Error
    {
        $holidays = $this->fetch();
        if ($holidays instanceof WP_Error) {
            return $holidays;
        }

        $ofYear = array_values(array_filter(
            $holidays,
            static fn (array $h): bool => (int) substr($h['von'], 0, 4) === $year
        ));
        if ($ofYear === []) {
            return new WP_Error('jc_ferien_empty', sprintf('Der %s enthält (noch) keine Ferien für %d.', self::SOURCE, $year));
        }

        $wanted = array_values(array_filter(
            $ofYear,
            static fn (array $h): bool => $includeSingleDays || $h['von'] !== $h['bis']
        ));

        $existing = $this->importedPosts($year, $wanted);
        $result   = ['created' => [], 'updated' => [], 'removed' => [], 'unchanged' => []];

        foreach ($wanted as $holiday) {
            $postId = $existing[$holiday['slug']] ?? null;
            unset($existing[$holiday['slug']]);

            if ($postId === null) {
                $title  = $this->title($holiday);
                $postId = wp_insert_post([
                    'post_type'   => self::POST_TYPE,
                    'post_status' => 'publish',
                    'post_title'  => $title,
                    'meta_input'  => [
                        self::META_VON     => $holiday['von'],
                        self::META_BIS     => $holiday['bis'],
                        self::META_GELTUNG => 'alle',
                        self::META_SLUG    => $holiday['slug'],
                    ],
                ], true);

                if ($postId instanceof WP_Error) {
                    return $postId;
                }
                $result['created'][] = $title;
                continue;
            }

            $title = get_the_title($postId);
            if (get_post_meta($postId, self::META_VON, true) === $holiday['von']
                && get_post_meta($postId, self::META_BIS, true) === $holiday['bis']) {
                $result['unchanged'][] = $title;
                continue;
            }

            update_post_meta($postId, self::META_VON, $holiday['von']);
            update_post_meta($postId, self::META_BIS, $holiday['bis']);
            $result['updated'][] = $title;
        }

        // Abgewählte Einträge (einzelne Tage) entfernen. Was nur nicht mehr im Feed steht, bleibt
        // stehen – der Feed deckt nur ein Zeitfenster ab, alte Schließzeiten sollen nicht verschwinden.
        $deselected = array_diff(array_column($ofYear, 'slug'), array_column($wanted, 'slug'));
        foreach (array_intersect_key($existing, array_flip($deselected)) as $postId) {
            $title = get_the_title($postId);
            if (wp_trash_post($postId) === false) {
                return new WP_Error('jc_ferien_trash', sprintf('„%s" konnte nicht entfernt werden.', $title));
            }
            $result['removed'][] = $title;
        }

        return $result;
    }

    /**
     * Importierte Schließzeiten des Jahres, nach Slug. Ältere Importe von ferien-api.de werden
     * anhand des Startdatums dem passenden Feed-Eintrag zugeordnet und auf dessen Slug umgestellt.
     *
     * @param list<array{name: string, slug: string, von: string, bis: string}> $wanted
     * @return array<string, int>
     */
    private function importedPosts(int $year, array $wanted): array
    {
        $ids = get_posts([
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'any',
            'fields'         => 'ids',
            'posts_per_page' => -1,
            'no_found_rows'  => true,
            'meta_query'     => [
                ['key' => self::META_SLUG, 'compare' => 'EXISTS'],
                ['key' => self::META_VON, 'value' => $year . '-', 'compare' => 'LIKE'],
            ],
        ]);

        $slugByVon = array_column($wanted, 'slug', 'von');
        $posts     = [];

        foreach ($ids as $id) {
            $slug = (string) get_post_meta($id, self::META_SLUG, true);
            $von  = (string) get_post_meta($id, self::META_VON, true);
            if (! str_starts_with($von, $year . '-')) {
                continue;
            }

            if (! str_starts_with($slug, self::SLUG_PREFIX)) {
                if (! isset($slugByVon[$von]) || isset($posts[$slugByVon[$von]])) {
                    continue; // Altimport ohne Gegenstück: nicht anfassen
                }
                $slug = $slugByVon[$von];
                update_post_meta($id, self::META_SLUG, $slug);
            }

            if (isset($posts[$slug])) {
                continue; // Duplikat: nur den ersten Treffer abgleichen
            }
            $posts[$slug] = (int) $id;
        }

        return $posts;
    }

    /**
     * @return list<array{name: string, slug: string, von: string, bis: string}>|WP_Error
     */
    private function fetch(): array|WP_Error
    {
        $response = wp_remote_get(self::FEED_URL, ['timeout' => 15]);
        if ($response instanceof WP_Error) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            return new WP_Error('jc_ferien_http', sprintf('Der %s antwortete mit HTTP %d.', self::SOURCE, $code));
        }

        $holidays = self::parseIcs(wp_remote_retrieve_body($response));
        if ($holidays === null) {
            return new WP_Error('jc_ferien_format', sprintf('Unerwartetes Format im %s – es wurde nichts geändert.', self::SOURCE));
        }

        return $holidays;
    }

    /**
     * Liest die ganztägigen VEVENTs eines iCalendar-Dokuments.
     * `DTEND` ist bei Ganztagsterminen exklusiv; Squadeno behandelt `bis` inklusiv → minus ein Tag.
     *
     * @return list<array{name: string, slug: string, von: string, bis: string}>|null null bei kaputtem Feed
     */
    public static function parseIcs(string $ics): ?array
    {
        if (! str_contains($ics, 'BEGIN:VCALENDAR')) {
            return null;
        }

        // Zeilen entfalten (RFC 5545, 3.1)
        $lines = explode("\n", preg_replace('/\r?\n[ \t]/', '', str_replace("\r\n", "\n", $ics)) ?? '');

        $holidays = [];
        $event    = null;

        foreach ($lines as $line) {
            $line = rtrim($line, "\r");
            if ($line === 'BEGIN:VEVENT') {
                $event = [];
                continue;
            }
            if ($line === 'END:VEVENT') {
                $holiday = is_array($event) ? self::toHoliday($event) : null;
                if ($holiday === null) {
                    return null;
                }
                $holidays[] = $holiday;
                $event      = null;
                continue;
            }
            if ($event === null || ! str_contains($line, ':')) {
                continue;
            }

            [$property, $value] = explode(':', $line, 2);
            $name               = strtoupper(explode(';', $property, 2)[0]);
            $event[$name]       = $value;
        }

        return $holidays === [] ? null : $holidays;
    }

    /**
     * @param array<string, string> $event
     * @return array{name: string, slug: string, von: string, bis: string}|null
     */
    private static function toHoliday(array $event): ?array
    {
        $uid   = trim($event['UID'] ?? '');
        $name  = trim(str_replace(['\\,', '\\;', '\\n', '\\N', '\\\\'], [',', ';', ' ', ' ', '\\'], $event['SUMMARY'] ?? ''));
        $start = self::date($event['DTSTART'] ?? '');
        if ($uid === '' || $name === '' || $start === null) {
            return null;
        }

        // Ohne DTEND dauert ein Ganztagstermin genau einen Tag.
        $end = isset($event['DTEND']) ? self::date($event['DTEND']) : $start->modify('+1 day');
        if ($end === null || $end <= $start) {
            return null;
        }

        return [
            'name' => $name,
            'slug' => self::SLUG_PREFIX . $uid,
            'von'  => $start->format('Y-m-d'),
            'bis'  => $end->modify('-1 day')->format('Y-m-d'),
        ];
    }

    private static function date(string $value): ?\DateTimeImmutable
    {
        if (preg_match('/^(\d{8})$/', trim($value), $m) !== 1) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Ymd', $m[1], new \DateTimeZone('UTC'));

        return $date === false ? null : $date;
    }

    /**
     * @param array{name: string, slug: string, von: string, bis: string} $holiday
     */
    private function title(array $holiday): string
    {
        $year = substr($holiday['von'], 0, 4);

        if (stripos($holiday['name'], 'ferien') !== false) {
            return $holiday['name'] . ' ' . $year;
        }

        // „unterrichtsfreie Tage" / „unterrichtsfreier Tag"
        if ($holiday['von'] === $holiday['bis']) {
            $day = new \DateTimeImmutable($holiday['von']);
            // Buß- und Bettag: Mittwoch zwischen 16. und 22. November
            if ($day->format('n') === '11' && $day->format('N') === '3' && (int) $day->format('j') >= 16 && (int) $day->format('j') <= 22) {
                return 'Buß- und Bettag ' . $year;
            }

            return 'Unterrichtsfreier Tag ' . $day->format('d.m.Y');
        }

        return in_array((int) substr($holiday['von'], 5, 2), [10, 11], true)
            ? 'Herbstferien ' . $year
            : 'Unterrichtsfreie Tage ' . $year;
    }
}
