<?php

declare(strict_types=1);

namespace DbReplace;

final class Result
{
    public string $sql = '';
    public int $replacements = 0;
    public int $statementsChanged = 0;
    public int $statementsUnchanged = 0;
    public int $statementsSkipped = 0;

    /** @var array<string, int> */
    public array $byTable = [];

    /** @var list<string> */
    public array $warnings = [];

    public function changed(): bool
    {
        return $this->replacements > 0;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        arsort($this->byTable);

        return [
            'replacements' => $this->replacements,
            'statements_changed' => $this->statementsChanged,
            'statements_unchanged' => $this->statementsUnchanged,
            'statements_skipped' => $this->statementsSkipped,
            'by_table' => $this->byTable,
            'warnings' => $this->warnings,
        ];
    }
}
