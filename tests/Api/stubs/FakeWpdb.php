<?php

namespace AITranslate\Tests\Api\Stubs;

/**
 * Just enough $wpdb for AI_Segment_Store::get_many() and set_many(). prepare() keeps the values
 * readable in the "SQL" so that the query methods can take them out again.
 */
final class FakeWpdb
{
    public string $prefix = 'wp_';

    public function prepare(string $sql, ...$args): string
    {
        $values = is_array($args[0] ?? null) ? $args[0] : $args;
        return $sql . '{{' . base64_encode((string) json_encode($values)) . '}}';
    }

    private static function values(string $sql): array
    {
        preg_match_all('/\{\{([^}]*)\}\}/', $sql, $m);
        return array_map(static fn(string $v): array => json_decode(base64_decode($v), true), $m[1]);
    }

    /** SELECT seg_hash, translation: values are language, minimum time, hashes. */
    public function get_results(string $sql): array
    {
        $values = self::values($sql)[0];
        $stored = FakeWp::$segments[$values[0]] ?? [];
        $rows = [];
        foreach (array_slice($values, 2) as $hash) {
            if (isset($stored[$hash])) {
                $rows[] = ['seg_hash' => $hash, 'translation' => $stored[$hash]];
            }
        }
        return $rows;
    }

    /** INSERT: one prepared group (language, hash, type, translation, time) per row. */
    public function query(string $sql): int
    {
        $rows = self::values($sql);
        foreach ($rows as [$lang, $hash, , $text]) {
            FakeWp::$segments[$lang][$hash] = $text;
        }
        return count($rows);
    }
}
