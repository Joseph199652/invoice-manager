<?php

/** Writes a one-sheet Excel file without any PHP extension. */
class Spreadsheet
{
    private const DATE = 1;
    private const MONEY = 2;
    private const BOLD = 3;

    /**
     * @param string[] $headings
     * @param array[] $rows cells are strings, integers, floats (two decimals) or DateTimeImmutable (date only)
     */
    public static function build(string $sheet, array $headings, array $rows): string
    {
        $lines = [self::row(1, $headings, self::BOLD)];
        foreach ($rows as $index => $cells) {
            $lines[] = self::row($index + 2, $cells);
        }

        $start = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        return self::zip([
            '[Content_Types].xml' => "$start<Types xmlns=\"$package/content-types\">"
                . "<Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/>"
                . "<Override PartName=\"/xl/workbook.xml\" ContentType=\"$type.sheet.main+xml\"/>"
                . "<Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"$type.worksheet+xml\"/>"
                . "<Override PartName=\"/xl/styles.xml\" ContentType=\"$type.styles+xml\"/></Types>",
            '_rels/.rels' => "$start<Relationships xmlns=\"$package/relationships\">"
                . "<Relationship Id=\"rId1\" Type=\"$rel/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
            'xl/workbook.xml' => "$start<workbook xmlns=\"$main\" xmlns:r=\"$rel\"><sheets>"
                . '<sheet name="' . self::escape($sheet) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => "$start<Relationships xmlns=\"$package/relationships\">"
                . "<Relationship Id=\"rId1\" Type=\"$rel/worksheet\" Target=\"worksheets/sheet1.xml\"/>"
                . "<Relationship Id=\"rId2\" Type=\"$rel/styles\" Target=\"styles.xml\"/></Relationships>",
            'xl/styles.xml' => "$start<styleSheet xmlns=\"$main\">"
                . '<numFmts count="1"><numFmt numFmtId="164" formatCode="yyyy\-mm\-dd"/></numFmts>'
                . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                . '<borders count="1"><border/></borders>'
                . '<cellStyleXfs count="1"><xf/></cellStyleXfs>'
                . '<cellXfs count="4"><xf/><xf numFmtId="164" applyNumberFormat="1"/><xf numFmtId="4" applyNumberFormat="1"/><xf fontId="1" applyFont="1"/></cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
            'xl/worksheets/sheet1.xml' => "$start<worksheet xmlns=\"$main\">"
                . '<cols><col min="1" max="' . count($headings) . '" width="20" customWidth="1"/></cols>'
                . '<sheetData>' . implode('', $lines) . '</sheetData></worksheet>',
        ]);
    }

    private static function row(int $number, array $cells, int $style = 0): string
    {
        $xml = '';
        foreach (array_values($cells) as $column => $value) {
            $name = chr(65 + $column) . $number;
            $xml .= match (true) {
                $value instanceof DateTimeImmutable => "<c r=\"$name\" s=\"" . self::DATE . '"><v>' . self::serial($value) . '</v></c>',
                is_int($value) => "<c r=\"$name\" s=\"$style\"><v>$value</v></c>",
                is_float($value) => "<c r=\"$name\" s=\"" . self::MONEY . '"><v>' . number_format($value, 2, '.', '') . '</v></c>',
                // Stored as text, so a name starting with "=" never becomes a formula.
                default => "<c r=\"$name\" s=\"$style\" t=\"inlineStr\"><is><t xml:space=\"preserve\">" . self::escape($value) . '</t></is></c>',
            };
        }
        return "<row r=\"$number\">$xml</row>";
    }

    /** Excel counts days from 1899-12-30. */
    private static function serial(DateTimeImmutable $date): int
    {
        $utc = new DateTimeZone('UTC');
        return (new DateTimeImmutable('1899-12-30', $utc))->diff(new DateTimeImmutable($date->format('Y-m-d'), $utc))->days;
    }

    private static function escape(string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string, string> $files stored without compression */
    private static function zip(array $files): string
    {
        $data = '';
        $index = '';
        foreach ($files as $name => $body) {
            $size = strlen($body);
            // Version 2.0, no compression, dated 1980-01-01.
            $header = pack('vvvvvVVVvv', 20, 0x0800, 0, 0, 33, crc32($body), $size, $size, strlen($name), 0);
            $index .= "PK\x01\x02" . pack('v', 20) . $header . pack('vvvVV', 0, 0, 0, 0, strlen($data)) . $name;
            $data .= "PK\x03\x04" . $header . $name . $body;
        }
        $count = count($files);
        return $data . $index . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $count, $count, strlen($index), strlen($data), 0);
    }
}
