<?php

declare(strict_types=1);

// No Composer on the demo host: the same classes load with a tiny autoloader.
// The folder may hold index.php next to src/ (a flat deploy) or inside public/ (this repo).
$base = is_dir(__DIR__.'/src') ? __DIR__ : dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($base): void {
    $prefix = 'DbReplace\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }
    $file = $base.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) {
        require $file;
    }
});

use DbReplace\Diff;
use DbReplace\Replacer;

$sample = file_get_contents($base.'/examples/sample-dump.sql') ?: '';
$sql = $_POST['sql'] ?? $sample;
$search = $_POST['search'] ?? 'old.example.com';
$replace = $_POST['replace'] ?? 'new.example.com';
$caseSensitive = isset($_POST['case_sensitive']);
$serialized = ! isset($_POST['no_serialized']) || ! $_POST;
$tablesInput = trim((string) ($_POST['tables'] ?? ''));
$tables = $tablesInput === '' ? null : array_map('trim', explode(',', $tablesInput));

$result = null;
$error = null;
$diff = [];

// The page always shows the result of the current form, so a visitor sees what the
// tool does before touching anything. Nothing is written either way.
if ($search !== '') {
    try {
        $replacer = new Replacer($search, $replace, [
            'tables' => $tables,
            'case_sensitive' => $caseSensitive,
            'serialized' => $serialized,
        ]);
        $result = $replacer->run($sql);
        $diff = Diff::lines($sql, $result->sql);
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DB search &amp; replace · a dump editor that keeps serialized data valid</title>
    <style>
        :root { --bg:#f6f7f9; --panel:#fff; --ink:#14161a; --muted:#6b7280; --line:#e3e6ea;
                --add:#e7f6ee; --add-ink:#14663d; --del:#fdeceb; --del-ink:#a52a1a; --warn:#8a5a00; --warn-bg:#fff6e0; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--bg); color:var(--ink); font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif; }
        .wrap { max-width: 1080px; margin: 0 auto; padding: 26px 20px 60px; }
        h1 { font-size: 22px; margin: 0; letter-spacing: -0.01em; }
        .sub { color: var(--muted); margin: 4px 0 0; }
        .notice { margin: 16px 0 0; background: var(--warn-bg); border: 1px solid #f0d9a0; color: var(--warn); padding: 10px 14px; border-radius: 8px; font-size: 13.5px; }
        form, .card { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; margin-top: 14px; }
        label span { display: block; font-size: 12px; color: var(--muted); margin-bottom: 4px; }
        input[type=text], textarea { width: 100%; font: 13px/1.5 ui-monospace,SFMono-Regular,Menlo,monospace; color: var(--ink);
              background: #fbfcfd; border: 1px solid var(--line); border-radius: 8px; padding: 9px 10px; }
        textarea { resize: vertical; min-height: 180px; }
        .row { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; margin-top: 12px; }
        .opts { display: flex; gap: 18px; align-items: center; margin-top: 12px; font-size: 13.5px; color: var(--muted); flex-wrap: wrap; }
        button { font: inherit; border-radius: 8px; border: 1px solid #1f6feb; background: #1f6feb; color: #fff; font-weight: 600; padding: 9px 16px; cursor: pointer; }
        h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin: 0 0 10px; }
        .stats { display: flex; gap: 26px; flex-wrap: wrap; margin-bottom: 8px; }
        .stats b { display: block; font-size: 20px; font-variant-numeric: tabular-nums; }
        .stats div { color: var(--muted); font-size: 12.5px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 6px; }
        th { text-align: left; color: var(--muted); font-size: 11px; text-transform: uppercase; letter-spacing: .05em; padding: 0 8px 6px; }
        td { padding: 6px 8px; border-top: 1px solid var(--line); }
        td.num { text-align: right; font-variant-numeric: tabular-nums; }
        pre { background: #0f1115; color: #e6e8eb; border-radius: 10px; padding: 14px; overflow: auto; font: 12.5px/1.6 ui-monospace,SFMono-Regular,Menlo,monospace; max-height: 460px; }
        .line { display: block; white-space: pre-wrap; word-break: break-word; padding: 0 6px; }
        .line.added { background: var(--add); color: var(--add-ink); }
        .line.removed { background: var(--del); color: var(--del-ink); text-decoration: line-through; text-decoration-color: rgba(165,42,26,.4); }
        .warning { background: var(--warn-bg); border: 1px solid #f0d9a0; color: var(--warn); border-radius: 8px; padding: 8px 12px; font-size: 13px; margin-top: 10px; }
        .error { background: var(--del); color: var(--del-ink); border-radius: 8px; padding: 10px 12px; margin-top: 12px; font-size: 13.5px; }
        .muted { color: var(--muted); }
        code { background: #eef1f4; padding: 1px 5px; border-radius: 4px; font-size: 12.5px; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Database search &amp; replace</h1>
    <p class="sub">Paste a dump, change one string, and see exactly what would change before anything is written.</p>

    <p class="notice">
        Demo with an invented dump: a fake site, fake options, fake posts. Nothing here touches a database and
        nothing is saved. The same engine runs on a real file with <code>bin/dbreplace --write</code>.
    </p>

    <form method="post">
        <label>
            <span>Dump</span>
            <textarea name="sql" spellcheck="false"><?= $e($sql) ?></textarea>
        </label>
        <div class="row">
            <label><span>Search</span><input type="text" name="search" value="<?= $e($search) ?>"></label>
            <label><span>Replace with</span><input type="text" name="replace" value="<?= $e($replace) ?>"></label>
            <label><span>Only these tables (comma separated, empty for all)</span><input type="text" name="tables" value="<?= $e($tablesInput) ?>"></label>
        </div>
        <div class="opts">
            <label><input type="checkbox" name="case_sensitive" <?= $caseSensitive ? 'checked' : '' ?>> Case sensitive</label>
            <label><input type="checkbox" name="no_serialized" <?= $serialized ? '' : 'checked' ?>> Treat serialized values as plain text</label>
            <button type="submit">Show the change</button>
        </div>
    </form>

    <?php if ($error !== null): ?>
        <div class="error"><?= $e($error) ?></div>
    <?php endif; ?>

    <?php if ($result !== null): ?>
        <section class="card">
            <h2>What would change</h2>
            <div class="stats">
                <div><b><?= $e($result->replacements) ?></b> replacements</div>
                <div><b><?= $e($result->statementsChanged) ?></b> statements changed</div>
                <div><b><?= $e($result->statementsUnchanged) ?></b> untouched</div>
                <div><b><?= $e($result->statementsSkipped) ?></b> skipped by table</div>
            </div>

            <?php if ($result->byTable !== []): ?>
                <table>
                    <thead><tr><th>Table</th><th style="text-align:right">Replacements</th></tr></thead>
                    <tbody>
                    <?php foreach ($result->byTable as $table => $count): ?>
                        <tr><td><?= $e($table) ?></td><td class="num"><?= $e($count) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php foreach ($result->warnings as $warning): ?>
                <div class="warning"><?= $e($warning) ?></div>
            <?php endforeach; ?>
        </section>

        <?php if ($result->changed()): ?>
            <section class="card">
                <h2>The changed lines</h2>
                <pre><?php foreach ($diff as $line): ?><?php if ($line['type'] === 'same') { continue; } ?><span class="line <?= $e($line['type']) ?>"><?= $e(($line['type'] === 'added' ? '+ ' : '- ').$line['text']) ?></span><?php endforeach; ?></pre>
            </section>

            <section class="card">
                <h2>The whole dump after the change</h2>
                <pre><?= $e($result->sql) ?></pre>
            </section>
        <?php else: ?>
            <section class="card">
                <p class="muted">Nothing matched. The dump would come back byte for byte.</p>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
