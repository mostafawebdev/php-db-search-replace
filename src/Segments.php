<?php

declare(strict_types=1);

namespace DbReplace;

/**
 * Breaks SQL into the parts a replacement may touch and the parts it must not.
 *
 * A dump is not text with quotes in it: the values are the only place a search
 * string means anything, and a table name, a column name or a comment that
 * happens to contain the search term must be left exactly as it was.
 */
final class Segments
{
    public const CODE = 'code';
    public const SINGLE = 'single';
    public const DOUBLE = 'double';
    public const BACKTICK = 'backtick';
    public const COMMENT = 'comment';

    /**
     * @return list<array{type: string, text: string}>
     */
    public static function tokenize(string $sql): array
    {
        $segments = [];
        $length = strlen($sql);
        $i = 0;
        $buffer = '';
        $type = self::CODE;

        $flush = function () use (&$segments, &$buffer, &$type): void {
            if ($buffer !== '') {
                $segments[] = ['type' => $type, 'text' => $buffer];
                $buffer = '';
            }
        };

        while ($i < $length) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($type === self::CODE) {
                if ($char === '#' || ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2])))) {
                    $flush();
                    $end = strpos($sql, "\n", $i);
                    $end = $end === false ? $length : $end + 1;
                    $segments[] = ['type' => self::COMMENT, 'text' => substr($sql, $i, $end - $i)];
                    $i = $end;
                    continue;
                }
                if ($char === '/' && $next === '*') {
                    $flush();
                    $end = strpos($sql, '*/', $i + 2);
                    $end = $end === false ? $length : $end + 2;
                    $segments[] = ['type' => self::COMMENT, 'text' => substr($sql, $i, $end - $i)];
                    $i = $end;
                    continue;
                }
                if ($char === "'" || $char === '"' || $char === '`') {
                    $flush();
                    $type = $char === "'" ? self::SINGLE : ($char === '"' ? self::DOUBLE : self::BACKTICK);
                    $buffer = $char;
                    $i++;
                    continue;
                }
                $buffer .= $char;
                $i++;
                continue;
            }

            // Inside a quoted run: copy verbatim, honouring backslash and doubled-quote escapes.
            if ($char === '\\' && $next !== '') {
                $buffer .= $char . $next;
                $i += 2;
                continue;
            }

            $closing = match ($type) {
                self::SINGLE => "'",
                self::DOUBLE => '"',
                default => '`',
            };

            if ($char === $closing) {
                if ($next === $closing) {
                    $buffer .= $char . $next;
                    $i += 2;
                    continue;
                }
                $buffer .= $char;
                $i++;
                $flush();
                $type = self::CODE;
                continue;
            }

            $buffer .= $char;
            $i++;
        }

        $flush();

        return $segments;
    }

    public static function isValue(string $type): bool
    {
        return $type === self::SINGLE || $type === self::DOUBLE;
    }

    /** The text between the quotes, still escaped the way the dump had it. */
    public static function inner(array $segment): string
    {
        return substr($segment['text'], 1, -1);
    }
}
