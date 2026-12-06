<?php

namespace App\Support;

use App\Models\Product;
use DOMDocument;
use DOMElement;
use DOMXPath;
use finfo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class StickerSheetImageImporter
{
    private const MAX_BYTES = 3072 * 1024;

    /** @return array{imported: int, no_picture: array<int, string>, unmatched: array<int, string>, failed: array<int, string>} */
    public function import(string $zipPath, string $sheet): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive is required to import sheet images.');
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Could not open the supplied ZIP archive.');
        }

        try {
            $htmlName = $this->findHtml($zip, $sheet);
            if ($htmlName === null) {
                throw new RuntimeException('Could not find an HTML file for sheet "'.$sheet.'" in the ZIP archive.');
            }
            $html = $zip->getFromName($htmlName);
            if (! is_string($html)) {
                throw new RuntimeException('Could not read the HTML file for sheet "'.$sheet.'".');
            }

            [$rows, $codeColumn, $imageColumn] = $this->findTableRows($html, $htmlName);
            $pictureRows = [];
            foreach ($rows as $rowNumber => $row) {
                $cells = $this->cells($row);
                if (isset($cells[$imageColumn]) && $this->imageReference($cells[$imageColumn]) !== null) {
                    $pictureRows[$rowNumber] = [$cells, $this->imageReference($cells[$imageColumn])];
                }
            }
            if ($pictureRows === []) {
                throw new RuntimeException('No picture was found in the Sticker image column. HTML structure: '.$this->preview($html));
            }

            $report = ['imported' => 0, 'no_picture' => [], 'unmatched' => [], 'failed' => []];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            foreach ($rows as $rowNumber => $row) {
                $cells = $this->cells($row);
                $code = trim($cells[$codeColumn]->textContent ?? '');
                if ($code === '') {
                    continue;
                }
                $reference = $this->imageReference($cells[$imageColumn] ?? null);
                if ($reference === null) {
                    $report['no_picture'][] = $code.' (row '.($rowNumber + 1).')';

                    continue;
                }

                $product = Product::query()->where('source', 'sheet')->where('sheet_code', $code)->first();
                if (! $product) {
                    $report['unmatched'][] = $code;

                    continue;
                }

                $entry = $this->resolveZipEntry($htmlName, $reference);
                $bytes = $entry !== null ? $zip->getFromName($entry) : false;
                $mime = is_string($bytes) ? $finfo->buffer($bytes) : false;
                $normalized = is_string($bytes) && is_string($mime)
                    ? $this->prepareImage($bytes, $mime)
                    : null;
                if ($normalized === null) {
                    $report['failed'][] = $code.' ('.$reference.')';

                    continue;
                }

                $path = 'stickers/'.Str::random(40).'.'.$normalized['extension'];
                if (! Storage::disk('public')->put($path, $normalized['bytes'])) {
                    $report['failed'][] = $code.' (could not save image)';

                    continue;
                }
                $oldPath = $product->image_path;
                $product->image_path = $path;
                $product->save();
                if ($oldPath) {
                    Storage::disk('public')->delete($oldPath);
                }
                $report['imported']++;
            }

            return $report;
        } finally {
            $zip->close();
        }
    }

    private function findHtml(ZipArchive $zip, string $sheet): ?string
    {
        $htmlFiles = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);
            if (is_string($name) && preg_match('/\.html?$/i', $name) === 1) {
                $htmlFiles[] = $name;
            }
        }
        $wanted = $this->normalizeName(pathinfo($sheet, PATHINFO_FILENAME));
        foreach ($htmlFiles as $name) {
            if ($this->normalizeName(pathinfo($name, PATHINFO_FILENAME)) === $wanted) {
                return $name;
            }
        }

        return count($htmlFiles) === 1 ? $htmlFiles[0] : null;
    }

    /** @return array{0: array<int, DOMElement>, 1: int, 2: int} */
    private function findTableRows(string $html, string $htmlName): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $loaded) {
            throw new RuntimeException('Could not parse the sheet HTML. HTML structure: '.$this->preview($html));
        }

        $xpath = new DOMXPath($document);
        foreach ($xpath->query('//table') ?: [] as $table) {
            $rows = [];
            foreach ($xpath->query('.//tr', $table) ?: [] as $row) {
                if ($row instanceof DOMElement) {
                    $rows[] = $row;
                }
            }
            foreach ($rows as $index => $row) {
                $cells = $this->cells($row);
                $headers = [];
                foreach ($cells as $cellIndex => $cell) {
                    $headers[$this->normalizeName($cell->textContent)] ??= $cellIndex;
                }
                if (isset($headers['code'], $headers['stickerimage'])) {
                    return [array_slice($rows, $index + 1, null, true), $headers['code'], $headers['stickerimage']];
                }
            }
        }

        throw new RuntimeException('Could not find a table header row with Code and Sticker image. HTML structure: '.$this->preview($html));
    }

    /** @return array<int, DOMElement> */
    private function cells(DOMElement $row): array
    {
        $cells = [];
        foreach ($row->childNodes as $child) {
            if ($child instanceof DOMElement && in_array(strtolower($child->tagName), ['td', 'th'], true)) {
                $cells[] = $child;
            }
        }

        return $cells;
    }

    private function imageReference(?DOMElement $cell): ?string
    {
        if (! $cell) {
            return null;
        }
        foreach ($cell->getElementsByTagName('img') as $image) {
            if ($image instanceof DOMElement && trim($image->getAttribute('src')) !== '') {
                return trim($image->getAttribute('src'));
            }
        }
        foreach ([$cell, ...iterator_to_array($cell->getElementsByTagName('*'))] as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }
            $style = $element->getAttribute('style');
            if (preg_match('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $style, $matches) === 1) {
                return trim($matches[1]);
            }
            if ($element->hasAttribute('background')) {
                return trim($element->getAttribute('background'));
            }
        }

        return null;
    }

    private function resolveZipEntry(string $htmlName, string $reference): ?string
    {
        $path = parse_url(html_entity_decode($reference, ENT_QUOTES | ENT_HTML5), PHP_URL_PATH);
        if (! is_string($path) || $path === '' || preg_match('/^[a-z][a-z0-9+.-]*:/i', $reference) === 1) {
            return null;
        }
        $path = rawurldecode(str_replace('\\', '/', $path));
        $directory = dirname(str_replace('\\', '/', $htmlName));
        $parts = str_starts_with($path, '/') || $directory === '.' ? [] : explode('/', $directory);
        foreach (explode('/', ltrim($path, '/')) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);

                continue;
            }
            $parts[] = $segment;
        }
        $entry = implode('/', $parts);

        return $entry !== '' ? $entry : null;
    }

    /** @return array{bytes: string, extension: string}|null */
    private function prepareImage(string $bytes, string $mime): ?array
    {
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        if (! isset($extensions[$mime])) {
            return null;
        }
        if (strlen($bytes) <= self::MAX_BYTES && $mime !== 'image/gif') {
            return ['bytes' => $bytes, 'extension' => $extensions[$mime]];
        }
        if (! function_exists('imagecreatefromstring')) {
            return strlen($bytes) <= self::MAX_BYTES
                ? ['bytes' => $bytes, 'extension' => $extensions[$mime]]
                : null;
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            return null;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, 2400 / max(1, $width, $height));
        $extension = function_exists('imagewebp') ? 'webp' : 'png';
        $attempt = 0;
        do {
            $newWidth = max(1, (int) floor($width * $scale));
            $newHeight = max(1, (int) floor($height * $scale));
            $target = imagecreatetruecolor($newWidth, $newHeight);
            if ($extension === 'png') {
                imagealphablending($target, false);
                imagesavealpha($target, true);
                $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
                imagefill($target, 0, 0, $transparent);
            }
            imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            ob_start();
            if ($extension === 'webp') {
                imagewebp($target, null, max(45, 85 - $attempt * 8));
            } else {
                imagepng($target, null, 9);
            }
            $output = ob_get_clean();
            imagedestroy($target);
            if (is_string($output) && strlen($output) <= self::MAX_BYTES) {
                imagedestroy($source);

                return ['bytes' => $output, 'extension' => $extension];
            }
            $scale *= 0.8;
            $attempt++;
        } while ($attempt < 12 && $newWidth > 1 && $newHeight > 1);
        imagedestroy($source);

        return null;
    }

    private function normalizeName(string $value): string
    {
        return strtolower(preg_replace('/[\s_]+/u', '', trim($value)) ?? '');
    }

    private function preview(string $html): string
    {
        return mb_substr($html, 0, 500);
    }
}
