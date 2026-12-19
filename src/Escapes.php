<?php

declare(strict_types=1);

namespace DbReplace;

/** The two escaping conventions a mysqldump can use inside a quoted value. */
final class Escapes
{
    public static function unescape(string $value, string $quote): string
    {
        $out = str_replace(['\\\\', "\\$quote"], ['\\', $quote], $value);
        $out = str_replace([$quote.$quote], [$quote], $out);

        return strtr($out, [
            '\\n' => "\n",
            '\\r' => "\r",
            '\\t' => "\t",
            '\\0' => "\0",
            '\\Z' => "\x1a",
        ]);
    }

    /** Which convention the value already uses, so a change does not rewrite the rest of it. */
    public static function styleOf(string $raw, string $quote): string
    {
        return str_contains($raw, $quote.$quote) ? 'doubled' : 'backslash';
    }

    public static function escape(string $value, string $quote, string $style = 'backslash'): string
    {
        $out = strtr($value, [
            '\\' => '\\\\',
            "\0" => '\\0',
            "\n" => '\\n',
            "\r" => '\\r',
            "\t" => '\\t',
            "\x1a" => '\\Z',
        ]);

        if ($style === 'doubled') {
            return str_replace($quote, $quote.$quote, $out);
        }

        return str_replace($quote, '\\'.$quote, $out);
    }
}
