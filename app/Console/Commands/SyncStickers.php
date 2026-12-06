<?php

namespace App\Console\Commands;

use App\Support\StickerSheetSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sparkle:sync-stickers')]
#[Description('Sync sticker stock with Google Sheets')]
class SyncStickers extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(StickerSheetSync $sync): int
    {
        if (! $sync->isEnabled()) {
            $this->info('Google Sheets integration is disabled.');

            return self::SUCCESS;
        }

        return $sync->sync() ? self::SUCCESS : self::FAILURE;
    }
}
