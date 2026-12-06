<?php

namespace Tests\Feature;

use App\Models\Owner;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StickerPhotoManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_upload_replace_and_remove_a_sheet_sticker_photo(): void
    {
        Storage::fake('public');
        $sticker = $this->sticker('ST-056', ['image_url' => 'https://sheet.example/picture.png']);
        $owner = Owner::factory()->create();
        $this->actingAs($owner, 'owner');

        $this->post(route('owner.products.photo.upload', $sticker), ['photo' => $this->png('ST-056.png')])->assertRedirect();
        $firstPath = $sticker->fresh()->image_path;
        Storage::disk('public')->assertExists($firstPath);
        $this->assertSame('https://sheet.example/picture.png', $sticker->fresh()->image_url);

        $this->post(route('owner.products.photo.upload', $sticker), ['photo' => $this->png('replacement.png')])->assertRedirect();
        $secondPath = $sticker->fresh()->image_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        $this->delete(route('owner.products.photo.remove', $sticker))->assertRedirect();
        $this->assertNull($sticker->fresh()->image_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_customer_cannot_upload_or_remove_sheet_photos(): void
    {
        Storage::fake('public');
        $sticker = $this->sticker('PRIVATE');

        $this->post(route('owner.products.photo.upload', $sticker), ['photo' => $this->png('photo.png')])
            ->assertRedirect(route('owner.login'));
        $this->delete(route('owner.products.photo.remove', $sticker))->assertRedirect(route('owner.login'));
        $this->assertNull($sticker->fresh()->image_path);
    }

    public function test_bulk_upload_matches_normalized_code_names_and_reports_unmatched_and_invalid_files(): void
    {
        Storage::fake('public');
        $first = $this->sticker('ST-056');
        $second = $this->sticker('st_057');
        $third = $this->sticker('ABC-999');
        $owner = Owner::factory()->create();
        $this->actingAs($owner, 'owner');

        $response = $this->post(route('owner.products.photos.bulk'), [
            'photos' => [
                $this->png('ST-056.png'),
                $this->png('ST057.jpg'),
                $this->png('abc_999.webp'),
                $this->png('NO-MATCH.png'),
                UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
                $this->png('too-large.png')->size(3073),
            ],
        ])->assertOk();

        $response->assertJsonCount(3, 'matched')
            ->assertJsonPath('unmatched', ['NO-MATCH.png'])
            ->assertJsonCount(2, 'failed');
        foreach ([$first, $second, $third] as $sticker) {
            $this->assertNotNull($sticker->fresh()->image_path);
            Storage::disk('public')->assertExists($sticker->fresh()->image_path);
        }
        $this->get(route('owner.products.photos.report'))
            ->assertOk()
            ->assertExactJson(['missing_photos' => []]);
    }

    public function test_site_photo_takes_priority_over_sheet_url(): void
    {
        Storage::fake('public');
        config(['sparkle.sticker_sheet.id' => 'sheet-id']);
        Setting::current()->update(['sheet_last_synced_at' => now()]);
        $sticker = $this->sticker('PRIORITY', [
            'image_path' => 'stickers/site-photo.png',
            'image_url' => 'https://sheet.example/sheet-photo.png',
        ]);
        Storage::disk('public')->put($sticker->image_path, 'photo');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(asset('storage/stickers/site-photo.png'))
            ->assertDontSee('https://sheet.example/sheet-photo.png');
    }

    private function sticker(string $code, array $attributes = []): Product
    {
        return Product::factory()->create(array_merge([
            'name' => $code,
            'category' => 'stickers',
            'source' => 'sheet',
            'sheet_code' => $code,
            'is_active' => true,
        ], $attributes));
    }

    private function png(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/gWQAAAAASUVORK5CYII='),
        );
    }
}
