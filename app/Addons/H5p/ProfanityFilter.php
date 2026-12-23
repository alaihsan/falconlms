<?php

namespace App\Addons\H5p;

/**
 * Lightweight 100% offline profanity filter for Live Word Cloud sessions,
 * combining a built-in Indonesian/English blocklist with teacher-defined terms.
 */
final class ProfanityFilter
{
    /** @var list<string> */
    private const array DEFAULT_BLOCKED = [
        'anjing',
        'anjir',
        'bangsat',
        'bajingan',
        'bego',
        'bodoh',
        'goblok',
        'tolol',
        'kontol',
        'memek',
        'ngentot',
        'jancok',
        'pantek',
        'kimak',
        'fuck',
        'shit',
        'bitch',
        'asshole',
        'bastard',
    ];

    /**
     * Returns true if the text contains any blocked word (case-insensitive,
     * whole-word or substring for obvious profanity).
     *
     * @param  list<string>  $customWords
     */
    public static function containsProfanity(string $text, array $customWords = []): bool
    {
        $normalized = mb_strtolower(trim($text));

        if ($normalized === '') {
            return false;
        }

        $words = array_values(array_unique(array_filter(array_map(
            static fn (string $w): string => mb_strtolower(trim($w)),
            [...self::DEFAULT_BLOCKED, ...$customWords],
        ))));

        foreach ($words as $word) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/u', $normalized) === 1) {
                return true;
            }
        }

        return false;
    }
}
