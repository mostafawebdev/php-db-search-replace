<?php

declare(strict_types=1);

namespace DbReplace;

/**
 * Runs one search/replace across a dump and reports exactly what it changed.
 *
 * The rules, in order: only quoted values are touched, comments and identifiers
 * are never touched, a value that is PHP-serialized is rebuilt so its length
 * prefixes stay correct, and a statement can be skipped by table.
 */
final class Replacer
{
    /** @var list<string>|null */
    private ?array $tables;

    /** @var list<string> */
    private array $warnings = [];

    /**
     * @param array{tables?: list<string>|null, case_sensitive?: bool, serialized?: bool} $options
     */
    public function __construct(
        private readonly string $search,
        private readonly string $replace,
        private readonly array $options = [],
    ) {
        $tables = $options['tables'] ?? null;
        $this->tables = $tables === null || $tables === [] ? null : array_values(array_map('strval', $tables));
    }

    public function run(string $sql): Result
    {
        if ($this->search === '') {
            throw new \InvalidArgumentException('The search string cannot be empty.');
        }

        $result = new Result();
        $caseSensitive = (bool) ($this->options['case_sensitive'] ?? false);
        $handleSerialized = (bool) ($this->options['serialized'] ?? true);

        foreach (DumpReader::split($sql) as $statement) {
            $table = DumpReader::tableOf($statement);

            if ($this->tables !== null && ($table === null || ! in_array($table, $this->tables, true))) {
                $result->statementsSkipped++;
                $result->sql .= $statement;
                continue;
            }

            $segments = Segments::tokenize($statement);
            $statementHits = 0;
            $out = '';

            foreach ($segments as $segment) {
                if (! Segments::isValue($segment['type'])) {
                    $out .= $segment['text'];
                    continue;
                }

                $quote = $segment['text'][0];
                $raw = Segments::inner($segment);
                $style = Escapes::styleOf($raw, $quote);
                $value = Escapes::unescape($raw, $quote);
                $newValue = $value;
                $hits = 0;

                if ($handleSerialized && SerializedData::looksSerialized($value)) {
                    $attempt = SerializedData::replace($value, $this->search, $this->replace, $caseSensitive);
                    if ($attempt['handled']) {
                        $newValue = $attempt['value'];
                        $hits = $attempt['replacements'];
                    } else {
                        $this->warnings[] = sprintf(
                            'A serialized value in %s could not be rebuilt; it was replaced as plain text and may not unserialize.',
                            $table ?? 'an unnamed statement'
                        );
                        $newValue = $caseSensitive
                            ? str_replace($this->search, $this->replace, $value, $hits)
                            : str_ireplace($this->search, $this->replace, $value, $hits);
                    }
                } else {
                    $newValue = $caseSensitive
                        ? str_replace($this->search, $this->replace, $value, $hits)
                        : str_ireplace($this->search, $this->replace, $value, $hits);
                }

                if ($hits > 0) {
                    $statementHits += $hits;
                    $out .= $quote.Escapes::escape($newValue, $quote, $style).$quote;
                } else {
                    $out .= $segment['text'];
                }
            }

            if ($statementHits > 0) {
                $result->statementsChanged++;
                $result->replacements += $statementHits;
                $result->byTable[$table ?? '(no table)'] = ($result->byTable[$table ?? '(no table)'] ?? 0) + $statementHits;
            } else {
                $result->statementsUnchanged++;
            }

            $result->sql .= $out;
        }

        $result->warnings = array_values(array_unique($this->warnings));

        return $result;
    }
}
