<?php

namespace App\Support\BaTemplates;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

/**
 * Finds where the markers of DocxPlaceholderDocument::fillMarkers() landed in the PDF made from
 * that docx, so the phone can write the values there (offline BA preview).
 *
 * A field is placed at the marker's baseline. Its width runs to the next text on the same line
 * (e.g. the rest of a sentence or the next table cell), else to the right margin, taken as wide
 * as the page's left margin.
 */
class PdfFieldLocator
{
    /** Two texts are on the same line when their baselines are this close (pt). */
    private const SAME_LINE = 2.0;

    /** Room kept free before the next text (pt). */
    private const GAP = 4.0;

    /**
     * @param  array<string, string>  $markers  marker => placeholder (fillMarkers)
     * @return list<array{placeholder: string, page: int, x: float, y: float, font_size: float, width: float}>
     */
    public static function locate(string $pdfBytes, array $markers): array
    {
        $config = new Config;
        $config->setDataTmFontInfoHasToBeIncluded(true);
        $pdf = (new Parser([], $config))->parseContent($pdfBytes);

        $fields = [];
        foreach ($pdf->getPages() as $index => $page) {
            $pageWidth = (float) ($page->getDetails()['MediaBox'][2] ?? 595.28);
            $texts = [];
            foreach ($page->getDataTm() as $item) {
                [$tm, $text] = $item;
                if (trim((string) $text) === '') {
                    continue;
                }
                $texts[] = [
                    'x' => (float) $tm[4],
                    'y' => (float) $tm[5],
                    'size' => (float) ($item[3] ?? 11) * abs((float) $tm[3] ?: 1.0),
                    'text' => (string) $text,
                ];
            }
            if ($texts === []) {
                continue;
            }
            $rightEdge = $pageWidth - min(array_column($texts, 'x'));

            foreach ($texts as $text) {
                if (! preg_match_all(DocxPlaceholderDocument::MARKER_PATTERN, $text['text'], $found)) {
                    continue;
                }
                $next = $rightEdge;
                foreach ($texts as $other) {
                    if ($other['x'] > $text['x'] && abs($other['y'] - $text['y']) <= self::SAME_LINE) {
                        $next = min($next, $other['x'] - self::GAP);
                    }
                }
                foreach ($found[0] as $marker) {
                    if (! isset($markers[$marker])) {
                        continue;
                    }
                    $fields[] = [
                        'placeholder' => $markers[$marker],
                        'page' => $index,
                        'x' => round($text['x'], 2),
                        'y' => round($text['y'], 2),
                        'font_size' => round($text['size'], 2),
                        'width' => round(max($next - $text['x'], 0), 2),
                    ];
                }
            }
        }

        return $fields;
    }
}
