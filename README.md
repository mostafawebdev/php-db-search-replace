# PHP database search &amp; replace

Change one string across a MySQL dump without breaking the site it came from. One command,
a dry run by default, and PHP-serialized values come out still readable.

![The demo](docs/screenshots/demo.png)

## The problem it solves

Moving a WordPress site from `old.example.com` to `new.example.com` looks like a one-line
`sed`, and then the site half-works: widgets disappear, theme settings reset, the customizer
comes back empty. The cause is almost always the same. Values like

```
a:2:{s:6:"custom";a:1:{s:4:"logo";s:32:"https://old.example.com/logo.png";}}
```

carry their own byte lengths. A text replacement changes the string and leaves the number
behind, so `unserialize()` refuses the row and WordPress quietly drops it. A tool that does
not know about this corrupts a database while reporting success.

## What it does

- Replaces only inside quoted values. Identifiers, table names and comments are never touched,
  even when they contain the search string.
- Rebuilds PHP-serialized values instead of editing their bytes: it unserializes, walks the
  array, replaces in the values and the keys, and re-serializes, so every length prefix is
  correct afterwards.
- Refuses to guess. A serialized value that cannot be unserialized is reported as a warning
  and replaced as plain text, which the report says out loud.
- Dry run by default. `--write` copies the file to `dump.sql.bak-YYYYmmdd-HHmmss` first.
- `--tables=wp_options,wp_posts` limits the run to those tables; the report says how many
  statements were skipped.
- Reports the total, the count per table, and a diff preview of the first changes.
- `--json` for scripting; exit code 0 when something changed, 2 when nothing matched, 1 on bad
  usage.
- Keeps the dump's own escaping style: a value written with `''` stays `''`, one written with
  `\'` stays `\'`.

## Usage

```bash
composer install

# see what would change
php bin/dbreplace --file=dump.sql --search=old.example.com --replace=new.example.com

# only the options table, case sensitive, then apply it
php bin/dbreplace --file=dump.sql --search=Old.example.com --replace=new.example.com \
    --tables=wp_options --case-sensitive --write

# machine readable
php bin/dbreplace --file=dump.sql --search=old.example.com --replace=new.example.com --json
```

The demo in `public/index.php` runs the same engine in a page: paste a dump, see the counts,
the diff and the result. It is a dry run; nothing is written and nothing touches a database.

## How it works

| Step | Class | What it does |
| --- | --- | --- |
| Split | `DumpReader` | A state machine that splits on `;` outside quotes and comments, and names the table of each statement, even behind a comment line |
| Tokenize | `Segments` | Separates code, quoted values, backtick names and comments |
| Unescape | `Escapes` | Handles both `''` and `\'`, and remembers which one the file used |
| Replace | `SerializedData` | Rebuilds serialized arrays safely, or reports that it cannot |
| Orchestrate | `Replacer` | Applies the table filter, counts per table, collects warnings |
| Show | `Diff` | A line diff for the preview |

## Tests

46 tests, `composer test` (PHPUnit):

- `DumpReaderTest` (11) - splitting around semicolons in values, escaped and doubled quotes,
  backticks, line and block comments, a missing final semicolon, and table detection for
  INSERT, UPDATE, DELETE, CREATE, ALTER and a statement behind a comment.
- `SerializedDataTest` (9) - recognising serialized values, replacing inside nested arrays and
  keys, keeping the length prefixes right for longer and shorter replacements, case sensitivity,
  and refusing broken values and values that hold objects.
- `ReplacerTest` (18) - values replaced, identifiers and comments untouched, multi-row inserts,
  case modes, escaping preserved, serialized values rebuilt, a warning when they cannot be,
  the table filter, per-table counts, byte-for-byte output for an unchanged file.
- `DiffTest` (3) and `CliTest` (5) - the diff shapes, a dry run changing nothing, `--write`
  making a backup and applying the change, the exit codes, the JSON report and the usage text.

## Limits

- MySQL dumps only. A PostgreSQL dump uses different escaping and is not handled.
- Serialized PHP only. JSON needs no length prefixes, so it is replaced as plain text.
- Values that hold PHP objects are left alone: they cannot be rebuilt without their classes.
- The splitter does not understand MySQL's `DELIMITER` blocks for stored procedures.
- `--write` rewrites the file in place, after a backup; it does not stream, so a very large dump
  is read into memory.

## License

MIT, Mostafa Ahmed.
