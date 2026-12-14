<?php
declare(strict_types=1);

/**
 * Send rows as a CSV download (opens in Excel). Values that start with
 * = + - @ are prefixed with ' so a spreadsheet will not run them as formulas.
 */
function send_csv(string $filename, array $headers, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '', $filename) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows ₱ and ñ correctly
    fputcsv($out, $headers, ',', '"', '');
    foreach ($rows as $row) {
        $line = [];
        foreach ($headers as $h) {
            $v = (string) ($row[$h] ?? '');
            if ($v !== '' && str_contains('=+-@', $v[0]) && !is_numeric($v)) {
                $v = "'" . $v;
            }
            $line[] = $v;
        }
        fputcsv($out, $line, ',', '"', '');
    }
    fclose($out);
    exit;
}

/** Horizontal bar chart rows (pure HTML/CSS). */
function bar_rows(array $rows, string $labelKey, string $valueKey, callable $fmtLabel, callable $fmtValue): string
{
    $max = max(1, ...array_map(fn ($r) => (float) $r[$valueKey], $rows ?: [[$valueKey => 1]]));
    $peak = $rows ? max(array_map(fn ($r) => (float) $r[$valueKey], $rows)) : 0;
    $html = '<div class="bars">';
    foreach ($rows as $r) {
        $pct = round(100 * (float) $r[$valueKey] / $max, 1);
        $html .= '<div class="bar-row' . ((float) $r[$valueKey] === $peak ? ' peak' : '') . '">'
            . '<span>' . e($fmtLabel($r[$labelKey])) . '</span>'
            . '<div class="bar" role="img" aria-label="' . e($fmtLabel($r[$labelKey]) . ': ' . $fmtValue($r[$valueKey])) . '"><span data-w="' . $pct . '"></span></div>'
            . '<span class="right">' . e($fmtValue($r[$valueKey])) . '</span></div>';
    }
    return $html . '</div>';
}
