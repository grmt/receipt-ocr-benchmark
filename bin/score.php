<?php
/**
 * Scores OCR runs against truth.json.
 *
 *   php bin/score.php <class-ocr.php> <label> <engine dir | fields.json>...
 *
 * <class-ocr.php> is avpvh-bookkeeping's includes/class-ocr.php, the version
 * whose guess_total(), guess_date(), guess_store() and candidates() pull the
 * fields out of the OCR text (for example `git show main:includes/class-ocr.php`
 * saved to a file). <label> names that version in the output.
 *
 * An engine dir holds one <id>.txt of raw OCR text per receipt; a fields.json
 * holds fields that were already extracted (a production baseline), and is
 * scored as is.
 *
 * Prints a Markdown summary and a per-receipt table.
 */
define('ABSPATH', __DIR__ . '/');
[, $ocr_class, $label] = $argv + [null, null, null];
$sources = array_slice($argv, 3);
if (!$ocr_class || !$label || !$sources) {
    fwrite(STDERR, "usage: php bin/score.php <class-ocr.php> <label> <engine dir | fields.json>...\n");
    exit(2);
}
require $ocr_class;

$root = dirname(__DIR__);
$truth = json_decode(file_get_contents("$root/truth.json"), true)['receipts'];

/** Lowercase, accents and punctuation off, for comparing shop names. */
function norm(string $s): string {
    $s = mb_strtolower($s);
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ß' => 'ss']);
    return preg_replace('/[^a-z0-9]+/', '', $s);
}

/** Whether an OCR shop name matches the checked one: one contains the other, or they are 70% alike. */
function store_ok(?string $got, string $want): bool {
    $g = norm((string) $got);
    $w = norm($want);
    if ($g === '' || $w === '') {
        return false;
    }
    if (str_contains($g, $w) || str_contains($w, $g)) {
        return true;
    }
    similar_text($g, $w, $pct);
    return $pct >= 70;
}

function amount_ok(?float $got, float $want): bool {
    return $got !== null && abs($got - $want) < 0.005;
}

$summary = [];
$details = [];
foreach ($sources as $source) {
    $name = is_dir($source) ? basename($source) : basename(dirname($source));
    $fixed = is_file($source) ? json_decode(file_get_contents($source), true)['receipts'] : null;
    $score = ['amount' => 0, 'amount_listed' => 0, 'date' => 0, 'store' => 0, 'no_text' => 0];
    foreach ($truth as $id => $t) {
        if ($fixed !== null) {
            $f = $fixed[$id] ?? ['amount' => null, 'date' => null, 'store' => ''];
            $listed = null;
        } else {
            $text = (string) @file_get_contents("$source/$id.txt");
            if (trim($text) === '') {
                $score['no_text']++;
            }
            $f = [
                'amount' => AVBK_OCR::guess_total($text),
                'date'   => AVBK_OCR::guess_date($text),
                'store'  => AVBK_OCR::guess_store($text),
            ];
            $listed = in_array(round($t['amount'], 2), array_map(fn($a) => round($a, 2), AVBK_OCR::candidates($text)['amounts']), true);
        }
        $ok_amount = amount_ok($f['amount'] === null ? null : (float) $f['amount'], $t['amount']);
        $ok_date = $f['date'] === $t['date'];
        $ok_store = store_ok($f['store'], $t['store']);
        $score['amount'] += $ok_amount ? 1 : 0;
        $score['amount_listed'] += $listed ?? $ok_amount ? 1 : 0;
        $score['date'] += $ok_date ? 1 : 0;
        $score['store'] += $ok_store ? 1 : 0;
        $details[$id][$name] = sprintf(
            '%s %s / %s %s / %s %s',
            $ok_amount ? '✓' : '✗', $f['amount'] === null ? '–' : number_format((float) $f['amount'], 2, ',', ''),
            $ok_date ? '✓' : '✗', $f['date'] ?? '–',
            $ok_store ? '✓' : '✗', mb_substr((string) $f['store'], 0, 24)
        );
    }
    $summary[$name] = $score + ['fixed' => $fixed !== null];
}

$n = count($truth);
echo "## Extraction: $label\n\n";
echo "$n receipts. \"Amount listed\": the paid amount is among the suggestions the member can pick from.\n\n";
echo "| Engine | Amount | Amount listed | Date | Shop | No text |\n|---|---|---|---|---|---|\n";
foreach ($summary as $name => $s) {
    printf("| %s%s | %d/%d | %s | %d/%d | %d/%d | %d |\n", $name, $s['fixed'] ? ' (stored fields)' : '', $s['amount'], $n, $s['fixed'] ? '–' : "{$s['amount_listed']}/$n", $s['date'], $n, $s['store'], $n, $s['no_text']);
}
echo "\n| Receipt | Paid | " . implode(' | ', array_keys($summary)) . " |\n|---|---|" . str_repeat('---|', count($summary)) . "\n";
foreach ($truth as $id => $t) {
    echo "| $id | " . number_format($t['amount'], 2, ',', '') . " | " . implode(' | ', array_map(fn($k) => $details[$id][$k], array_keys($summary))) . " |\n";
}
echo "\n";
