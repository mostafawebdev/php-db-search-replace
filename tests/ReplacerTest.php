<?php

declare(strict_types=1);

namespace DbReplace\Tests;

use DbReplace\Replacer;
use PHPUnit\Framework\TestCase;

final class ReplacerTest extends TestCase
{
    private function replace(string $sql, string $search = 'old.example.com', string $replace = 'new.example.com', array $options = []): \DbReplace\Result
    {
        return (new Replacer($search, $replace, $options))->run($sql);
    }

    public function test_it_replaces_inside_values(): void
    {
        $result = $this->replace("INSERT INTO `t` VALUES ('https://old.example.com');");

        $this->assertSame(1, $result->replacements);
        $this->assertStringContainsString('https://new.example.com', $result->sql);
    }

    public function test_it_never_touches_an_identifier_that_looks_like_the_search(): void
    {
        $sql = "CREATE TABLE `old.example.com` (`old.example.com` int);";
        $result = $this->replace($sql);

        $this->assertSame(0, $result->replacements);
        $this->assertSame($sql, $result->sql);
    }

    public function test_it_never_touches_a_comment(): void
    {
        $sql = "-- old.example.com stays\nINSERT INTO `t` VALUES ('old.example.com');";
        $result = $this->replace($sql);

        $this->assertSame(1, $result->replacements);
        $this->assertStringContainsString('-- old.example.com stays', $result->sql);
        $this->assertStringContainsString("'new.example.com'", $result->sql);
    }

    public function test_it_replaces_every_occurrence_in_a_multi_row_insert(): void
    {
        $sql = "INSERT INTO `t` VALUES ('old.example.com'),('old.example.com/a'),('other');";
        $result = $this->replace($sql);

        $this->assertSame(2, $result->replacements);
    }

    public function test_it_is_case_insensitive_by_default(): void
    {
        $result = $this->replace("INSERT INTO `t` VALUES ('OLD.EXAMPLE.COM');");
        $this->assertSame(1, $result->replacements);
    }

    public function test_case_sensitive_mode_skips_a_different_case(): void
    {
        $result = $this->replace("INSERT INTO `t` VALUES ('OLD.EXAMPLE.COM');", 'old.example.com', 'new.example.com', ['case_sensitive' => true]);
        $this->assertSame(0, $result->replacements);
    }

    public function test_it_escapes_the_replacement_so_the_value_stays_one_value(): void
    {
        $result = $this->replace("INSERT INTO `t` VALUES ('a old.example.com b');", 'old.example.com', "it's");

        $this->assertStringContainsString("'a it\\'s b'", $result->sql);
    }

    public function test_a_value_with_an_escaped_quote_survives(): void
    {
        $result = $this->replace("INSERT INTO `t` VALUES ('it\\'s old.example.com');");

        $this->assertSame(1, $result->replacements);
        $this->assertStringContainsString("it\\'s new.example.com", $result->sql);
    }

    public function test_a_value_with_a_doubled_quote_survives(): void
    {
        $result = $this->replace("INSERT INTO `t` VALUES ('it''s old.example.com');");

        $this->assertSame(1, $result->replacements);
        $this->assertStringContainsString("it''s new.example.com", $result->sql);
    }

    public function test_it_keeps_a_serialized_value_valid(): void
    {
        $serialized = serialize(['site' => 'https://old.example.com', 'tagline' => 'hello']);
        $sql = "INSERT INTO `wp_options` VALUES (1,'site',$serialized);";
        $result = $this->replace($sql, 'old.example.com', 'new.example.com');

        $this->assertSame(1, $result->replacements);
        $this->assertStringContainsString('s:23:"https://new.example.com"', $result->sql);
        $this->assertSame([], $result->warnings);
    }

    public function test_a_serialized_value_that_cannot_be_rebuilt_warns(): void
    {
        $sql = "INSERT INTO `wp_options` VALUES (1,'broken','a:1:{s:3:\"url\";s:99:\"old.example.com\";}');";
        $result = $this->replace($sql);

        $this->assertSame(1, $result->replacements);
        $this->assertNotEmpty($result->warnings);
        $this->assertStringContainsString('may not unserialize', $result->warnings[0]);
    }

    public function test_switching_serialized_handling_off_shows_why_it_is_on(): void
    {
        $serialized = serialize(['site' => 'https://old.example.com']);
        $sql = "INSERT INTO `wp_options` VALUES (1,'site','".$serialized."');";

        // With the default setting the edit leaves a value that still reads.
        $fixed = $this->replace($sql, 'old.example.com', 'much-longer.example.com');
        $this->assertSame(1, $fixed->replacements);
        $fixedValue = substr($fixed->sql, (int) strpos($fixed->sql, 'a:1:'), -3);
        $this->assertSame('https://much-longer.example.com', unserialize($fixedValue)['site']);

        // Without it the text changes and the length prefix does not, so the value is broken.
        $broken = $this->replace($sql, 'old.example.com', 'much-longer.example.com', ['serialized' => false]);
        $brokenValue = substr($broken->sql, (int) strpos($broken->sql, 'a:1:'), -3);
        $this->assertFalse(@unserialize($brokenValue));
    }

    public function test_a_table_filter_only_touches_those_tables(): void
    {
        $sql = "INSERT INTO `wp_options` VALUES ('old.example.com');\nINSERT INTO `wp_posts` VALUES ('old.example.com');";
        $result = $this->replace($sql, 'old.example.com', 'new.example.com', ['tables' => ['wp_options']]);

        $this->assertSame(1, $result->replacements);
        $this->assertStringContainsString("'new.example.com'", $result->sql);
        $this->assertStringContainsString("`wp_posts` VALUES ('old.example.com')", $result->sql);
        $this->assertSame(1, $result->statementsSkipped);
    }

    public function test_the_report_counts_each_table(): void
    {
        $sql = "INSERT INTO `wp_options` VALUES ('old.example.com'),('old.example.com');\n"
            ."INSERT INTO `wp_posts` VALUES ('old.example.com');";
        $result = $this->replace($sql);

        $this->assertSame(['wp_options' => 2, 'wp_posts' => 1], $result->toArray()['by_table']);
        $this->assertSame(2, $result->statementsChanged);
    }

    public function test_an_unchanged_statement_comes_back_byte_for_byte(): void
    {
        $sql = "INSERT INTO `t` VALUES ('nothing to see');";
        $result = $this->replace($sql);

        $this->assertSame(0, $result->replacements);
        $this->assertSame($sql, $result->sql);
        $this->assertSame(1, $result->statementsUnchanged);
    }

    public function test_an_empty_search_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->replace('INSERT INTO `t` VALUES (1);', '', 'x');
    }

    public function test_the_whole_file_is_preserved_outside_the_values(): void
    {
        $sql = "-- header\nSET NAMES utf8mb4;\nINSERT INTO `t` VALUES ('old.example.com');\n/* end */\n";
        $result = $this->replace($sql);

        $this->assertStringStartsWith("-- header\nSET NAMES utf8mb4;", $result->sql);
        $this->assertStringEndsWith("/* end */\n", $result->sql);
    }

    public function test_a_json_value_is_replaced_as_plain_text(): void
    {
        $sql = "INSERT INTO `meta` VALUES ('{\"site\":\"https://old.example.com\"}');";
        $result = $this->replace($sql);

        $this->assertSame(1, $result->replacements);
        $this->assertStringContainsString('"site":"https://new.example.com"', $result->sql);
    }
}
