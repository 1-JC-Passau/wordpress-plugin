<?php

declare(strict_types=1);

namespace JcPassau\Ferien;

use WP_Error;

/**
 * Legt die bayerischen Schulferien eines Jahres als Squadeno-Schließzeiten an.
 *
 * Quelle: ferien-api.de. Bereits importierte Ferien (erkannt am API-Slug) werden
 * übersprungen, von Hand angelegte Schließzeiten nie angefasst, gelöscht wird nichts.
 */
final class Importer
{
    public const API_URL = 'https://ferien-api.de/api/v1/holidays/BY/%d';

    /** Squadeno: post type + meta keys (ClubSportsManager\WordPress\Meta\ClosureMeta) */
    public const POST_TYPE    = 'csmgr_schliesszeit';
    public const META_VON     = '_csmgr_schliesszeit_von';
    public const META_BIS     = '_csmgr_schliesszeit_bis';
    public const META_GELTUNG = '_csmgr_schliesszeit_geltung';
    public const CAPABILITY   = 'edit_others_csmgr_schliesszeiten';

    /** Eigener Meta-Key zur Wiedererkennung importierter Ferien */
    public const META_SLUG = '_jc_passau_ferien_slug';

    private const NAMES = [
        'winterferien'     => 'Frühjahrsferien',
        'fruehjahrsferien' => 'Frühjahrsferien',
        'osterferien'      => 'Osterferien',
        'pfingstferien'    => 'Pfingstferien',
        'sommerferien'     => 'Sommerferien',
        'herbstferien'     => 'Herbstferien',
        'weihnachtsferien' => 'Weihnachtsferien',
    ];

    public static function squadenoActive(): bool
    {
        return post_type_exists(self::POST_TYPE);
    }

    /**
     * @return array{imported: list<string>, skipped: list<string>}|WP_Error
     */
    public function import(int $year): array|WP_Error
    {
        $holidays = $this->fetch($year);
        if ($holidays instanceof WP_Error) {
            return $holidays;
        }

        $result = ['imported' => [], 'skipped' => []];

        foreach ($holidays as $holiday) {
            $title = $this->title($holiday['name'], $holiday['von']);

            if ($this->exists($holiday['slug'])) {
                $result['skipped'][] = $title;
                continue;
            }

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

            $result['imported'][] = $title;
        }

        return $result;
    }

    /**
     * @return list<array{name: string, slug: string, von: string, bis: string}>|WP_Error
     */
    private function fetch(int $year): array|WP_Error
    {
        $response = wp_remote_get(sprintf(self::API_URL, $year), ['timeout' => 15]);
        if ($response instanceof WP_Error) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 429) {
            return new WP_Error('jc_ferien_rate_limit', 'ferien-api.de hat das Abruflimit erreicht. Bitte später erneut versuchen.');
        }
        if ($code !== 200) {
            return new WP_Error('jc_ferien_http', sprintf('ferien-api.de antwortete mit HTTP %d.', $code));
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (! is_array($data) || $data === []) {
            return new WP_Error('jc_ferien_empty', sprintf('ferien-api.de lieferte keine Ferien für %d.', $year));
        }

        $holidays = [];
        foreach ($data as $entry) {
            $holiday = is_array($entry) ? $this->parse($entry) : null;
            if ($holiday === null) {
                return new WP_Error('jc_ferien_format', 'Unerwartetes Antwortformat von ferien-api.de – es wurde nichts importiert.');
            }
            $holidays[] = $holiday;
        }

        return $holidays;
    }

    /**
     * API-Datum "2027-02-08T00:00Z" (Mitternacht UTC) → "2027-02-08".
     * `end` ist der letzte Ferientag, Squadeno behandelt `bis` ebenfalls inklusiv.
     *
     * @param array<mixed> $entry
     * @return array{name: string, slug: string, von: string, bis: string}|null
     */
    private function parse(array $entry): ?array
    {
        $name  = $entry['name'] ?? null;
        $slug  = $entry['slug'] ?? null;
        $start = is_string($entry['start'] ?? null) ? substr($entry['start'], 0, 10) : '';
        $end   = is_string($entry['end'] ?? null) ? substr($entry['end'], 0, 10) : '';

        if (! is_string($name) || ! is_string($slug) || $slug === ''
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) !== 1
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) !== 1
            || $end < $start) {
            return null;
        }

        return ['name' => $name, 'slug' => $slug, 'von' => $start, 'bis' => $end];
    }

    private function title(string $name, string $von): string
    {
        $key   = strtolower(str_replace(['ü', 'ä', 'ö'], ['ue', 'ae', 'oe'], $name));
        $label = self::NAMES[$key] ?? mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');

        return $label . ' ' . substr($von, 0, 4);
    }

    private function exists(string $slug): bool
    {
        $ids = get_posts([
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'any',
            'meta_key'       => self::META_SLUG,
            'meta_value'     => $slug,
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'no_found_rows'  => true,
        ]);

        return $ids !== [];
    }
}
