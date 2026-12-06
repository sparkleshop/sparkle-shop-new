<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class StickerSheetSync
{
    public function __construct(private readonly GoogleSheetsClient $sheets) {}

    public function isEnabled(): bool
    {
        return (string) config('sparkle.sticker_sheet.id') !== '';
    }

    public function shouldScheduleSync(): bool
    {
        if (! $this->isEnabled()) {
            return false;
        }

        $lastSync = Setting::current()->sheet_last_synced_at;

        return ! $lastSync || $lastSync->lte(now()->subSeconds(60));
    }

    public function sync(): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        return $this->withLock(function (): bool {
            $pushSucceeded = $this->pushUnlocked();
            $pushError = Setting::current()->sheet_last_error;
            $pullSucceeded = $this->pullUnlocked();

            if ($pullSucceeded && ! $pushSucceeded && $pushError) {
                Setting::current()->update(['sheet_last_error' => $pushError]);
            }

            return $pushSucceeded && $pullSucceeded;
        });
    }

    public function syncIfDue(): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        return $this->withLock(function (): bool {
            $lastSync = Setting::current()->sheet_last_synced_at;
            if ($lastSync && $lastSync->gt(now()->subSeconds(60))) {
                return true;
            }
            if (Cache::has('sticker-sheet-request-sync-throttle')) {
                return true;
            }
            Cache::put('sticker-sheet-request-sync-throttle', true, now()->addMinute());

            return $this->syncUnlocked();
        });
    }

    public function pull(): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        return $this->withLock(fn (): bool => $this->pullUnlocked());
    }

    public function push(): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        return $this->withLock(fn (): bool => $this->pushUnlocked());
    }

    private function syncUnlocked(): bool
    {
        $pushSucceeded = $this->pushUnlocked();
        $pushError = Setting::current()->sheet_last_error;
        $pullSucceeded = $this->pullUnlocked();

        if ($pullSucceeded && ! $pushSucceeded && $pushError) {
            Setting::current()->update(['sheet_last_error' => $pushError]);
        }

        return $pushSucceeded && $pullSucceeded;
    }

    private function pullUnlocked(): bool
    {
        try {
            $values = $this->sheets->readTab();
            $columns = $this->columns($values, ['code', 'quantity', 'remaining']);
            $now = now();
            $codes = [];

            foreach (array_slice($values, $columns['header_row'] + 1, null, true) as $rowIndex => $row) {
                $code = trim((string) ($row[$columns['code']] ?? ''));
                if ($code === '') {
                    continue;
                }
                if (isset($codes[$code])) {
                    Log::warning('Duplicate sticker code skipped during sheet pull.', ['code' => $code]);

                    continue;
                }
                $codes[$code] = true;

                $name = isset($columns['name']) ? trim((string) ($row[$columns['name']] ?? '')) : '';
                $imageValue = isset($columns['image']) ? (string) ($row[$columns['image']] ?? '') : '';
                $totalQuantity = $this->parseOptionalQuantity($row[$columns['quantity']] ?? null, $code);
                $sold = isset($columns['sold']) ? $this->parseQuantity($row[$columns['sold']] ?? null, $code) : 0;
                $remaining = $this->parseOptionalQuantity($row[$columns['remaining']] ?? null, $code);
                $quantity = $totalQuantity === null
                    ? null
                    : ($remaining ?? max(0, $totalQuantity - $sold));

                Product::query()->updateOrCreate(
                    ['source' => 'sheet', 'sheet_code' => $code],
                    [
                        'name' => $name !== '' ? $name : $code,
                        'category' => 'stickers',
                        'price' => Setting::current()->sticker_price,
                        'image_url' => $this->imageUrl($imageValue),
                        'stock_quantity' => $quantity,
                        'is_active' => true,
                        'sheet_synced_at' => $now,
                    ],
                );
            }

            Product::query()
                ->where('source', 'sheet')
                ->whereNotIn('sheet_code', array_keys($codes))
                ->update(['is_active' => false, 'sheet_synced_at' => $now]);

            Setting::current()->update(['sheet_last_synced_at' => $now, 'sheet_last_error' => null]);

            return true;
        } catch (Throwable $exception) {
            $this->recordFailure('pull', $exception);

            return false;
        }
    }

    private function pushUnlocked(): bool
    {
        $pendingProducts = Product::query()
            ->where('source', 'sheet')
            ->where('pending_sheet_delta', '>', 0)
            ->orderBy('id')
            ->get();

        if ($pendingProducts->isEmpty()) {
            return true;
        }

        try {
            $values = $this->sheets->readTab();
            $columns = $this->columns($values, ['code', 'sold', 'remaining', 'quantity']);
            $sheetRows = [];

            foreach (array_slice($values, $columns['header_row'] + 1, null, true) as $rowIndex => $row) {
                $code = trim((string) ($row[$columns['code']] ?? ''));
                if ($code === '') {
                    continue;
                }
                if (isset($sheetRows[$code])) {
                    Log::warning('Duplicate sticker code skipped during sheet push lookup.', ['code' => $code]);

                    continue;
                }

                $sheetRows[$code] = [
                    'row_number' => $rowIndex + 1,
                    'sold' => $this->parseQuantity($row[$columns['sold']] ?? null, $code),
                    'quantity' => $this->parseOptionalQuantity($row[$columns['quantity']] ?? null, $code),
                ];
            }

            $updates = [];
            $applied = [];
            $hasMissingCode = false;
            $hasCappedDelta = false;
            $hasUncounted = false;

            foreach ($pendingProducts as $product) {
                $code = (string) $product->sheet_code;
                if (! isset($sheetRows[$code])) {
                    Log::warning('Sticker code missing during sheet push.', ['code' => $code]);
                    $hasMissingCode = true;

                    continue;
                }

                $delta = (int) $product->pending_sheet_delta;
                if ($sheetRows[$code]['quantity'] === null) {
                    $hasUncounted = true;
                    Log::warning('Uncounted sticker skipped during sheet push.', ['code' => $code]);

                    continue;
                }
                $availableSold = $sheetRows[$code]['quantity'] === null
                    ? $delta
                    : max(0, $sheetRows[$code]['quantity'] - $sheetRows[$code]['sold']);
                $appliedDelta = min($delta, $availableSold);
                if ($appliedDelta < $delta) {
                    $hasCappedDelta = true;
                    Log::warning('Sticker sales capped by sheet quantity.', ['code' => $code]);
                }
                if ($appliedDelta === 0) {
                    continue;
                }
                $newSold = $sheetRows[$code]['sold'] + $appliedDelta;
                $updates[] = [
                    'range' => $this->sheets->cellRange($columns['sold'], $sheetRows[$code]['row_number']),
                    'values' => [[(string) $newSold]],
                ];
                $applied[] = ['id' => $product->id, 'delta' => $appliedDelta];
            }

            if ($updates !== []) {
                $this->sheets->writeSoldCells($updates);
                DB::transaction(function () use ($applied): void {
                    foreach ($applied as $update) {
                        $product = Product::query()->lockForUpdate()->find($update['id']);
                        if (! $product) {
                            continue;
                        }

                        $product->stock_quantity = max(0, (int) $product->stock_quantity - $update['delta']);
                        $product->pending_sheet_delta = max(0, $product->pending_sheet_delta - $update['delta']);
                        $product->save();
                    }
                });
            }

            if ($hasMissingCode) {
                $this->setError('Some sticker codes were not found in the Google Sheet.');

                return false;
            }

            if ($hasCappedDelta) {
                $this->setError('Sticker sales were capped by the sheet Quantity values.');

                return false;
            }

            if ($hasUncounted) {
                $this->setError('Some sticker rows have a blank Quantity and were skipped during push.');

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            $this->recordFailure('push', $exception);

            return false;
        }
    }

    /** @param array<int, array<int, mixed>> $values
     * @return array{code: int, image?: int, quantity: int, sold?: int, remaining: int, status?: int, name?: int, header_row: int}
     */
    private function columns(array $values, array $required = ['code', 'remaining']): array
    {
        $configured = config('sparkle.sticker_sheet.columns', []);
        $configuredColumns = [
            'code' => $this->normalizeHeader((string) ($configured['code'] ?? 'Code')),
            'image' => $this->normalizeHeader((string) ($configured['image'] ?? 'Sticker image')),
            'quantity' => $this->normalizeHeader((string) ($configured['quantity'] ?? 'Quantity')),
            'sold' => $this->normalizeHeader((string) ($configured['sold'] ?? 'Sold')),
            'remaining' => $this->normalizeHeader((string) ($configured['remaining'] ?? 'Remaining')),
            'status' => $this->normalizeHeader((string) ($configured['status'] ?? 'Status')),
        ];
        $headerRow = null;
        $headers = [];
        foreach (array_slice($values, 0, 15, true) as $rowIndex => $row) {
            if (! is_array($row)) {
                continue;
            }
            $candidate = [];
            foreach ($row as $index => $header) {
                $candidate[$this->normalizeHeader((string) $header)] ??= $index;
            }
            if (isset($candidate[$configuredColumns['code']], $candidate[$configuredColumns['remaining']])) {
                $headerRow = $rowIndex;
                $headers = $candidate;
                break;
            }
        }
        if ($headerRow === null) {
            throw new StickerSheetSyncException('Could not find a header row containing the configured Code and Remaining columns in the first 15 rows.');
        }
        $columns = [];
        foreach ($configuredColumns as $key => $columnName) {
            if (isset($headers[$columnName])) {
                $columns[$key] = $headers[$columnName];
            } elseif (in_array($key, $required, true)) {
                $label = ucfirst($key);
                throw new StickerSheetSyncException("Sticker sheet is missing the configured {$label} column.");
            }
        }
        if (isset($headers['name'])) {
            $columns['name'] = $headers['name'];
        }
        $columns['header_row'] = $headerRow;

        return $columns;
    }

    private function normalizeHeader(string $header): string
    {
        return strtolower(preg_replace('/[\s_-]+/u', '', trim($header)) ?? '');
    }

    private function parseQuantity(mixed $value, string $code): int
    {
        $quantity = trim((string) $value);
        if ($quantity === '') {
            return 0;
        }
        if (! is_numeric($quantity)) {
            Log::warning('Non-numeric sticker quantity treated as zero.', ['code' => $code]);

            return 0;
        }

        $number = (float) $quantity;
        if ($number < 0) {
            return 0;
        }
        if (floor($number) !== $number) {
            Log::warning('Non-integer sticker quantity treated as zero.', ['code' => $code]);

            return 0;
        }

        return min((int) $number, 4294967295);
    }

    private function parseOptionalQuantity(mixed $value, string $code): ?int
    {
        $quantity = trim((string) $value);
        if ($quantity === '') {
            return null;
        }
        if (! is_numeric($quantity)) {
            Log::warning('Non-numeric sticker quantity treated as zero.', ['code' => $code]);

            return null;
        }
        $number = (float) $quantity;
        if (floor($number) !== $number) {
            Log::warning('Non-integer sticker quantity treated as zero.', ['code' => $code]);

            return null;
        }

        return max(0, min((int) $number, 4294967295));
    }

    private function imageUrl(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^=IMAGE\(\s*"([^"]+)"(?:\s*,[^)]*)?\s*\)$/i', $value, $matches) === 1) {
            $value = trim($matches[1]);
        }

        $parts = parse_url($value);
        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        if (strtolower($parts['host']) === 'drive.google.com') {
            $fileId = null;
            if (preg_match('~^/file/d/([A-Za-z0-9_-]+)(?:/|$)~', (string) ($parts['path'] ?? ''), $matches) === 1) {
                $fileId = $matches[1];
            }
            parse_str((string) ($parts['query'] ?? ''), $query);
            if (! $fileId && isset($query['id']) && is_string($query['id'])) {
                $fileId = $query['id'];
            }
            if ($fileId !== null && preg_match('/^[A-Za-z0-9_-]+$/', $fileId) === 1) {
                return 'https://drive.google.com/thumbnail?id='.rawurlencode($fileId).'&sz=w1000';
            }
        }

        return $value;
    }

    private function setError(string $message): void
    {
        Setting::current()->update(['sheet_last_error' => $message]);
    }

    private function recordFailure(string $operation, Throwable $exception): void
    {
        $message = $exception instanceof StickerSheetSyncException
            ? $exception->getMessage()
            : 'Google Sheets API request failed.';
        Log::error('Sticker sheet '.$operation.' failed.', ['reason' => $message]);
        $this->setError($message);
    }

    private function withLock(callable $operation): bool
    {
        $lock = Cache::lock('sticker-sheet-sync', 30);
        if (! $lock->get()) {
            return false;
        }

        try {
            return (bool) $operation();
        } finally {
            $lock->release();
        }
    }
}
