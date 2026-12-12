<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * CSV/XLSX in and XLSX out through openspout. Rows come back keyed by a
 * normalised header ("Laboratory/Office*" → "laboratoryoffice"); columns the
 * caller does not ask for are simply never read.
 */
final class Spreadsheet
{
    public static function key(string $header): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($header));
    }

    // A text cell may not start a formula when the file is opened again; numbers (incl. "-5") are left to validation.
    public static function clean(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        $text = trim((string) $value);

        return is_numeric($text) ? $text : ltrim($text, "=+-@ \t\r");
    }

    /**
     * @return array<int, array{row: int, cells: array<string, string>}> data rows (header excluded), first sheet only
     */
    public static function read(UploadedFile $file, int $maxRows): array
    {
        $reader = in_array(mb_strtolower($file->getClientOriginalExtension()), ['xlsx'], true) ? new XlsxReader : new CsvReader;
        $reader->open($file->getRealPath());

        $header = null;
        $rows = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $values = array_map([self::class, 'clean'], $row->toArray());
                    if ($header === null) {
                        $header = array_map([self::class, 'key'], $values);

                        continue;
                    }
                    if (implode('', $values) === '') {
                        continue;
                    }
                    if (count($rows) >= $maxRows) {
                        throw ValidationException::withMessages(['file' => 'The sheet has more than '.number_format($maxRows).' rows. Split it into smaller files.']);
                    }
                    $cells = [];
                    foreach ($header as $index => $key) {
                        if ($key !== '' && ! array_key_exists($key, $cells)) {
                            $cells[$key] = $values[$index] ?? '';
                        }
                    }
                    $rows[] = ['row' => (int) $number, 'cells' => $cells];
                }
                break;
            }
        } finally {
            $reader->close();
        }

        if ($header === null) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }

        return $rows;
    }

    /**
     * @param  array<string, array<int, array<int, mixed>>>  $sheets  sheet name => rows; the first row of each is bold
     */
    public static function download(string $filename, array $sheets): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();

        $first = true;
        foreach ($sheets as $name => $rows) {
            $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($name);
            foreach (array_values($rows) as $index => $values) {
                $writer->addRow(Row::fromValues($values, $index === 0 ? $bold : null));
            }
            $first = false;
        }
        $writer->close();

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend();
    }
}
