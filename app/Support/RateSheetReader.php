<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads a rate sheet that staff upload, a CSV or an Excel (.xlsx) file, into plain rows of text.
 *
 * It only reads: what the cells mean is decided by the staff rate import service. Every problem is thrown as a
 * RuntimeException whose message is written for staff, in plain words.
 */
final class RateSheetReader
{
    /** The most rows and columns it reads, so a wrong file cannot use up the server. */
    public const MAX_ROWS = 600;

    public const MAX_COLUMNS = 40;

    private const MAX_XML_BYTES = 20_000_000;

    /**
     * @return array<int, array<int, string>> the rows in order, each as a list of trimmed cell texts; empty
     *                                        rows are left out
     *
     * @throws RuntimeException
     */
    public static function read(string $path, string $originalName): array
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (in_array($extension, ['pdf', 'xls', 'doc', 'docx', 'ods', 'numbers'], true)) {
            throw new RuntimeException('This file type cannot be read ('.$originalName.'). Save the sheet as CSV or as an Excel .xlsx file and upload that.');
        }
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The uploaded file could not be read. Try uploading it again.');
        }

        $head = (string) file_get_contents($path, false, null, 0, 4);
        $rows = str_starts_with($head, "PK\x03\x04") ? self::readXlsx($path) : self::readCsv($path);

        $rows = array_values(array_filter($rows, fn (array $row): bool => array_filter($row, fn (string $cell): bool => $cell !== '') !== []));
        if ($rows === []) {
            throw new RuntimeException('The file is empty. Use the template: the first row has the column names.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new RuntimeException('The file has more than '.self::MAX_ROWS.' rows. Upload one hotel at a time.');
        }

        return $rows;
    }

    /** @return array<int, array<int, string>> */
    private static function readCsv(string $path): array
    {
        $text = (string) file_get_contents($path);
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        if (str_contains($text, "\0")) {
            throw new RuntimeException('This does not look like a CSV file. Save the sheet as CSV (comma separated) or Excel .xlsx and upload that.');
        }
        if (! mb_check_encoding($text, 'UTF-8')) {
            // Older Excel saves CSV in Windows-1252.
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($text, "\r\n") ?: '';
        $delimiter = ',';
        $best = substr_count($firstLine, ',');
        foreach ([';', "\t"] as $candidate) {
            if (substr_count($firstLine, $candidate) > $best) {
                $best = substr_count($firstLine, $candidate);
                $delimiter = $candidate;
            }
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        $rows = [];
        while (($record = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if ($record === [null]) {
                continue;
            }
            $rows[] = self::trimRow(array_map(fn ($cell): string => self::clean((string) $cell), $record));
            if (count($rows) > self::MAX_ROWS + 50) {
                break;
            }
        }
        fclose($stream);

        return $rows;
    }

    /** @return array<int, array<int, string>> */
    private static function readXlsx(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('This server cannot open Excel files. Save the sheet as CSV and upload that.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The Excel file could not be opened. Save it again as .xlsx, or as CSV.');
        }

        try {
            $workbook = self::entry($zip, 'xl/workbook.xml');
            if ($workbook === null) {
                throw new RuntimeException('This is not an Excel workbook. Save the sheet as .xlsx, or as CSV.');
            }

            $sheetPath = self::firstSheetPath($zip, $workbook);
            $sheet = self::entry($zip, $sheetPath);
            if ($sheet === null) {
                throw new RuntimeException('The first sheet of the Excel file could not be found.');
            }
            $shared = self::sharedStrings($zip);
        } finally {
            $zip->close();
        }

        $xml = self::xml($sheet);
        $rows = [];
        foreach ($xml->sheetData->row ?? [] as $row) {
            $cells = [];
            $next = 0;
            foreach ($row->c as $cell) {
                $column = self::columnIndex((string) $cell['r'], $next);
                $next = $column + 1;
                if ($column >= self::MAX_COLUMNS) {
                    continue;
                }
                $cells[$column] = self::cellText($cell, $shared);
            }
            if ($cells === []) {
                continue;
            }
            $line = [];
            for ($i = 0; $i <= max(array_keys($cells)); $i++) {
                $line[] = $cells[$i] ?? '';
            }
            $rows[] = self::trimRow($line);
            if (count($rows) > self::MAX_ROWS + 50) {
                break;
            }
        }

        return $rows;
    }

    /** The text of one cell: shared and inline strings as typed, formula results and numbers as stored. */
    private static function cellText(SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) $cell['t'];
        if ($type === 'inlineStr') {
            $text = '';
            foreach ($cell->is->t ?? [] as $part) {
                $text .= (string) $part;
            }
            foreach ($cell->is->r ?? [] as $run) {
                $text .= (string) $run->t;
            }

            return self::clean($text);
        }
        $value = (string) ($cell->v ?? '');
        if ($type === 's') {
            return self::clean($shared[(int) $value] ?? '');
        }
        if ($type === 'b') {
            return $value === '1' ? 'TRUE' : 'FALSE';
        }
        // Numbers (t="n" or none), formula text (t="str") and Excel errors (t="e", for example #REF!).
        if ($type === '' || $type === 'n') {
            $value = self::plainNumber($value);
        }

        return self::clean($value);
    }

    /** A stored number without Excel's long floating-point tail: 368.00000000000006 becomes 368. */
    private static function plainNumber(string $value): string
    {
        if (! is_numeric($value)) {
            return $value;
        }
        $rounded = round((float) $value, 6);

        return rtrim(rtrim(number_format($rounded, 6, '.', ''), '0'), '.');
    }

    private static function firstSheetPath(ZipArchive $zip, string $workbook): string
    {
        $xml = self::xml($workbook);
        $first = $xml->sheets->sheet[0] ?? null;
        $relationshipId = '';
        if ($first !== null) {
            $relationshipId = (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        }
        $rels = self::entry($zip, 'xl/_rels/workbook.xml.rels');
        if ($relationshipId !== '' && $rels !== null) {
            foreach (self::xml($rels)->Relationship ?? [] as $relationship) {
                if ((string) $relationship['Id'] === $relationshipId) {
                    $target = (string) $relationship['Target'];

                    return str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.ltrim($target, '/');
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** @return array<int, string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $raw = self::entry($zip, 'xl/sharedStrings.xml');
        if ($raw === null) {
            return [];
        }
        $strings = [];
        foreach (self::xml($raw)->si ?? [] as $item) {
            $text = '';
            if (isset($item->t)) {
                $text = (string) $item->t;
            } else {
                foreach ($item->r ?? [] as $run) {
                    $text .= (string) $run->t;
                }
            }
            $strings[] = $text;
        }

        return $strings;
    }

    private static function entry(ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);
        if ($stat === false) {
            return null;
        }
        if (($stat['size'] ?? 0) > self::MAX_XML_BYTES) {
            throw new RuntimeException('The Excel file is too large to read. Upload one hotel at a time.');
        }
        $content = $zip->getFromName($name);

        return $content === false ? null : $content;
    }

    private static function xml(string $content): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            throw new RuntimeException('The Excel file is damaged and could not be read. Save it again as .xlsx, or as CSV.');
        }

        return $xml;
    }

    /** Column number (from 0) of a cell reference such as "C7"; the next free column when the reference is missing. */
    private static function columnIndex(string $reference, int $fallback): int
    {
        if (! preg_match('/^([A-Za-z]+)\d*$/', $reference, $m)) {
            return $fallback;
        }
        $index = 0;
        foreach (str_split(strtoupper($m[1])) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    /** @param  array<int, string>  $row */
    private static function trimRow(array $row): array
    {
        $row = array_slice($row, 0, self::MAX_COLUMNS);
        while ($row !== [] && end($row) === '') {
            array_pop($row);
        }

        return $row;
    }

    private static function clean(string $text): string
    {
        // Non-breaking spaces and line breaks inside a cell become ordinary spaces.
        $text = str_replace(["\u{00A0}", "\r", "\n", "\t"], ' ', $text);
        // A downloaded sheet protects a text that starts with = + or @ with an apostrophe; it is not part of the text.
        $text = (string) preg_replace("/^'([=+@])/", '$1', $text);

        return trim((string) preg_replace('/\s{2,}/u', ' ', $text));
    }
}
