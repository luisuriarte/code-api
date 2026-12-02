<?php

declare(strict_types=1);

namespace OrigenSalud\Portal\Services;

/**
 * Vista previa en PDF de una solicitud de servicios, escrita en el servidor
 * sin dependencias externas ni servicios de terceros.
 *
 * Reglas cumplidas aquí:
 * - Solo se imprimen datos reales de la solicitud y de Invoice Ninja.
 * - Lo no informado se dice explícitamente: "precio a consultar" y "moneda
 *   no especificada". Nunca se completa un valor ni se convierte moneda.
 * - Fuentes estándar PDF con codificación WinAnsi: el texto en español y
 *   portugués se conserva.
 */
final class ServiceRequestPdf
{
    private const PAGE_WIDTH = 595.28;
    private const PAGE_HEIGHT = 841.89;
    private const MARGIN = 56.0;
    private const MAX_WIDTH = self::PAGE_WIDTH - (2 * self::MARGIN);
    private const LINE_FACTOR = 0.55;
    private const TOP = self::PAGE_HEIGHT - self::MARGIN;

    /**
     * @param array<string, mixed> $detail Salida de ServiceRequestService::detailForAdmin()
     */
    public static function render(array $detail, string $locale): string
    {
        return self::build(self::pages($detail, $locale));
    }

    /**
     * @param array<string, mixed> $detail
     * @return list<list<array{font: string, size: float, color: float, text: string}>>
     */
    private static function pages(array $detail, string $locale): array
    {
        $pages = [];
        $current = [];
        $y = self::TOP;

        foreach (self::blocks($detail, $locale) as $block) {
            $gap = (float) $block['gap'];
            $leading = (float) $block['size'] * 1.35;
            foreach (self::wrap((string) $block['text'], (float) $block['size']) as $index => $text) {
                $needed = ($index === 0 ? $gap : 0.0) + $leading;
                if ($y - $needed < self::MARGIN && $current !== []) {
                    $pages[] = $current;
                    $current = [];
                    $y = self::TOP;
                }

                $y -= ($index === 0 ? $gap : 0.0);
                $current[] = [
                    'font' => (string) $block['font'],
                    'size' => (float) $block['size'],
                    'color' => (float) $block['color'],
                    'text' => $text,
                ];
                $y -= $leading;
            }
        }

        if ($current !== []) {
            $pages[] = $current;
        }

        return $pages === [] ? [[]] : $pages;
    }

    /**
     * @param array<string, mixed> $detail
     * @return list<array{font: string, size: float, color: float, gap: float, text: string}>
     */
    private static function blocks(array $detail, string $locale): array
    {
        $request = is_array($detail['request'] ?? null) ? $detail['request'] : [];
        $items = is_array($detail['items'] ?? null) ? $detail['items'] : [];
        $t = static fn (string $key): string => (string) trans($key, [], $locale);

        $blocks = [
            [
                'font' => 'F2',
                'size' => 16.0,
                'color' => 0.0,
                'gap' => 0.0,
                'text' => $t('admin.commercial.request_detail'),
            ],
            [
                'font' => 'F1',
                'size' => 10.0,
                'color' => 0.35,
                'gap' => 6.0,
                'text' => (string) ($request['reference'] ?? ''),
            ],
        ];

        $rows = [
            [$t('admin.commercial.col_status'), (string) ($request['status'] ?? '')],
            [$t('admin.commercial.col_organization'), (string) ($request['organization_name'] ?? '')],
            [$t('admin.commercial.requested_by'), (string) ($request['requested_by_email'] ?? '')],
            [$t('admin.commercial.col_created'), (string) ($request['created_at'] ?? '')],
            [
                $t('admin.commercial.linked_client'),
                trim((string) ($request['invoice_ninja_client_id'] ?? '')) !== ''
                    ? (string) $request['invoice_ninja_client_id']
                    : $t('admin.commercial.no_link'),
            ],
        ];
        foreach ($rows as $row) {
            $blocks[] = [
                'font' => 'F1',
                'size' => 10.0,
                'color' => 0.0,
                'gap' => 4.0,
                'text' => $row[0] . ': ' . ($row[1] !== '' ? $row[1] : $t('admin.commercial.not_available')),
            ];
        }

        $note = trim((string) ($request['note'] ?? ''));
        if ($note !== '') {
            $blocks[] = [
                'font' => 'F1',
                'size' => 10.0,
                'color' => 0.0,
                'gap' => 4.0,
                'text' => $t('admin.commercial.note') . ': ' . $note,
            ];
        }

        $blocks[] = [
            'font' => 'F2',
            'size' => 12.0,
            'color' => 0.0,
            'gap' => 18.0,
            'text' => $t('admin.commercial.col_services'),
        ];

        if ($items === []) {
            $blocks[] = [
                'font' => 'F1',
                'size' => 10.0,
                'color' => 0.35,
                'gap' => 6.0,
                'text' => $t('admin.commercial.empty'),
            ];
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $code = trim((string) ($item['code'] ?? ''));
            $name = trim((string) ($item['name'] ?? ''));
            $blocks[] = [
                'font' => 'F2',
                'size' => 11.0,
                'color' => 0.0,
                'gap' => 10.0,
                'text' => $code !== '' && $name !== '' ? $code . ' — ' . $name : ($code . $name),
            ];

            $notes = trim((string) ($item['product_notes'] ?? ''));
            if ($notes !== '') {
                $blocks[] = [
                    'font' => 'F1',
                    'size' => 9.0,
                    'color' => 0.35,
                    'gap' => 2.0,
                    'text' => $notes,
                ];
            }

            $blocks[] = [
                'font' => 'F1',
                'size' => 10.0,
                'color' => 0.0,
                'gap' => 2.0,
                'text' => self::priceLine($item, $locale),
            ];
        }

        $blocks[] = [
            'font' => 'F1',
            'size' => 8.0,
            'color' => 0.4,
            'gap' => 24.0,
            'text' => $t('admin.commercial.pdf_note'),
        ];

        return $blocks;
    }

    /**
     * Precio tal como lo informa Invoice Ninja: sin conversión ni redondeo
     * propio. Sin precio o sin moneda se dice de forma explícita.
     *
     * @param array<string, mixed> $item
     */
    private static function priceLine(array $item, string $locale): string
    {
        $t = static fn (string $key): string => (string) trans($key, [], $locale);
        $price = $item['product_price'] ?? null;
        if (!is_int($price) && !is_float($price)) {
            return $t('admin.commercial.price_on_request');
        }

        $currency = trim((string) ($item['product_currency'] ?? ''));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $currency = $t('admin.commercial.currency_unspecified');
        }

        return self::number((float) $price, $locale) . ' ' . $currency;
    }

    /** Espejo del formateador compartido de las vistas (partials/format.php). */
    private static function number(float $value, string $locale): string
    {
        $decimalSeparator = $locale === 'en' ? '.' : ',';
        $thousandsSeparator = $locale === 'en' ? ',' : '.';

        return number_format($value, 2, $decimalSeparator, $thousandsSeparator);
    }

    /** @return list<string> */
    private static function wrap(string $text, float $size): array
    {
        $text = trim($text);
        if ($text === '') {
            return [''];
        }

        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/', $text) ?: [] as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && self::width($candidate, $size) > self::MAX_WIDTH) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }

    private static function width(string $text, float $size): float
    {
        return (float) strlen($text) * $size * self::LINE_FACTOR;
    }

    /**
     * @param list<list<array{font: string, size: float, color: float, text: string}>> $pages
     */
    private static function build(array $pages): string
    {
        $fontRegular = 3;
        $fontBold = 4;
        $objects = [];
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $kids = [];

        $next = 5;
        $pageObjectNumbers = [];
        $contentObjectNumbers = [];
        foreach ($pages as $page) {
            $pageObjectNumbers[] = $next++;
            $contentObjectNumbers[] = $next++;
        }
        foreach ($pageObjectNumbers as $number) {
            $kids[] = $number . ' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objects[$fontRegular] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[$fontBold] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        foreach ($pages as $index => $page) {
            $objects[$pageObjectNumbers[$index]] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '
                . self::PAGE_WIDTH . ' ' . self::PAGE_HEIGHT
                . '] /Resources << /Font << /F1 ' . $fontRegular . ' 0 R /F2 ' . $fontBold
                . ' 0 R >> >> /Contents ' . $contentObjectNumbers[$index] . ' 0 R >>';
            $stream = self::stream($page);
            $objects[$contentObjectNumbers[$index]] = '<< /Length ' . strlen($stream)
                . " >>\nstream\n" . $stream . "\nendstream";
        }

        ksort($objects);

        $body = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($body);
            $body .= $number . " 0 obj\n" . $object . "\nendobj\n";
        }

        $xref = strlen($body);
        $count = count($objects) + 1;
        $body .= "xref\n0 " . $count . "\n";
        $body .= "0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $body .= sprintf("%010d 00000 n \n", $offset);
        }
        $body .= "trailer\n<< /Size " . $count . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";

        return $body;
    }

    /**
     * @param list<array{font: string, size: float, color: float, text: string}> $lines
     */
    private static function stream(array $lines): string
    {
        $stream = "BT\n";
        $y = self::TOP;
        foreach ($lines as $line) {
            $y -= $line['size'] * 1.35;
            $stream .= sprintf("%.2F g\n", $line['color']);
            $stream .= sprintf("/%s %.2F Tf\n", $line['font'], $line['size']);
            $stream .= sprintf("1 0 0 1 %.2F %.2F Tm\n", self::MARGIN, $y);
            $stream .= '(' . self::escape($line['text']) . ") Tj\n";
        }

        return $stream . "ET";
    }

    private static function escape(string $text): string
    {
        $text = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        $text = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
