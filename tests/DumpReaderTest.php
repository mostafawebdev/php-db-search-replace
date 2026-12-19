<?php

declare(strict_types=1);

namespace DbReplace\Tests;

use DbReplace\DumpReader;
use PHPUnit\Framework\TestCase;

final class DumpReaderTest extends TestCase
{
    public function test_it_splits_statements_and_keeps_their_semicolons(): void
    {
        $sql = "SET NAMES utf8mb4;\nINSERT INTO `a` VALUES (1);\n";
        $statements = DumpReader::split($sql);

        $this->assertCount(2, $statements);
        $this->assertStringEndsWith(';', $statements[0]);
        $this->assertStringContainsString('INSERT INTO', $statements[1]);
    }

    public function test_a_semicolon_inside_a_value_does_not_split_the_statement(): void
    {
        $sql = "INSERT INTO `hours` VALUES ('Mon; 9-5'),('Tue; 9-5');";
        $statements = DumpReader::split($sql);

        $this->assertCount(1, $statements);
    }

    public function test_an_escaped_quote_does_not_end_the_value(): void
    {
        $sql = "INSERT INTO `t` VALUES ('it\\'s here; really');SELECT 1;";
        $statements = DumpReader::split($sql);

        $this->assertCount(2, $statements);
        $this->assertStringContainsString("it\\'s here; really", $statements[0]);
    }

    public function test_a_doubled_quote_does_not_end_the_value(): void
    {
        $sql = "INSERT INTO `t` VALUES ('it''s; fine');";
        $statements = DumpReader::split($sql);

        $this->assertCount(1, $statements);
    }

    public function test_a_semicolon_inside_a_backtick_name_does_not_split(): void
    {
        $sql = "CREATE TABLE `weird;name` (`id` int);";
        $this->assertCount(1, DumpReader::split($sql));
    }

    public function test_a_semicolon_inside_a_comment_does_not_split(): void
    {
        $sql = "-- one; two\nINSERT INTO `t` VALUES (1);";
        $this->assertCount(1, DumpReader::split($sql));
    }

    public function test_a_block_comment_is_not_split(): void
    {
        $sql = "/* a; b */\nINSERT INTO `t` VALUES (1);";
        $this->assertCount(1, DumpReader::split($sql));
    }

    public function test_the_last_statement_without_a_semicolon_is_kept(): void
    {
        $this->assertCount(1, DumpReader::split('INSERT INTO `t` VALUES (1)'));
    }

    public function test_it_names_the_table_of_the_statements_that_have_one(): void
    {
        $this->assertSame('wp_options', DumpReader::tableOf("INSERT INTO `wp_options` VALUES (1)"));
        $this->assertSame('wp_posts', DumpReader::tableOf("INSERT INTO wp_posts VALUES (1)"));
        $this->assertSame('wp_options', DumpReader::tableOf("UPDATE `wp_options` SET a = 1"));
        $this->assertSame('wp_options', DumpReader::tableOf("CREATE TABLE IF NOT EXISTS `wp_options` (id int)"));
        $this->assertSame('wp_options', DumpReader::tableOf("ALTER TABLE `wp_options` ADD `x` int"));
        $this->assertSame('wp_options', DumpReader::tableOf("DELETE FROM `wp_options` WHERE 1"));
        $this->assertNull(DumpReader::tableOf('SELECT 1'));
        $this->assertNull(DumpReader::tableOf('SET NAMES utf8mb4'));
    }

    public function test_a_statement_behind_a_comment_still_knows_its_table(): void
    {
        $statement = "-- a note; with a semicolon\nINSERT INTO `wp_meta` VALUES (1)";

        $this->assertSame('wp_meta', DumpReader::tableOf($statement));
    }

    public function test_a_statement_behind_a_block_comment_still_knows_its_table(): void
    {
        $this->assertSame('t', DumpReader::tableOf("/* note */\nINSERT INTO `t` VALUES (1)"));
    }
}
