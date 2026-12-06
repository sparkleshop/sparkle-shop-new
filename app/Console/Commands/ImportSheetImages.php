<?php

namespace App\Console\Commands;

use App\Support\StickerSheetImageImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('sparkle:import-sheet-images {zip} {--sheet=Inventory}')]
#[Description('Import sticker pictures from a Google Sheets HTML ZIP export')]
class ImportSheetImages extends Command
{
    public function handle(StickerSheetImageImporter $importer): int
    {
        try {
            $report = $importer->import((string) $this->argument('zip'), (string) $this->option('sheet'));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Imported: '.$report['imported']);
        $this->line('Rows with no picture: '.$this->formatList($report['no_picture']));
        $this->line('Codes with no matching sticker (run php artisan sparkle:sync-stickers first): '.$this->formatList($report['unmatched']));
        $this->line('Files that failed validation or could not be read/saved: '.$this->formatList($report['failed']));

        return self::SUCCESS;
    }

    /** @param array<int, string> $items */
    private function formatList(array $items): string
    {
        return $items === [] ? 'none' : implode(', ', $items);
    }
}
