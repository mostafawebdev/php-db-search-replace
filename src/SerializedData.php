<?php

declare(strict_types=1);

namespace DbReplace;

/**
 * Replacement inside PHP-serialized values, which is where naive tools break
 * WordPress sites: `s:11:"example.com"` becomes invalid the moment the string
 * gets longer or shorter, and the row silently fails to unserialize.
 */
final class SerializedData
{
    public static function looksSerialized(string $value): bool
    {
        $trimmed = trim($value);

        if ($trimmed === 'N;' || $trimmed === 'b:0;') {
            return true;
        }

        return (bool) preg_match('/^(?:a|s|i|d|b|O|C):\d+[:;]/', $trimmed);
    }

    /**
     * @return array{value: string, replacements: int, handled: bool}
     *         handled is false when the value could not be unserialized safely.
     */
    public static function replace(string $value, string $search, string $replace, bool $caseSensitive = false): array
    {
        if (! self::looksSerialized($value)) {
            return ['value' => $value, 'replacements' => 0, 'handled' => false];
        }

        $previous = ini_set('unserialize_callback_func', '');
        $data = @unserialize($value, ['allowed_classes' => false]);
        if ($previous !== false) {
            ini_set('unserialize_callback_func', $previous);
        }

        if ($data === false && trim($value) !== 'b:0;') {
            return ['value' => $value, 'replacements' => 0, 'handled' => false];
        }

        if (is_object($data) || self::containsObject($data)) {
            // An object with methods cannot be rebuilt without its class; leave the value alone.
            return ['value' => $value, 'replacements' => 0, 'handled' => false];
        }

        $count = 0;
        $walked = self::walk($data, $search, $replace, $caseSensitive, $count);

        return ['value' => serialize($walked), 'replacements' => $count, 'handled' => true];
    }

    private static function walk(mixed $data, string $search, string $replace, bool $caseSensitive, int &$count): mixed
    {
        if (is_string($data)) {
            $replaced = $caseSensitive
                ? str_replace($search, $replace, $data, $hits)
                : str_ireplace($search, $replace, $data, $hits);
            $count += $hits;

            return $replaced;
        }

        if (is_array($data)) {
            $out = [];
            foreach ($data as $key => $item) {
                $newKey = $key;
                if (is_string($key)) {
                    $newKey = $caseSensitive
                        ? str_replace($search, $replace, $key, $hits)
                        : str_ireplace($search, $replace, $key, $hits);
                    $count += $hits;
                }
                $out[$newKey] = self::walk($item, $search, $replace, $caseSensitive, $count);
            }

            return $out;
        }

        return $data;
    }

    private static function containsObject(mixed $data): bool
    {
        if (is_object($data)) {
            return true;
        }

        if (is_array($data)) {
            foreach ($data as $item) {
                if (self::containsObject($item)) {
                    return true;
                }
            }
        }

        return false;
    }
}
