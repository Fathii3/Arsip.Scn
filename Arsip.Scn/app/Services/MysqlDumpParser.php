<?php

namespace App\Services;

/** Baca file export .sql dari phpMyAdmin/mysqldump (support backslash escape & multi-row INSERT) buat dipindah ke SQLite. */
class MysqlDumpParser
{
    /**
     * @param list<string> $allowedCoreTables
     * @return array{
     *   table_columns: array<string, list<string>>,
     *   dynamic_columns: array<string, list<string>>,
     *   inserts: array<string, list<array{columns: ?list<string>, rows: list<list<mixed>>}>>
     * }
     */
    public function parse(string $sql, array $allowedCoreTables): array
    {
        $tableCols = [];
        $dynamicCols = [];
        $inserts = [];
        $coreAllowed = array_flip($allowedCoreTables);

        foreach ($this->splitStatements($sql) as $stmt) {
            $trimmed = ltrim($stmt);
            if ($trimmed === '') {
                continue;
            }

            // 1. ambil urutan kolom dari CREATE TABLE (jaga-jaga kalau beda versi skema)
            if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?(?:`?[\w]+`?\.)?`?([a-zA-Z0-9_]+)`?\s*\((.*)\)/is', $trimmed, $cm)) {
                $tbl = strtolower($cm[1]);
                $isCore = isset($coreAllowed[$tbl]);
                $isDyn = self::isDynamicCategoryTable($tbl);
                if (! $isCore && ! $isDyn) {
                    continue;
                }
                $cols = $this->extractCreateTableColumns($cm[2]);
                if ($cols !== []) {
                    $tableCols[$tbl] = $cols;
                    if ($isDyn) {
                        $dynamicCols[$tbl] = $cols;
                    }
                }
                continue;
            }

            // 2. ambil data dari INSERT INTO `tabel` VALUES (...), (...)
            if (preg_match('/^INSERT\s+(?:IGNORE\s+)?INTO\s+(?:`?[\w]+`?\.)?`?([a-zA-Z0-9_]+)`?\s*(?:\(([^)]+)\)\s*)?VALUES\s*(.+)$/is', $trimmed, $im)) {
                $tbl = strtolower($im[1]);
                if (! isset($coreAllowed[$tbl]) && ! self::isDynamicCategoryTable($tbl)) {
                    continue;
                }
                $explicitCols = null;
                if (trim($im[2]) !== '') {
                    $explicitCols = array_values(array_filter(array_map(
                        static fn (string $c): string => trim($c, " \t\n\r`\"'"),
                        explode(',', $im[2])
                    )));
                }
                $rows = $this->parseValueTuples($im[3]);
                if ($rows !== []) {
                    $inserts[$tbl][] = ['columns' => $explicitCols, 'rows' => $rows];
                }
            }
        }

        return [
            'table_columns' => $tableCols,
            'dynamic_columns' => $dynamicCols,
            'inserts' => $inserts,
        ];
    }

    public static function isDynamicCategoryTable(string $table): bool
    {
        return (bool) preg_match('/^arsip_cat_[a-z0-9_]{1,50}$/', $table);
    }

    /** @return list<string> */
    private function extractCreateTableColumns(string $body): array
    {
        $cols = [];
        foreach (preg_split('/\r?\n/', $body) ?: [] as $line) {
            if (preg_match('/^\s*`([a-zA-Z0-9_]+)`\s+/', $line, $lm)) {
                $cols[] = $lm[1];
            }
        }
        if (count($cols) > 1) {
            return $cols;
        }

        // fallback buat CREATE TABLE 1 baris (misal hasil mysqldump --compact)
        $cols = [];
        $depth = 0;
        $inQuote = false;
        $buf = '';
        $len = strlen($body);
        for ($i = 0; $i < $len; $i++) {
            $ch = $body[$i];
            if ($inQuote) {
                $buf .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $buf .= $body[++$i];
                } elseif ($ch === "'") {
                    $inQuote = false;
                }
                continue;
            }
            if ($ch === "'") {
                $inQuote = true;
                $buf .= $ch;
            } elseif ($ch === '(') {
                $depth++;
                $buf .= $ch;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
                $buf .= $ch;
            } elseif ($ch === ',' && $depth === 0) {
                if (preg_match('/^\s*`([a-zA-Z0-9_]+)`\s+/', $buf, $lm)) {
                    $cols[] = $lm[1];
                }
                $buf = '';
            } else {
                $buf .= $ch;
            }
        }
        if (preg_match('/^\s*`([a-zA-Z0-9_]+)`\s+/', $buf, $lm)) {
            $cols[] = $lm[1];
        }

        return $cols;
    }

    /** @return list<string> */
    private function splitStatements(string $sql): array
    {
        $statements = [];
        $buf = '';
        $len = strlen($sql);
        $inQuote = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];

            if ($inQuote) {
                $buf .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $buf .= $sql[++$i];
                } elseif ($ch === "'") {
                    if ($i + 1 < $len && $sql[$i + 1] === "'") {
                        $buf .= $sql[++$i];
                    } else {
                        $inQuote = false;
                    }
                }
                continue;
            }

            // skip komentar baris -- atau #
            if (($ch === '-' && $i + 1 < $len && $sql[$i + 1] === '-') || $ch === '#') {
                while ($i < $len && $sql[$i] !== "\n") {
                    $i++;
                }
                continue;
            }

            // skip komentar blok /* ... */ termasuk bawaan mysqldump /*!40101 ... */
            if ($ch === '/' && $i + 1 < $len && $sql[$i + 1] === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $len - 1 : $end + 1;
                continue;
            }

            if ($ch === "'") {
                $inQuote = true;
                $buf .= $ch;
                continue;
            }

            if ($ch === ';') {
                $trimmed = trim($buf);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buf = '';
                continue;
            }

            $buf .= $ch;
        }

        if (trim($buf) !== '') {
            $statements[] = trim($buf);
        }

        return $statements;
    }

    /** @return list<list<mixed>> */
    private function parseValueTuples(string $valuesSql): array
    {
        $rows = [];
        $len = strlen($valuesSql);
        $i = 0;

        while ($i < $len) {
            while ($i < $len && $valuesSql[$i] !== '(') {
                $i++;
            }
            if ($i >= $len) {
                break;
            }
            $i++; // lewati '('
            $row = [];

            while ($i < $len) {
                while ($i < $len && ctype_space($valuesSql[$i])) {
                    $i++;
                }
                if ($i >= $len) {
                    break;
                }
                if ($valuesSql[$i] === ')') {
                    $i++;
                    break;
                }

                if ($valuesSql[$i] === "'") {
                    $row[] = $this->readQuotedString($valuesSql, $i, $len);
                } else {
                    $start = $i;
                    while ($i < $len && $valuesSql[$i] !== ',' && $valuesSql[$i] !== ')') {
                        $i++;
                    }
                    $tok = trim(substr($valuesSql, $start, $i - $start));
                    if (strcasecmp($tok, 'NULL') === 0) {
                        $row[] = null;
                    } elseif (is_numeric($tok)) {
                        $row[] = str_contains($tok, '.') ? (float) $tok : (int) $tok;
                    } else {
                        $row[] = $tok;
                    }
                }

                while ($i < $len && ctype_space($valuesSql[$i])) {
                    $i++;
                }
                if ($i < $len && $valuesSql[$i] === ',') {
                    $i++;
                } elseif ($i < $len && $valuesSql[$i] === ')') {
                    $i++;
                    break;
                }
            }

            if ($row !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function readQuotedString(string $src, int &$i, int $len): string
    {
        $i++; // lewati tanda petik pembuka
        $str = '';
        while ($i < $len) {
            $c = $src[$i];
            if ($c === '\\' && $i + 1 < $len) {
                $nxt = $src[++$i];
                $str .= match ($nxt) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    '0' => "\0",
                    "'" => "'",
                    '"' => '"',
                    '\\' => '\\',
                    default => $nxt,
                };
                $i++;
                continue;
            }
            if ($c === "'") {
                if ($i + 1 < $len && $src[$i + 1] === "'") {
                    $str .= "'";
                    $i += 2;
                    continue;
                }
                $i++;
                break;
            }
            $str .= $c;
            $i++;
        }

        return $str;
    }
}
