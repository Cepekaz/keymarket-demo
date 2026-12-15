<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * Turns any text into a simple, comparable form for search:
 *
 *   "Marvel’s Spider-Man™ Remastered" -> "marvels spider man remastered"
 *   "God of War Ragnarök"             -> "god of war ragnarok"
 *
 * The same function is applied to product names (when they are saved, into
 * products.search_text) and to what the user types, so both sides always match.
 */
final class TextNormalizer
{
    private static ?\Transliterator $transliterator = null;

    public static function normalize(string $text): string
    {
        // 1. Trademark signs carry no meaning for search ("Pokémon®" must not end in "r").
        $text = str_replace(["\u{2122}", "\u{AE}", "\u{A9}"], '', $text);

        // 2. Accents and other alphabets -> plain ASCII, everything lowercase ("ö" -> "o").
        self::$transliterator ??= \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        $text = self::$transliterator?->transliterate($text) ?: mb_strtolower($text);

        // 3. Glue abbreviations and numbers: "s.t.a.l.k.e.r." -> "stalker", "battle.net" -> "battlenet",
        //    "40,000" -> "40000"; drop apostrophes so "marvel's" becomes "marvels" (not "marvel s").
        $text = preg_replace(['/(?<=[a-z0-9])\.(?=[a-z0-9])/', '/(?<=\d),(?=\d{3})/'], '', $text) ?? '';
        $text = str_replace(["'", '`'], '', $text);

        // 4. Everything that is not a letter or digit becomes a space ("spider-man" -> "spider man").
        $text = preg_replace('/[^a-z0-9]+/', ' ', $text) ?? '';

        // 5. Collapse repeated spaces.
        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    /**
     * Unique words of a normalized query, at most $max of them.
     *
     * @return list<string>
     */
    public static function words(string $normalized, int $max = 6): array
    {
        if ($normalized === '') {
            return [];
        }

        return array_slice(array_values(array_unique(explode(' ', $normalized))), 0, $max);
    }
}
