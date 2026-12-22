<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Fabrique de classeurs Excel simples : une feuille = des en-têtes et des lignes. */
class Xlsx
{
    /** @param array<string, array{headers: array<int, string>, rows: iterable<int, array<int, mixed>>}> $sheets */
    public static function build(array $sheets): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);

        foreach ($sheets as $title => $sheet) {
            $ws = $book->createSheet();
            $ws->setTitle(mb_substr(str_replace(['/', '\\', '?', '*', ':', '[', ']'], ' ', $title), 0, 31));
            $ws->fromArray($sheet['headers'], null, 'A1');
            $ws->getStyle('1:1')->getFont()->setBold(true);
            $ws->freezePane('A2');

            $r = 2;
            foreach ($sheet['rows'] as $row) {
                foreach (array_values($row) as $c => $value) {
                    $cell = [$c + 1, $r];
                    // Le texte est toujours écrit comme texte : une valeur saisie par un candidat
                    // ne peut pas devenir une formule Excel.
                    is_int($value) || is_float($value)
                        ? $ws->setCellValue($cell, $value)
                        : $ws->setCellValueExplicit($cell, (string) ($value ?? ''), DataType::TYPE_STRING);
                }
                $r++;
            }
            foreach (range(1, max(1, count($sheet['headers']))) as $c) {
                $ws->getColumnDimensionByColumn($c)->setAutoSize(true);
            }
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    public static function download(string $filename, array $sheets): StreamedResponse
    {
        $book = self::build($sheets);

        return response()->streamDownload(fn () => (new Writer($book))->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
