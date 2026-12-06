<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\StickerSheetImageImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class StickerSheetImageImportTest extends TestCase
{
    use RefreshDatabase;

    private string $zipPath;

    protected function tearDown(): void
    {
        if (isset($this->zipPath) && is_file($this->zipPath)) {
            unlink($this->zipPath);
        }

        parent::tearDown();
    }

    public function test_import_matches_by_html_row_reports_skips_and_replaces_idempotently(): void
    {
        Storage::fake('public');
        $known = Product::factory()->create(['category' => 'stickers', 'source' => 'sheet', 'sheet_code' => 'ST-056']);
        $unknownCodeExists = Product::factory()->create(['category' => 'stickers', 'source' => 'sheet', 'sheet_code' => 'KNOWN-ONLY']);
        $html = '<html><body><table><tr><td colspan="2">Sparkle title</td></tr><tr><td>Note</td></tr><tr><th>Code</th><th>Sticker image</th></tr>'
            .'<tr><td>ST-056</td><td><img src="images/first.png"></td></tr>'
            .'<tr><td>NO-PICTURE</td><td></td></tr>'
            .'<tr><td>UNKNOWN-CODE</td><td style="background-image:url(\'images/second.png\')"></td></tr>'
            .'</table></body></html>';
        $this->makeZip($html, $this->smallPng(), $this->smallPng('second'));
        $firstReport = app(StickerSheetImageImporter::class)->import($this->zipPath, 'Inventory');
        $this->assertSame(1, $firstReport['imported']);
        $this->assertSame(['NO-PICTURE (row 5)'], $firstReport['no_picture']);
        $this->assertSame(['UNKNOWN-CODE'], $firstReport['unmatched']);
        $this->assertSame([], $firstReport['failed']);
        $firstPath = $known->fresh()->image_path;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);
        $this->assertNull($unknownCodeExists->fresh()->image_path);

        $secondReport = app(StickerSheetImageImporter::class)->import($this->zipPath, 'Inventory');
        $this->assertSame(1, $secondReport['imported']);
        $this->assertNotSame($firstPath, $known->fresh()->image_path);
        Storage::disk('public')->assertMissing($firstPath);
        $this->assertSame(1, count(Storage::disk('public')->allFiles('stickers')));
    }

    public function test_import_reports_invalid_image_bytes(): void
    {
        Storage::fake('public');
        Product::factory()->create(['category' => 'stickers', 'source' => 'sheet', 'sheet_code' => 'BAD']);
        $html = '<table><tr><th>Code</th><th>Sticker image</th></tr><tr><td>BAD</td><td><img src="bad.png"></td></tr></table>';
        $this->makeZip($html, 'not an image');

        $this->artisan('sparkle:import-sheet-images', ['zip' => $this->zipPath])
            ->expectsOutputToContain('BAD (bad.png)')
            ->assertExitCode(0);
        $this->assertNull(Product::query()->where('sheet_code', 'BAD')->value('image_path'));
    }

    public function test_import_command_prints_summary(): void
    {
        Storage::fake('public');
        $html = '<table><tr><th>Code</th><th>Sticker image</th></tr><tr><td>UNKNOWN</td><td><img src="missing.png"></td></tr></table>';
        $this->makeZip($html, 'not an image');

        $this->artisan('sparkle:import-sheet-images', ['zip' => $this->zipPath])
            ->expectsOutput('Imported: 0')
            ->expectsOutputToContain('UNKNOWN')
            ->expectsOutputToContain('sparkle:sync-stickers')
            ->assertExitCode(0);
    }

    private function makeZip(string $html, string $firstImage, ?string $secondImage = null): void
    {
        $this->zipPath = tempnam(sys_get_temp_dir(), 'sparkle-sheet-');
        $zip = new ZipArchive();
        $this->assertSame(true, $zip->open($this->zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('Inventory.html', $html);
        $zip->addFromString('images/first.png', $firstImage);
        if ($secondImage !== null) {
            $zip->addFromString('images/second.png', $secondImage);
        }
        $zip->close();
    }

    private function smallPng(string $variant = 'first'): string
    {
        $images = [
            'first' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/gWQAAAAASUVORK5CYII=',
            'second' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/gWQAAAAASUVORK5CYII=',
        ];

        return base64_decode($images[$variant]);
    }
}
