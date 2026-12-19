<?php

declare(strict_types=1);

namespace DbReplace\Tests;

use DbReplace\Diff;
use PHPUnit\Framework\TestCase;

final class DiffTest extends TestCase
{
    public function test_it_marks_changed_lines_and_keeps_the_rest(): void
    {
        $lines = Diff::lines("a\nb\nc", "a\nB\nc");

        $this->assertSame(['same', 'removed', 'added', 'same'], array_column($lines, 'type'));
        $this->assertSame('b', $lines[1]['text']);
        $this->assertSame('B', $lines[2]['text']);
    }

    public function test_identical_text_has_no_changes(): void
    {
        $lines = Diff::lines("a\nb", "a\nb");

        $this->assertSame(['same', 'same'], array_column($lines, 'type'));
    }

    public function test_a_shorter_second_text_still_reports_the_removal(): void
    {
        $lines = Diff::lines("a\nb", "a");

        $this->assertSame(['same', 'removed'], array_column($lines, 'type'));
    }
}
