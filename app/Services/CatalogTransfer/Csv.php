<?php

namespace App\Services\CatalogTransfer;

/**
 * Utilidades CSV del traspaso de catálogo: separador ';', UTF-8 con BOM (abre bien en Excel),
 * y protección contra inyección de fórmulas en las celdas de texto.
 */
class Csv
{
    public static function write(array $header, iterable $rows): string
    {
        $h = fopen('php://temp', 'w+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, $header, ';', '"', '\\');
        foreach ($rows as $row) {
            fputcsv($h, array_map(fn ($v) => $v === null ? '' : (string) $v, $row), ';', '"', '\\');
        }
        rewind($h);
        $out = stream_get_contents($h);
        fclose($h);

        return $out;
    }

    /** Texto seguro para Excel: una celda que empieza con = + - @ se tomaría como fórmula. */
    public static function safe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false ? "'" . $value : $value;
    }

    /** Inverso de safe(): quita el apóstrofo que añadió la exportación. */
    public static function unsafe(string $value): string
    {
        return strlen($value) > 1 && $value[0] === "'" && strpbrk($value[1], "=+-@\t\r") !== false
            ? substr($value, 1)
            : $value;
    }

    /** @return array{0: array<int,string>, 1: array<int,array<string,string>>} cabeceras normalizadas y filas asociativas */
    public static function parse(string $content, array $aliases = []): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
        }

        $firstLine = strtok($content, "\n") ?: '';
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $h = fopen('php://temp', 'w+');
        fwrite($h, $content);
        rewind($h);

        $header = null;
        $rows = [];
        while (($cells = fgetcsv($h, 0, $delimiter, '"', '\\')) !== false) {
            if ($cells === [null] || (count($cells) === 1 && trim((string) $cells[0]) === '')) {
                continue;
            }
            if ($header === null) {
                $header = array_map(function ($c) use ($aliases) {
                    $n = self::normalizeHeader((string) $c);

                    return $aliases[$n] ?? $n;
                }, $cells);
                continue;
            }
            $row = [];
            foreach ($header as $i => $name) {
                $row[$name] = self::unsafe(trim((string) ($cells[$i] ?? '')));
            }
            $rows[] = $row;
        }
        fclose($h);

        return [$header ?? [], $rows];
    }

    public static function normalizeHeader(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = strtr($value, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'ü' => 'u']);

        return trim(preg_replace('/[^a-z0-9]+/', '_', $value), '_');
    }
}
