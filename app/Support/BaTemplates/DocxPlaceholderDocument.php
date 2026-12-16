<?php

namespace App\Support\BaTemplates;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Reads and fills the {{...}} placeholders of a .docx (body, headers and footers).
 *
 * Word often splits a placeholder over several runs (e.g. "{{nama_" + "pelanggan}}"), so the
 * text of each paragraph is joined first and a replacement is written into the run where the
 * placeholder starts; the rest of it is cut from the following runs. The formatting of the
 * first run is kept. A DocxImage value (a signature) becomes an inline picture in that run.
 */
class DocxPlaceholderDocument
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const PATTERN = '/\{\{(.*?)\}\}/s';

    /** Stands in the text for the n-th image until the run is split around it. */
    private const IMAGE_MARK = '/\x{E000}(\d+)\x{E001}/u';

    /** Stands in for a placeholder in the base PDF of the offline preview (fillMarkers). */
    public const MARKER_FORMAT = 'QZ%04dQZ';

    public const MARKER_PATTERN = '/QZ\d{4}QZ/';

    private const REL_IMAGE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image';

    /**
     * Placeholders in document order, normalised and without duplicates.
     *
     * @return array<int, string>
     */
    public static function placeholders(string $docxPath): array
    {
        $found = [];
        self::eachPart($docxPath, false, function (DOMDocument $dom) use (&$found) {
            foreach (self::paragraphs($dom) as $texts) {
                $joined = implode('', array_map(fn (DOMElement $t) => $t->textContent, $texts));
                preg_match_all(self::PATTERN, $joined, $matches);
                foreach ($matches[1] as $raw) {
                    $found[] = BaPlaceholders::normalize($raw);
                }
            }

            return false;
        });

        return array_values(array_unique($found));
    }

    /**
     * Copies the docx to $targetPath with every placeholder replaced by $valueFor(placeholder):
     * text, or a DocxImage for a picture.
     *
     * @param  callable(string): (string|DocxImage)  $valueFor  gets the normalised placeholder
     */
    public static function fill(string $docxPath, string $targetPath, callable $valueFor): void
    {
        if (! copy($docxPath, $targetPath)) {
            throw new RuntimeException('Salinan template gagal dibuat.');
        }

        self::eachPart($targetPath, true, function (DOMDocument $dom, string $part, ZipArchive $zip) use ($valueFor) {
            $images = [];
            $changed = false;
            foreach (self::paragraphs($dom) as $texts) {
                $changed = self::fillParagraph($texts, $valueFor, $images) || $changed;
            }
            if ($images !== []) {
                self::placeImages($dom, $images, $part, $zip);
            }

            return $changed;
        });
    }

    /**
     * Copies the docx to $targetPath with every placeholder occurrence replaced by a unique
     * marker (QZ0001QZ, QZ0002QZ, ... in document order) in white: invisible in the PDF but
     * taking room and readable by PdfFieldLocator, so the base PDF of the offline preview
     * keeps the layout and the positions of the placeholders are known.
     *
     * @return array<string, string> marker => normalised placeholder
     */
    public static function fillMarkers(string $docxPath, string $targetPath): array
    {
        $markers = [];
        self::fill($docxPath, $targetPath, function (string $placeholder) use (&$markers) {
            $marker = sprintf(self::MARKER_FORMAT, count($markers) + 1);
            $markers[$marker] = $placeholder;

            return $marker;
        });

        self::eachPart($targetPath, true, function (DOMDocument $dom) {
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', self::W);
            $changed = false;
            foreach (iterator_to_array($xpath->query('//w:t')) as $t) {
                while (preg_match(self::MARKER_PATTERN, $t->textContent, $match, PREG_OFFSET_CAPTURE)) {
                    $t = self::splitWhite($dom, $xpath, $t, $match[0][1], strlen($match[0][0]));
                    $changed = true;
                }
            }

            return $changed;
        });

        return $markers;
    }

    /**
     * Splits the run of $t around bytes [$at, $at + $length): before stays, the marker gets a
     * run of its own in white, the rest goes to a third run. Returns the w:t of the rest.
     */
    private static function splitWhite(DOMDocument $dom, DOMXPath $xpath, DOMElement $t, int $at, int $length): DOMElement
    {
        $run = $t->parentNode;
        $text = $t->textContent;
        $t->textContent = substr($text, 0, $at);
        $properties = $xpath->query('w:rPr', $run)->item(0);

        $newRun = function (string $content, bool $white) use ($dom, $properties): array {
            $r = $dom->createElementNS(self::W, 'w:r');
            $rPr = $properties ? $properties->cloneNode(true) : $dom->createElementNS(self::W, 'w:rPr');
            if ($white) {
                foreach (iterator_to_array($rPr->childNodes) as $child) {
                    if ($child instanceof DOMElement && in_array($child->localName, ['color', 'highlight', 'shd'], true)) {
                        $rPr->removeChild($child);
                    }
                }
                $color = $dom->createElementNS(self::W, 'w:color');
                $color->setAttributeNS(self::W, 'w:val', 'FFFFFF');
                $rPr->appendChild($color);
            }
            if ($rPr->hasChildNodes()) {
                $r->appendChild($rPr);
            }
            $wt = $r->appendChild($dom->createElementNS(self::W, 'w:t'));
            $wt->textContent = $content;
            $wt->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');

            return [$r, $wt];
        };

        [$markerRun] = $newRun(substr($text, $at, $length), true);
        [$restRun, $restText] = $newRun(substr($text, $at + $length), false);
        // What followed the text in its run (a tab, a break, more text) goes after the marker.
        $following = [];
        for ($node = $t->nextSibling; $node; $node = $node->nextSibling) {
            $following[] = $node;
        }
        foreach ($following as $node) {
            $restRun->appendChild($node);
        }
        $run->parentNode->insertBefore($restRun, $run->nextSibling);
        $run->parentNode->insertBefore($markerRun, $restRun);

        return $restText;
    }

    /**
     * @param  array<int, DOMElement>  $texts  the w:t elements of one paragraph
     * @param  array<int, DocxImage>  $images  collects the pictures, marked in the text
     */
    private static function fillParagraph(array $texts, callable $valueFor, array &$images): bool
    {
        $joined = implode('', array_map(fn (DOMElement $t) => $t->textContent, $texts));
        if (! preg_match_all(self::PATTERN, $joined, $matches, PREG_OFFSET_CAPTURE)) {
            return false;
        }

        // Character ranges of each w:t in the joined text (multibyte safe).
        $ranges = [];
        $offset = 0;
        foreach ($texts as $i => $t) {
            $length = mb_strlen($t->textContent);
            $ranges[$i] = [$offset, $offset + $length];
            $offset += $length;
        }

        // Replace from the last match back, so earlier offsets stay valid.
        foreach (array_reverse($matches[0]) as [$whole, $byteOffset]) {
            $start = mb_strlen(substr($joined, 0, $byteOffset));
            $end = $start + mb_strlen($whole);
            $value = $valueFor(BaPlaceholders::normalize($whole));
            if ($value instanceof DocxImage) {
                $images[] = $value;
                $value = "\u{E000}".(count($images) - 1)."\u{E001}";
            }

            foreach ($texts as $i => $t) {
                [$from, $to] = $ranges[$i];
                if ($to <= $start || $from >= $end) {
                    continue;
                }
                $content = $t->textContent;
                $cutFrom = max($start, $from) - $from;
                $cutTo = min($end, $to) - $from;
                $insert = $from <= $start && $start < $to ? $value : '';
                $t->textContent = mb_substr($content, 0, $cutFrom).$insert.mb_substr($content, $cutTo);
                $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            }
        }

        return true;
    }

    /**
     * Splits each run holding an image mark: the text before stays in the run, then a run with
     * the picture, then a run (same formatting) with the rest of the text.
     *
     * @param  array<int, DocxImage>  $images
     */
    private static function placeImages(DOMDocument $dom, array $images, string $part, ZipArchive $zip): void
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);
        $relIds = self::addImageFiles($images, $part, $zip);

        foreach (iterator_to_array($xpath->query('//w:t')) as $t) {
            while (preg_match(self::IMAGE_MARK, $t->textContent, $match, PREG_OFFSET_CAPTURE)) {
                $run = $t->parentNode;
                $text = $t->textContent;
                $after = substr($text, $match[0][1] + strlen($match[0][0]));
                $t->textContent = substr($text, 0, $match[0][1]);

                $properties = $xpath->query('w:rPr', $run)->item(0);
                $picture = $dom->createElementNS(self::W, 'w:r');
                if ($properties) {
                    $picture->appendChild($properties->cloneNode(true));
                }
                $picture->appendChild(self::drawing($dom, $images[(int) $match[1][0]], $relIds[(int) $match[1][0]], (int) $match[1][0]));

                $rest = $dom->createElementNS(self::W, 'w:r');
                if ($properties) {
                    $rest->appendChild($properties->cloneNode(true));
                }
                $restText = $rest->appendChild($dom->createElementNS(self::W, 'w:t'));
                $restText->textContent = $after;
                $restText->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');

                $run->parentNode->insertBefore($rest, $run->nextSibling);
                $run->parentNode->insertBefore($picture, $rest);
                $t = $restText; // the rest may hold another image
            }
        }
    }

    /**
     * Stores the PNGs under word/media, links them from the part's relationships and makes
     * sure the png content type is declared.
     *
     * @param  array<int, DocxImage>  $images
     * @return array<int, string> relationship id per image
     */
    private static function addImageFiles(array $images, string $part, ZipArchive $zip): array
    {
        $relsName = 'word/_rels/'.basename($part).'.rels';
        $rels = new DOMDocument;
        $rels->loadXML($zip->getFromName($relsName) ?: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>', LIBXML_NONET);

        $ids = [];
        $prefix = 'ba'.bin2hex(random_bytes(3));
        foreach ($images as $i => $image) {
            $media = "media/{$prefix}_{$i}.png";
            $zip->addFromString('word/'.$media, (string) file_get_contents($image->path));
            $ids[$i] = "rId{$prefix}{$i}";
            $relation = $rels->createElementNS('http://schemas.openxmlformats.org/package/2006/relationships', 'Relationship');
            $relation->setAttribute('Id', $ids[$i]);
            $relation->setAttribute('Type', self::REL_IMAGE);
            $relation->setAttribute('Target', $media);
            $rels->documentElement->appendChild($relation);
        }
        $zip->addFromString($relsName, $rels->saveXML());

        $types = (string) $zip->getFromName('[Content_Types].xml');
        if (! preg_match('/Extension="png"/i', $types)) {
            $zip->addFromString('[Content_Types].xml', preg_replace(
                '#(<Types[^>]*>)#',
                '$1<Default Extension="png" ContentType="image/png"/>',
                $types,
                1,
            ));
        }

        return $ids;
    }

    /** An inline picture (w:drawing) showing the image of relationship $relId. */
    private static function drawing(DOMDocument $dom, DocxImage $image, string $relId, int $number): DOMElement
    {
        [$cx, $cy] = $image->extent();
        $id = 9000 + $number;
        $xml = <<<XML
            <w:drawing xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
                xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
                xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
                xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"
                xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
            <wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="{$cx}" cy="{$cy}"/><wp:docPr id="{$id}" name="Gambar {$id}"/>
            <a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>
            <pic:nvPicPr><pic:cNvPr id="{$id}" name="ttd{$id}.png"/><pic:cNvPicPr/></pic:nvPicPr>
            <pic:blipFill><a:blip r:embed="{$relId}"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>
            <pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="{$cx}" cy="{$cy}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>
            </pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing>
            XML;
        $fragment = new DOMDocument;
        $fragment->loadXML($xml, LIBXML_NONET);

        /** @var DOMElement */
        return $dom->importNode($fragment->documentElement, true);
    }

    /**
     * The w:t elements of each paragraph, grouped by their closest w:p.
     *
     * @return array<int, array<int, DOMElement>>
     */
    private static function paragraphs(DOMDocument $dom): array
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);
        $groups = [];
        foreach ($xpath->query('//w:t') as $t) {
            $p = $t->parentNode;
            while ($p && ! ($p instanceof DOMElement && $p->localName === 'p' && $p->namespaceURI === self::W)) {
                $p = $p->parentNode;
            }
            if ($p) {
                $groups[spl_object_id($p)][] = $t;
            }
        }

        return array_values($groups);
    }

    /**
     * Runs $callback on the body, headers and footers; saves a part when it returns true.
     *
     * @param  callable(DOMDocument, string, ZipArchive): bool  $callback
     */
    private static function eachPart(string $docxPath, bool $write, callable $callback): void
    {
        $zip = new ZipArchive;
        if ($zip->open($docxPath) !== true) {
            throw new RuntimeException('File Word tidak bisa dibuka. Pastikan formatnya .docx.');
        }

        try {
            // Names first: filling adds files (pictures) to the archive.
            $names = array_filter(
                array_map(fn (int $i) => $zip->getNameIndex($i), range(0, max($zip->numFiles - 1, 0))),
                fn ($name) => is_string($name) && preg_match('#^word/(document|header\d*|footer\d*)\.xml$#', $name),
            );
            foreach ($names as $name) {
                $dom = new DOMDocument;
                if (! $dom->loadXML((string) $zip->getFromName($name), LIBXML_NONET)) {
                    throw new RuntimeException("Isi {$name} pada file Word rusak.");
                }
                if ($callback($dom, $name, $zip) && $write) {
                    $zip->addFromString($name, $dom->saveXML());
                }
            }
        } finally {
            $zip->close();
        }
    }
}
