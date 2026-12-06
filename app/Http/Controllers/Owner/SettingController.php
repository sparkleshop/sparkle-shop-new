<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Setting;
use App\Support\StickerSheetSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('owner.settings', [
            'settings' => Setting::current(),
            'sheetIntegration' => config('sparkle.sticker_sheet.id') !== '',
            'stickerCount' => Product::query()->where('source', 'sheet')->where('is_active', true)->count(),
            'stickerMissingPhotoCount' => Product::query()->where('source', 'sheet')->where('is_active', true)->whereNull('image_path')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'owner_whatsapp' => ['nullable', 'string', 'max:24', 'regex:/^[0-9+() .-]*$/'],
            'currency' => ['required', 'in:EGP,USD,EUR,SAR,AED,GBP'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'sticker_price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:4294967295'],
        ]);
        $settings = Setting::current();
        if ($request->boolean('remove_logo') && $settings->logo) {
            Storage::disk('public')->delete($settings->logo);
            $data['logo'] = null;
        }
        if ($request->hasFile('logo')) {
            if ($settings->logo) {
                Storage::disk('public')->delete($settings->logo);
            }
            $data['logo'] = $request->file('logo')->store('logos', 'public');
        }
        unset($data['remove_logo']);
        $settings->update($data);

        return back()->with('success', __('Settings saved.'));
    }

    public function syncNow(StickerSheetSync $sync): RedirectResponse
    {
        if (! $sync->isEnabled()) {
            return back()->with('success', __('Google Sheets integration is off.'));
        }

        if (! $sync->sync()) {
            return back()->withErrors(['sync' => Setting::current()->sheet_last_error ?: __('Google Sheet sync did not complete.')]);
        }

        return back()->with('success', __('Google Sheet sync completed.'));
    }
}
