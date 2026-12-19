<?php

declare(strict_types=1);

namespace DbReplace;

/**
 * Splits a mysqldump file into statements and knows which table each one touches.
 *
 * The splitter is a small state machine rather than a regex because a dump is
 * full of semicolons inside quoted values ("Monday; 10am"), and a regex that
 * splits on them quietly corrupts the file.
 */
final class DumpReader
{
    /** @return list<string> the statements, each keeping its own trailing semicolon */
    public static function split(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);
        $state = 'code';

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            switch ($state) {
                case 'code':
                    if ($char === "'" ) {
                        $state = 'single';
                    } elseif ($char === '"') {
                        $state = 'double';
                    } elseif ($char === '`') {
                        $state = 'backtick';
                    } elseif ($char === '#' ) {
                        $state = 'line-comment';
                    } elseif ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) {
                        $state = 'line-comment';
                    } elseif ($char === '/' && $next === '*') {
                        $state = 'block-comment';
                        $buffer .= '/*';
                        $i++;
                        continue 2;
                    } elseif ($char === ';') {
                        $buffer .= ';';
                        $statements[] = $buffer;
                        $buffer = '';
                        continue 2;
                    }
                    $buffer .= $char;
                    break;

                case 'single':
                case 'double':
                    if ($char === '\\') {
                        $buffer .= $char . $next;
                        $i++;
                        break;
                    }
                    if (($state === 'single' && $char === "'") || ($state === 'double' && $char === '"')) {
                        // '' or "" inside a quoted value is an escaped quote, not the end.
                        if ($next === $char) {
                            $buffer .= $char . $next;
                            $i++;
                            break;
                        }
                        $state = 'code';
                    }
                    $buffer .= $char;
                    break;

                case 'backtick':
                    if ($char === '`') {
                        if ($next === '`') {
                            $buffer .= '``';
                            $i++;
                            break;
                        }
                        $state = 'code';
                    }
                    $buffer .= $char;
                    break;

                case 'line-comment':
                    if ($char === "\n") {
                        $state = 'code';
                    }
                    $buffer .= $char;
                    break;

                case 'block-comment':
                    if ($char === '*' && $next === '/') {
                        $buffer .= '*/';
                        $i++;
                        $state = 'code';
                        continue 2;
                    }
                    $buffer .= $char;
                    break;
            }
        }

        if (trim($buffer) !== '') {
            $statements[] = $buffer;
        }

        return $statements;
    }

    /** The table a statement writes to, or null for anything else. */
    public static function tableOf(string $statement): ?string
    {
        $statement = self::stripLeadingComments($statement);

        $patterns = [
            '/^\s*(?:INSERT|REPLACE)\s+(?:LOW_PRIORITY\s+|DELAYED\s+|HIGH_PRIORITY\s+|IGNORE\s+)*INTO\s+`?([A-Za-z0-9_$.]+)`?/i',
            '/^\s*UPDATE\s+(?:LOW_PRIORITY\s+|IGNORE\s+)*`?([A-Za-z0-9_$.]+)`?/i',
            '/^\s*DELETE\s+FROM\s+`?([A-Za-z0-9_$.]+)`?/i',
            '/^\s*ALTER\s+TABLE\s+`?([A-Za-z0-9_$.]+)`?/i',
            '/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_$.]+)`?/i',
            '/^\s*DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?`?([A-Za-z0-9_$.]+)`?/i',
            '/^\s*LOCK\s+TABLES\s+`?([A-Za-z0-9_$.]+)`?/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $statement, $matches) === 1) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * A dump usually carries a comment line directly above each statement, and a
     * statement that starts with a comment still belongs to the table below it.
     */
    public static function stripLeadingComments(string $statement): string
    {
        $text = ltrim($statement);

        while (true) {
            if (str_starts_with($text, '--') || str_starts_with($text, '#')) {
                $end = strpos($text, "\n");
                if ($end === false) {
                    return '';
                }
                $text = ltrim(substr($text, $end + 1));
                continue;
            }

            if (str_starts_with($text, '/*')) {
                $end = strpos($text, '*/');
                if ($end === false) {
                    return '';
                }
                $text = ltrim(substr($text, $end + 2));
                continue;
            }

            return $text;
        }
    }
}
