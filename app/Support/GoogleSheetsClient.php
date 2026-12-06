<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GoogleSheetsClient
{
    /** @return array<int, array<int, mixed>> */
    public function readTab(): array
    {
        return $this->readRange($this->tabRange('A1:Z2000'));
    }

    /** @return array<int, mixed> */
    public function readHeaders(): array
    {
        $rows = $this->readRange($this->tabRange('1:1'));

        return is_array($rows[0] ?? null) ? $rows[0] : [];
    }

    /** @return array<int, array<int, mixed>> */
    public function readColumn(int $columnIndex): array
    {
        $column = $this->columnLetters($columnIndex);

        return $this->readRange($this->tabRange($column.':'.$column));
    }

    private function readRange(string $range): array
    {
        $sheetId = (string) config('sparkle.sticker_sheet.id');
        if ($sheetId === '' || (string) config('sparkle.sticker_sheet.tab') === '') {
            throw new StickerSheetSyncException('Google Sheets ID or tab is not configured.');
        }

        $url = 'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheetId).'/values/'.rawurlencode($range);
        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(20)
            ->get($url, ['valueRenderOption' => 'FORMULA']);

        if (! $response->successful()) {
            throw new StickerSheetSyncException('Google Sheets API request failed.');
        }

        $values = $response->json('values', []);

        return is_array($values) ? $values : [];
    }

    private function tabRange(string $range): string
    {
        $tab = str_replace("'", "''", (string) config('sparkle.sticker_sheet.tab'));

        return "'{$tab}'!{$range}";
    }

    /** @param array<int, array{range: string, values: array<int, array<int, string>>}> $data */
    public function writeSoldCells(array $data): void
    {
        if ($data === []) {
            return;
        }

        $sheetId = (string) config('sparkle.sticker_sheet.id');
        $url = 'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheetId).'/values:batchUpdate';
        $response = Http::withToken($this->accessToken())
            ->acceptJson()
            ->timeout(20)
            ->post($url, ['valueInputOption' => 'RAW', 'data' => $data]);

        if (! $response->successful()) {
            throw new StickerSheetSyncException('Google Sheets Sold update failed.');
        }
    }

    public function cellRange(int $columnIndex, int $rowNumber): string
    {
        return $this->tabRange($this->columnLetters($columnIndex).$rowNumber);
    }

    private function accessToken(): string
    {
        return Cache::remember('google-sheets-service-account-token', now()->addMinutes(50), function (): string {
            $file = (string) config('sparkle.sticker_sheet.service_account_file');
            $json = $file !== '' ? @file_get_contents($file) : false;
            $account = is_string($json) ? json_decode($json, true) : null;

            if (! is_array($account)
                || empty($account['client_email'])
                || empty($account['private_key'])
                || empty($account['token_uri'])
                || ! str_starts_with((string) $account['token_uri'], 'https://')) {
                throw new StickerSheetSyncException('Google service account configuration is invalid.');
            }

            $now = time();
            $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
            $claims = $this->base64UrlEncode(json_encode([
                'iss' => $account['client_email'],
                'scope' => 'https://www.googleapis.com/auth/spreadsheets',
                'aud' => $account['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR));
            $unsignedToken = $header.'.'.$claims;
            $privateKey = openssl_pkey_get_private($account['private_key']);

            if ($privateKey === false || ! openssl_sign($unsignedToken, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
                throw new StickerSheetSyncException('Google service account configuration is invalid.');
            }

            $assertion = $unsignedToken.'.'.$this->base64UrlEncode($signature);
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(20)
                ->post($account['token_uri'], [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $assertion,
                ]);

            if (! $response->successful() || ! is_string($response->json('access_token'))) {
                throw new StickerSheetSyncException('Google service account authentication failed.');
            }

            return $response->json('access_token');
        });
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function columnLetters(int $zeroBasedIndex): string
    {
        $letters = '';
        $number = $zeroBasedIndex + 1;
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $letters = chr(65 + $remainder).$letters;
            $number = intdiv($number - $remainder - 1, 26);
        }

        return $letters;
    }
}
