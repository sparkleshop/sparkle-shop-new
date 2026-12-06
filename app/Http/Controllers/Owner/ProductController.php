<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        if (config('sparkle.sticker_sheet.id') !== '' && $request->input('category') === 'stickers') {
            return back()->withErrors(['category' => __('Stickers are managed in Google Sheets while the integration is enabled.')])->withInput();
        }

        $data = $this->validated($request, true);
        $data['image'] = $request->file('image')->store('products', 'public');
        Product::query()->create($data);

        return back()->with('success', __('Product added.'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_if($product->source === 'sheet' || (config('sparkle.sticker_sheet.id') !== '' && $product->category === 'stickers'), 403);

        $data = $this->validated($request, false);
        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $data['image'] = $request->file('image')->store('products', 'public');
        }
        $product->update($data);

        return back()->with('success', __('Product updated.'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        abort_if($product->source === 'sheet' || (config('sparkle.sticker_sheet.id') !== '' && $product->category === 'stickers'), 403);

        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }
        $product->delete();

        return back()->with('success', __('Product deleted.'));
    }

    public function uploadStickerPhoto(Request $request, Product $product): RedirectResponse
    {
        $this->ensureSheetSticker($product);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072']]);

        $newPath = $request->file('photo')->store('stickers', 'public');
        $oldPath = $product->image_path;
        $product->image_path = $newPath;
        $product->save();
        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return back()->with('success', __('Sticker photo saved.'));
    }

    public function removeStickerPhoto(Product $product): RedirectResponse
    {
        $this->ensureSheetSticker($product);
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
            $product->image_path = null;
            $product->save();
        }

        return back()->with('success', __('Sticker photo removed.'));
    }

    public function bulkStickerPhotos(Request $request): JsonResponse
    {
        $request->validate(['photos' => ['required', 'array', 'min:1', 'max:10']]);

        $products = Product::query()->where('source', 'sheet')->where('category', 'stickers')->get();
        $byCode = [];
        foreach ($products as $product) {
            $byCode[$this->normalizedCode((string) $product->sheet_code)] ??= $product;
        }

        $matched = [];
        $unmatched = [];
        $failed = [];
        foreach ($request->file('photos', []) as $file) {
            if (! $file) {
                continue;
            }
            $validation = Validator::make(['photo' => $file], [
                'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            ]);
            if ($validation->fails()) {
                $failed[] = ['file' => $file->getClientOriginalName(), 'reason' => $validation->errors()->first('photo')];

                continue;
            }

            $fileCode = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $product = $byCode[$this->normalizedCode($fileCode)] ?? null;
            if (! $product) {
                $unmatched[] = $file->getClientOriginalName();

                continue;
            }

            $oldPath = $product->image_path;
            $product->image_path = $file->store('stickers', 'public');
            $product->save();
            if ($oldPath) {
                Storage::disk('public')->delete($oldPath);
            }
            $matched[] = ['file' => $file->getClientOriginalName(), 'code' => $product->sheet_code];
        }

        return response()->json(['matched' => $matched, 'unmatched' => $unmatched, 'failed' => $failed]);
    }

    public function stickerPhotoReport(): JsonResponse
    {
        $missing = Product::query()
            ->where('source', 'sheet')
            ->where('category', 'stickers')
            ->where('is_active', true)
            ->whereNull('image_path')
            ->orderBy('sheet_code')
            ->pluck('sheet_code')
            ->values();

        return response()->json(['missing_photos' => $missing]);
    }

    private function ensureSheetSticker(Product $product): void
    {
        abort_unless($product->source === 'sheet' && $product->category === 'stickers', 404);
    }

    private function normalizedCode(string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', Str::upper($code)) ?? '';
    }

    private function validated(Request $request, bool $imageRequired): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:120'], 'price' => ['required', 'numeric', 'min:0', 'max:99999999.99'], 'category' => ['required', 'in:stickers,keyboards,sets'], 'image' => [$imageRequired ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072']]);
    }
}
