<?php

namespace App\Addons\H5p\Library;

/**
 * The official libraries have no Indonesian translation, so the texts of
 * their forms and buttons are translated with a word list.
 */
final class IndonesianTexts
{
    /** @var array<string, string>|null */
    private static ?array $texts = null;

    /**
     * A translation file in H5P's own format, made from the semantics of a library.
     */
    public static function language(string $folder): string|false
    {
        $semantics = self::semantics($folder);
        $english = is_file($folder.'/language/en.json')
            ? json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($folder.'/language/en.json')), true)
            : null;
        // The texts of the editor's own tools.
        $strings = is_array($english) && is_array($english['libraryStrings'] ?? null) ? $english['libraryStrings'] : [];

        if ($semantics === null && $strings === []) {
            return false;
        }

        return json_encode(
            array_filter([
                'semantics' => array_map(fn (mixed $field): object => self::field($field), $semantics ?? []),
                'libraryStrings' => array_map(fn (mixed $text): mixed => is_string($text) ? self::translate($text) ?? $text : $text, $strings),
            ]),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return list<mixed>|null
     */
    public static function semantics(string $folder): ?array
    {
        $json = is_file($folder.'/semantics.json') ? (string) file_get_contents($folder.'/semantics.json') : '';
        $semantics = json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', $json), true);

        return is_array($semantics) ? array_values($semantics) : null;
    }

    /**
     * The default values of a library's form, in Indonesian.
     *
     * @return array<string, mixed>
     */
    public static function defaults(string $folder): array
    {
        return self::defaultsOf(self::semantics($folder) ?? []);
    }

    /**
     * @param  array<array-key, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function defaultsOf(array $fields): array
    {
        $defaults = [];

        foreach ($fields as $field) {
            if (! is_array($field) || ! is_string($field['name'] ?? null)) {
                continue;
            }

            $children = is_array($field['fields'] ?? null) ? array_values($field['fields']) : [];

            // A group with a single field is stored without the group.
            if (($field['type'] ?? null) === 'group' && count($children) > 1) {
                $defaults[$field['name']] = (object) self::defaultsOf($children);
            } elseif (array_key_exists('default', $field)) {
                $default = $field['default'];
                $defaults[$field['name']] = ($field['type'] ?? null) === 'text' && is_string($default)
                    ? self::translate($default) ?? $default
                    : $default;
            }
        }

        return $defaults;
    }

    public static function translate(string $text): ?string
    {
        if (self::$texts === null) {
            /** @var array<string, string> $texts */
            $texts = json_decode((string) file_get_contents(resource_path('h5p/id.json')), true, flags: JSON_THROW_ON_ERROR);
            self::$texts = $texts;
        }

        return self::$texts[$text] ?? null;
    }

    private static function field(mixed $field): object
    {
        $translated = [];

        if (! is_array($field)) {
            return (object) $translated;
        }

        foreach (['label', 'entity', 'description', 'placeholder'] as $key) {
            if (is_string($field[$key] ?? null) && ($text = self::translate($field[$key])) !== null) {
                $translated[$key] = $text;
            }
        }

        // The default of a choice is a code, not a text.
        if (($field['type'] ?? null) === 'text' && is_string($field['default'] ?? null)
            && ($text = self::translate($field['default'])) !== null) {
            $translated['default'] = $text;
        }

        if (($field['type'] ?? null) === 'select' && is_array($field['options'] ?? null)) {
            $translated['options'] = array_map(fn (mixed $option): object => (object) (
                is_array($option) && is_string($option['label'] ?? null) && ($text = self::translate($option['label'])) !== null
                    ? ['label' => $text]
                    : []
            ), array_values($field['options']));
        }

        if (is_array($field['fields'] ?? null)) {
            $translated['fields'] = array_map(fn (mixed $child): object => self::field($child), array_values($field['fields']));
        }

        if (is_array($field['field'] ?? null)) {
            $translated['field'] = self::field($field['field']);
        }

        return (object) $translated;
    }
}
