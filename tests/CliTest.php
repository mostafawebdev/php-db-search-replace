<?php

declare(strict_types=1);

namespace DbReplace\Tests;

use PHPUnit\Framework\TestCase;

final class CliTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/dbreplace-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    private function cli(string $arguments): array
    {
        $binary = __DIR__.'/../bin/dbreplace';
        $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($binary).' '.$arguments.' 2>&1';
        exec($command, $output, $code);

        return [$code, implode("\n", $output)];
    }

    private function dump(string $contents): string
    {
        $path = $this->dir.'/dump.sql';
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $path = $this->dump("INSERT INTO `t` VALUES ('old.example.com');");
        [$code, $output] = $this->cli('--file='.escapeshellarg($path).' --search=old.example.com --replace=new.example.com');

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Replacements:        1', $output);
        $this->assertStringContainsString('Dry run', $output);
        $this->assertStringContainsString('old.example.com', file_get_contents($path));
    }

    public function test_write_makes_a_backup_and_applies_the_change(): void
    {
        $path = $this->dump("INSERT INTO `t` VALUES ('old.example.com');");
        [$code] = $this->cli('--file='.escapeshellarg($path).' --search=old.example.com --replace=new.example.com --write');

        $this->assertSame(0, $code);
        $this->assertStringContainsString('new.example.com', file_get_contents($path));

        $backups = glob($path.'.bak-*') ?: [];
        $this->assertCount(1, $backups);
        $this->assertStringContainsString('old.example.com', file_get_contents($backups[0]));
        unlink($backups[0]);
    }

    public function test_nothing_matched_exits_with_two(): void
    {
        $path = $this->dump("INSERT INTO `t` VALUES ('nothing');");
        [$code, $output] = $this->cli('--file='.escapeshellarg($path).' --search=old.example.com --replace=x');

        $this->assertSame(2, $code);
        $this->assertStringContainsString('Nothing matched', $output);
    }

    public function test_json_output_carries_the_report(): void
    {
        $path = $this->dump("INSERT INTO `wp_options` VALUES ('old.example.com');");
        [$code, $output] = $this->cli('--file='.escapeshellarg($path).' --search=old.example.com --replace=new.example.com --json');

        $this->assertSame(0, $code);
        $report = json_decode($output, true);
        $this->assertSame(1, $report['replacements']);
        $this->assertSame(['wp_options' => 1], $report['by_table']);
        $this->assertFalse($report['written']);
    }

    public function test_usage_is_explained_without_arguments(): void
    {
        [$code, $output] = $this->cli('');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Usage', $output);
    }
}
