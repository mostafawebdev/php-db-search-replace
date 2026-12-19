<?php

declare(strict_types=1);

namespace DbReplace;

/** A line diff that is good enough to preview a dump, without a dependency. */
final class Diff
{
    /**
     * @return list<array{type: string, text: string}>
     */
    public static function lines(string $before, string $after): array
    {
        $a = preg_split('/\R/', $before) ?: [];
        $b = preg_split('/\R/', $after) ?: [];
        $out = [];
        $length = max(count($a), count($b));

        for ($i = 0; $i < $length; $i++) {
            $left = $a[$i] ?? null;
            $right = $b[$i] ?? null;

            if ($left === $right) {
                $out[] = ['type' => 'same', 'text' => (string) $left];
            } else {
                if ($left !== null) {
                    $out[] = ['type' => 'removed', 'text' => $left];
                }
                if ($right !== null) {
                    $out[] = ['type' => 'added', 'text' => $right];
                }
            }
        }

        return $out;
    }
}
