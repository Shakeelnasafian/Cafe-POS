<?php

namespace App\Support;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class Spreadsheet
{
    /** @param array{title: string, columns: list<array>, rows: list<array>, totals: ?array} $report */
    public static function write(array $report): string
    {
        $path = tempnam(sys_get_temp_dir(), 'report');
        $writer = new Writer;
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true);
        $writer->addRow(Row::fromValuesWithStyle(array_column($report['columns'], 'label'), $bold));
        foreach ($report['rows'] as $row) {
            $writer->addRow(self::row($report['columns'], $row));
        }
        if ($report['totals']) {
            $writer->addRow(self::row($report['columns'], $report['totals'], $bold));
        }
        $writer->close();

        return $path;
    }

    private static function row(array $columns, array $row, ?Style $style = null): Row
    {
        // Explicit text cells, so a name starting with "=" can never run as a formula.
        $cells = array_map(function ($column) use ($row, $style) {
            $value = $row[$column['key']] ?? null;
            $style ??= new Style;

            return is_string($value) ? new Cell\StringCell($value, $style) : Cell::fromValue($value, $style);
        }, $columns);

        return new Row($cells);
    }
}
