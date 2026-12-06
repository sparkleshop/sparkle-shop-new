<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Product;
use App\Models\Setting;
use App\Support\StickerSheetSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class StickerSheetIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $accountFile;

    private string $privateKey;

    private string $publicKey;

    private array $sheetRows = [];

    private bool $failSheetReads = false;

    private ?array $batchPayload = null;

    private ?string $jwtAssertion = null;

    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertNotFalse($key);
        $privateKey = '';
        $this->assertTrue(openssl_pkey_export($key, $privateKey));
        $this->privateKey = $privateKey;
        $keyDetails = openssl_pkey_get_details($key);
        $this->assertIsArray($keyDetails);
        $this->publicKey = $keyDetails['key'];

        $this->accountFile = tempnam(storage_path('framework/testing'), 'sparkle-google-');
        file_put_contents($this->accountFile, json_encode([
            'client_email' => 'sparkle-test@example.invalid',
            'private_key' => $this->privateKey,
            'token_uri' => 'https://oauth.example.invalid/token',
        ], JSON_THROW_ON_ERROR));

        config([
            'sparkle.sticker_sheet.id' => '',
            'sparkle.sticker_sheet.tab' => 'Inventory',
            'sparkle.sticker_sheet.service_account_file' => $this->accountFile,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->accountFile) && is_file($this->accountFile)) {
            unlink($this->accountFile);
        }

        parent::tearDown();
    }

    public function test_pull_matches_headers_by_normalized_name_and_parses_images_quantities_and_duplicates(): void
    {
        $settings = Setting::current();
        $settings->update(['sticker_price' => '23.75', 'sheet_last_error' => 'previous error']);
        $removed = Product::factory()->create([
            'source' => 'sheet',
            'sheet_code' => 'REMOVED',
            'category' => 'stickers',
            'is_active' => true,
        ]);
        $this->enableIntegration([
            ['STICKER-image', ' quan-tity ', 'c-o_d e', 'Name', 'status', 're-m aining', 'sold'],
            ['=IMAGE("https://img.example/one.png")', '40', 'A1', '', 'In stock', '4', '36'],
            ['https://drive.google.com/file/d/DRIVE_123/view?usp=sharing', '50', 'B2', 'Moon', 'Out of stock', '-2', '52'],
            ['http://img.example/not-secure.png', '6', 'C3', 'Rejected URL', 'Out of stock', 'many', '6'],
            ['javascript:alert(1)', '7', 'D4', 'Blank quantity', 'Out of stock', '', '7'],
            ['https://img.example/duplicate.png', '99', 'B2', 'Duplicate row', 'In stock', '99', '0'],
            ['https://img.example/no-code.png', '12', '', 'No code', 'In stock', '12', '0'],
        ]);

        $this->assertTrue(app(StickerSheetSync::class)->pull());

        $stickers = Product::query()->where('source', 'sheet')->get()->keyBy('sheet_code');
        $this->assertSame('A1', $stickers['A1']->name);
        $this->assertSame('https://img.example/one.png', $stickers['A1']->image_url);
        $this->assertSame(4, $stickers['A1']->stock_quantity);
        $this->assertSame('23.75', $stickers['A1']->price);
        $this->assertSame('https://drive.google.com/thumbnail?id=DRIVE_123&sz=w1000', $stickers['B2']->image_url);
        $this->assertSame('Moon', $stickers['B2']->name);
        $this->assertSame(0, $stickers['B2']->stock_quantity);
        $this->assertNull($stickers['C3']->image_url);
        $this->assertSame(0, $stickers['C3']->stock_quantity);
        $this->assertNull($stickers['D4']->image_url);
        $this->assertSame(0, $stickers['D4']->stock_quantity);
        $this->assertSame(5, $stickers->count());
        $this->assertFalse($removed->fresh()->is_active);
        $this->assertNull($settings->fresh()->sheet_last_error);
        $this->assertNotNull($settings->fresh()->sheet_last_synced_at);
        $this->assertNotNull($this->jwtAssertion);
        [$jwtHeader, $jwtClaims, $jwtSignature] = explode('.', $this->jwtAssertion);
        $this->assertSame(1, openssl_verify(
            $jwtHeader.'.'.$jwtClaims,
            $this->decodeBase64Url($jwtSignature),
            $this->publicKey,
            OPENSSL_ALGO_SHA256,
        ));
        $claims = json_decode($this->decodeBase64Url($jwtClaims), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('https://www.googleapis.com/auth/spreadsheets', $claims['scope']);
        $this->assertSame('https://oauth.example.invalid/token', $claims['aud']);
        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), 'valueRenderOption=FORMULA'));
    }

    public function test_sheet_pull_never_overwrites_a_website_uploaded_image_path(): void
    {
        Setting::current();
        $existing = Product::factory()->create([
            'source' => 'sheet',
            'sheet_code' => 'PHOTO-KEEP',
            'category' => 'stickers',
            'image_path' => 'stickers/owner-photo.png',
        ]);
        $this->enableIntegration([
            ['Code', 'Sticker image', 'Category', 'Hidden', 'Quantity', 'Sold', 'Remaining', 'Status'],
            ['PHOTO-KEEP', '', 'Stickers', '', '4', '1', '3', 'In stock'],
        ]);

        $this->assertTrue(app(StickerSheetSync::class)->pull());
        $this->assertSame('stickers/owner-photo.png', $existing->fresh()->image_path);
    }

    public function test_formula_urls_and_drive_open_and_uc_links_are_cleaned_and_non_https_is_rejected(): void
    {
        Setting::current();
        $this->enableIntegration([
            ['Code', 'Quantity', 'Sticker image', 'Status', 'Remaining', 'Sold'],
            ['FORMULA', '20', '=IMAGE("https://cdn.example/asset.webp")', 'In stock', '2', '18'],
            ['OPEN', '20', 'https://drive.google.com/open?id=OPEN_ID', 'In stock', '2', '18'],
            ['UC', '20', 'https://drive.google.com/uc?id=UC_ID&export=download', 'In stock', '2', '18'],
            ['HTTP', '20', 'http://cdn.example/no.png', 'In stock', '2', '18'],
            ['DATA', '20', 'data:image/png;base64,AAAA', 'In stock', '2', '18'],
        ]);

        $this->assertTrue(app(StickerSheetSync::class)->pull());
        $stickers = Product::query()->where('source', 'sheet')->get()->keyBy('sheet_code');
        $this->assertSame('https://cdn.example/asset.webp', $stickers['FORMULA']->image_url);
        $this->assertSame('https://drive.google.com/thumbnail?id=OPEN_ID&sz=w1000', $stickers['OPEN']->image_url);
        $this->assertSame('https://drive.google.com/thumbnail?id=UC_ID&sz=w1000', $stickers['UC']->image_url);
        $this->assertNull($stickers['HTTP']->image_url);
        $this->assertNull($stickers['DATA']->image_url);
    }

    public function test_missing_remaining_header_fails_without_changing_last_pulled_stock(): void
    {
        Setting::current();
        $existing = Product::factory()->create([
            'source' => 'sheet',
            'sheet_code' => 'KEEP-ME',
            'stock_quantity' => 6,
            'is_active' => true,
        ]);
        $this->enableIntegration([
            ['Code', 'Quantity', 'Sticker image'],
            ['NEW-CODE', '9', 'https://images.example/new.png'],
        ]);

        $this->assertFalse(app(StickerSheetSync::class)->pull());

        $this->assertSame(6, $existing->fresh()->stock_quantity);
        $this->assertSame('Could not find a header row containing the configured Code and Remaining columns in the first 15 rows.', Setting::current()->sheet_last_error);
        $this->assertDatabaseMissing('products', ['sheet_code' => 'NEW-CODE']);
    }

    public function test_push_requires_sold_and_remaining_headers(): void
    {
        Setting::current();
        $sticker = Product::factory()->create([
            'source' => 'sheet', 'sheet_code' => 'NEEDS-COLUMNS', 'stock_quantity' => 8, 'pending_sheet_delta' => 2,
        ]);
        $this->enableIntegration([['Code', 'Quantity', 'Remaining'], ['NEEDS-COLUMNS', '8', '8']]);

        $this->assertFalse(app(StickerSheetSync::class)->push());
        $this->assertSame(2, $sticker->fresh()->pending_sheet_delta);
        $this->assertSame('Sticker sheet is missing the configured Sold column.', Setting::current()->sheet_last_error);
        $this->assertNull($this->batchPayload);

        $this->enableIntegration([['Code', 'Quantity', 'Sold'], ['NEEDS-COLUMNS', '8', '0']]);
        $this->assertFalse(app(StickerSheetSync::class)->push());
        $this->assertSame(2, $sticker->fresh()->pending_sheet_delta);
        $this->assertSame('Could not find a header row containing the configured Code and Remaining columns in the first 15 rows.', Setting::current()->sheet_last_error);
        $this->assertNull($this->batchPayload);
    }

    public function test_read_range_uses_quoted_tab_name_and_scans_past_banner_rows(): void
    {
        Setting::current();
        $this->enableIntegration([
            ['Code', 'Sticker image', 'Category', 'Hidden', 'Quantity', 'Sold', 'Remaining', 'Status'],
            ['TAB-CODE', '', 'Stickers', '', '5', '1', '4', 'In stock'],
        ]);
        config(['sparkle.sticker_sheet.tab' => "My O'Brien & Art"]);

        $this->assertTrue(app(StickerSheetSync::class)->pull());
        $sticker = Product::query()->where('sheet_code', 'TAB-CODE')->firstOrFail();
        $this->assertSame(4, $sticker->stock_quantity);
        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            rawurldecode((string) parse_url($request->url(), PHP_URL_PATH)),
            "'My O''Brien & Art'!A1:Z2000",
        ));
    }

    public function test_sticker_status_uses_available_quantity_and_configured_threshold(): void
    {
        $out = Product::factory()->create(['source' => 'sheet', 'stock_quantity' => 5, 'pending_sheet_delta' => 5]);
        $low = Product::factory()->create(['source' => 'sheet', 'stock_quantity' => 9, 'pending_sheet_delta' => 4]);
        $available = Product::factory()->create(['source' => 'sheet', 'stock_quantity' => 10, 'pending_sheet_delta' => 0]);

        $this->assertSame(0, $out->availableQuantity());
        $this->assertSame('out_of_stock', $out->stockStatus(5));
        $this->assertSame(5, $low->availableQuantity());
        $this->assertSame('low_stock', $low->stockStatus(5));
        $this->assertSame('in_stock', $available->stockStatus(5));
    }

    public function test_blank_quantity_is_uncounted_and_remaining_falls_back_to_quantity_minus_sold(): void
    {
        Setting::current()->update(['sheet_last_synced_at' => now()]);
        $this->enableIntegration([
            ['Code', 'Sticker image', 'Category', 'Hidden', 'Quantity', 'Sold', 'Remaining', 'Status'],
            ['UNCOUNTED', '', 'Stickers', 'private', '', '0', '', 'In stock'],
            ['FALLBACK', '', 'Stickers', 'private', '8', '3', 'not calculated', 'Low stock'],
        ]);

        $this->assertTrue(app(StickerSheetSync::class)->pull());
        $uncounted = Product::query()->where('sheet_code', 'UNCOUNTED')->firstOrFail();
        $fallback = Product::query()->where('sheet_code', 'FALLBACK')->firstOrFail();
        $this->assertNull($uncounted->stock_quantity);
        $this->assertSame(0, $uncounted->availableQuantity());
        $this->assertSame('out_of_stock', $uncounted->stockStatus(5));
        $this->assertSame(5, $fallback->stock_quantity);

        $this->get(route('home'))->assertOk()->assertSee(__('Out of stock'))->assertSee('disabled', false);
        $this->post(route('cart.add', $uncounted), ['category' => 'stickers'])
            ->assertSessionHasErrors('cart');
        $this->assertSame([], session('cart', []));
    }

    public function test_order_records_pending_delta_rechecks_stock_and_survives_google_failure(): void
    {
        $this->enableIntegration([
            ['Code', 'Sticker image', 'Category', 'Unused', 'Quantity', 'Sold', 'Remaining', 'Status'],
            ['SHEET-ONE', '', 'Stickers', '', '2', '0', '2', 'In stock'],
        ], failSheetReads: true);
        Setting::current();
        $token = Str::random(80);
        Customer::factory()->create([
            'token_hash' => hash('sha256', $token),
            'name' => 'Sheet Buyer',
            'phone' => '201000000001',
            'location' => 'Cairo',
        ]);
        $sticker = Product::factory()->create([
            'name' => 'Sheet sticker',
            'category' => 'stickers',
            'source' => 'sheet',
            'sheet_code' => 'SHEET-ONE',
            'stock_quantity' => 2,
            'pending_sheet_delta' => 0,
            'is_active' => true,
        ]);

        $response = $this->withCookie('sparkle_customer', $token)
            ->withSession(['cart' => [$sticker->id => 1]])
            ->post(route('orders.store'));

        $response->assertRedirect();
        $order = Order::query()->firstOrFail();
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'product_code' => 'SHEET-ONE']);
        $this->assertSame(1, $sticker->fresh()->pending_sheet_delta);
        $this->assertSame(1, $sticker->fresh()->availableQuantity());
        $this->assertNotNull(Setting::current()->sheet_last_error);

        $this->withCookie('sparkle_customer', $token)
            ->withSession(['cart' => [$sticker->id => 2]])
            ->post(route('orders.store'))
            ->assertSessionHasErrors('cart');
        $this->withSession(['cart' => [$sticker->id => 1]])
            ->post(route('cart.update', $sticker), ['quantity' => 2])
            ->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_push_finds_reordered_rows_writes_only_sold_and_clamps_to_quantity(): void
    {
        Setting::current();
        $first = Product::factory()->create([
            'source' => 'sheet', 'sheet_code' => 'CODE-A', 'stock_quantity' => 10, 'pending_sheet_delta' => 4,
        ]);
        $second = Product::factory()->create([
            'source' => 'sheet', 'sheet_code' => 'CODE-B', 'stock_quantity' => 2, 'pending_sheet_delta' => 9,
        ]);
        $this->enableIntegration([
            ['Code', 'Sticker image', 'Category', 'Unused', 'Quantity', 'Sold', 'Remaining', 'Status'],
            ['CODE-B', '', 'Sets', '', '2', '0', '2', 'In stock'],
            ['CODE-A', '', 'Stickers', '', '10', '0', '10', 'Low in stock'],
        ]);

        $this->assertFalse(app(StickerSheetSync::class)->push());

        $this->assertSame([
            'valueInputOption' => 'RAW',
            'data' => [
                ['range' => "'Inventory'!F5", 'values' => [['4']]],
                ['range' => "'Inventory'!F4", 'values' => [['2']]],
            ],
        ], $this->batchPayload);
        $this->assertSame(['F5', 'F4'], array_map(
            static fn (array $entry): string => substr($entry['range'], strrpos($entry['range'], '!') + 1),
            $this->batchPayload['data'],
        ));
        $this->assertSame('Sticker sales were capped by the sheet Quantity values.', Setting::current()->sheet_last_error);
        $this->assertSame(6, $first->fresh()->stock_quantity);
        $this->assertSame(0, $first->fresh()->pending_sheet_delta);
        $this->assertSame(0, $second->fresh()->stock_quantity);
        $this->assertSame(7, $second->fresh()->pending_sheet_delta);
    }

    public function test_push_keeps_delta_and_records_code_when_sticker_is_missing_from_sheet(): void
    {
        Setting::current();
        $sticker = Product::factory()->create([
            'source' => 'sheet', 'sheet_code' => 'MISSING-CODE', 'stock_quantity' => 8, 'pending_sheet_delta' => 3,
        ]);
        $this->enableIntegration([['Code', 'Quantity', 'Sticker image', 'Status', 'Sold', 'Remaining'], ['OTHER-CODE', '4', '', 'In stock', '0', '4']]);
        Log::spy();

        $this->assertFalse(app(StickerSheetSync::class)->push());

        $this->assertSame(3, $sticker->fresh()->pending_sheet_delta);
        $this->assertSame('Some sticker codes were not found in the Google Sheet.', Setting::current()->sheet_last_error);
        Log::shouldHaveReceived('warning')->with('Sticker code missing during sheet push.', ['code' => 'MISSING-CODE'])->once();
        $this->assertNull($this->batchPayload);
    }

    public function test_out_of_stock_sticker_has_disabled_button(): void
    {
        config(['sparkle.sticker_sheet.id' => 'test-sheet-id']);
        Setting::current()->update(['sheet_last_synced_at' => now()]);
        Product::factory()->create([
            'name' => 'Sold out sticker',
            'category' => 'stickers',
            'source' => 'sheet',
            'sheet_code' => 'SOLD',
            'stock_quantity' => 0,
            'pending_sheet_delta' => 0,
            'is_active' => true,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(__('Out of stock'))
            ->assertSee('disabled', false)
            ->assertDontSee(__('Add'));
    }

    public function test_sheet_stickers_are_read_only_and_manual_sticker_add_is_refused(): void
    {
        config(['sparkle.sticker_sheet.id' => 'test-sheet-id']);
        $owner = Owner::factory()->create();
        $sheetSticker = Product::factory()->create([
            'name' => 'Managed sticker', 'category' => 'stickers', 'source' => 'sheet', 'sheet_code' => 'MANAGED',
        ]);
        $manualSticker = Product::factory()->create(['name' => 'Old manual sticker', 'category' => 'stickers']);
        $this->actingAs($owner, 'owner');

        $this->get(route('owner.dashboard'))
            ->assertOk()
            ->assertSee(__('Managed in Google Sheets'))
            ->assertSee(__('Hidden while Google Sheets is connected.'))
            ->assertDontSee(route('owner.products.update', $sheetSticker).'"', false);
        $this->put(route('owner.products.update', $sheetSticker), [
            'name' => 'Changed', 'price' => '5.00', 'category' => 'sets',
        ])->assertForbidden();
        $this->delete(route('owner.products.destroy', $sheetSticker))->assertForbidden();
        $this->put(route('owner.products.update', $manualSticker), [
            'name' => 'Changed', 'price' => '5.00', 'category' => 'stickers',
        ])->assertForbidden();
        $this->delete(route('owner.products.destroy', $manualSticker))->assertForbidden();
        $this->post(route('owner.products.store'), [
            'name' => 'Manual sticker', 'price' => '5.00', 'category' => 'stickers',
        ])->assertSessionHasErrors('category');
    }

    public function test_settings_and_sync_now_require_owner_and_refresh_sheet_products(): void
    {
        $this->enableIntegration([
            ['Quantity', 'Code', 'Sticker image', 'Status', 'Sold', 'Remaining'],
            ['7', 'SYNC-CODE', 'https://images.example/sync.png', 'Low in stock', '0', '7'],
        ]);
        Setting::current();

        $this->get(route('owner.settings'))->assertRedirect(route('owner.login'));
        $this->post(route('owner.settings.sync'))->assertRedirect(route('owner.login'));

        $owner = Owner::factory()->create();
        $this->actingAs($owner, 'owner');
        $this->put(route('owner.settings.update'), [
            'owner_whatsapp' => '+441234567890',
            'currency' => 'GBP',
            'sticker_price' => '17.50',
            'low_stock_threshold' => 3,
        ])->assertRedirect();
        $this->assertSame('17.50', Setting::current()->sticker_price);
        $this->assertSame(3, Setting::current()->low_stock_threshold);

        $this->post(route('owner.settings.sync'))->assertRedirect();
        $sticker = Product::query()->where('sheet_code', 'SYNC-CODE')->firstOrFail();
        $this->assertSame('17.50', $sticker->price);
        $this->assertSame(7, $sticker->stock_quantity);
        $this->get(route('owner.settings'))->assertOk()->assertSee(__('Integration'))->assertSee(__('Sync now'));
    }

    public function test_disabled_integration_preserves_manual_sticker_flow(): void
    {
        config(['sparkle.sticker_sheet.id' => '']);
        Setting::current();
        $token = Str::random(80);
        Customer::factory()->create([
            'token_hash' => hash('sha256', $token), 'name' => 'Manual buyer',
            'phone' => '201000000003', 'location' => 'Giza',
        ]);
        $manual = Product::factory()->create([
            'name' => 'Manual stock sticker', 'category' => 'stickers', 'stock_quantity' => null,
        ]);

        $this->get(route('home'))->assertOk()->assertSee('Manual stock sticker')->assertSee(__('Add'));
        $this->withCookie('sparkle_customer', $token)
            ->withSession(['cart' => [$manual->id => 1]])
            ->post(route('orders.store'))
            ->assertRedirect();
        $this->assertSame(0, $manual->fresh()->pending_sheet_delta);
        $this->assertDatabaseCount('orders', 1);
        Http::assertNothingSent();
    }

    public function test_error_logs_never_include_private_key_or_access_token(): void
    {
        Setting::current();
        $this->enableIntegration([], failSheetReads: true);
        Log::spy();

        $this->assertFalse(app(StickerSheetSync::class)->pull());

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context): bool {
            $logText = $message.json_encode($context);

            return ! str_contains($logText, $this->privateKey)
                && ! str_contains($logText, 'sheet-test-access-token')
                && $context['reason'] === 'Google Sheets API request failed.';
        });
        $this->assertSame('Google Sheets API request failed.', Setting::current()->sheet_last_error);
    }

    /** @param array<int, array<int, string>> $rows */
    private function enableIntegration(array $rows, bool $failSheetReads = false): void
    {
        config([
            'sparkle.sticker_sheet.id' => 'throwaway-sheet-id',
            'sparkle.sticker_sheet.tab' => 'Inventory',
        ]);
        $this->sheetRows = array_merge([['Sparkle inventory'], ['Instructions: update the rows below']], $rows);
        $this->failSheetReads = $failSheetReads;
        $this->batchPayload = null;

        Http::fake(function (ClientRequest $request) {
            if ($request->url() === 'https://oauth.example.invalid/token') {
                $this->jwtAssertion = $request->data()['assertion'] ?? null;

                return Http::response(['access_token' => 'sheet-test-access-token', 'expires_in' => 3600]);
            }
            if (str_ends_with($request->url(), '/values:batchUpdate')) {
                $this->batchPayload = $request->data();

                return Http::response(['totalUpdatedCells' => count($this->batchPayload['data'] ?? [])]);
            }
            if (str_contains($request->url(), '/values/')) {
                if ($this->failSheetReads) {
                    return Http::response([
                        'error' => 'private details '.$this->privateKey.' sheet-test-access-token',
                    ], 503);
                }

                return Http::response(['values' => $this->sheetRows]);
            }

            return Http::response([], 404);
        });
    }

    private function decodeBase64Url(string $value): string
    {
        $padded = strtr($value, '-_', '+/');

        return base64_decode($padded.str_repeat('=', (4 - strlen($padded) % 4) % 4));
    }

}
