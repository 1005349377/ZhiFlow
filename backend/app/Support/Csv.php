<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV 导出辅助：统一 UTF-8 BOM、公式注入防护与下载响应
 */
class Csv
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers, ',', '"', '');

            foreach ($rows as $row) {
                $safeRow = array_map(fn ($value) => self::sanitizeCell($value), $row);
                fputcsv($output, $safeRow, ',', '"', '');
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * 防止 Excel 公式注入：以 = + - @ 开头的文本前加单引号
     */
    private static function sanitizeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $string = (string) $value;
        if ($string === '') {
            return '';
        }

        if (in_array($string[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$string;
        }

        return $string;
    }
}
