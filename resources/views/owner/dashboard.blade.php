@extends('layouts.owner')
@section('title', __('Dashboard'))
@section('content')
    <div class="mb-8">
        <p class="eyebrow">{{ __('Your shop at a glance') }}</p>
        <h1 class="mt-2 text-3xl font-bold">{{ __('Pending orders') }}</h1>
    </div>
    @forelse($orders as $order)
        <article class="glass-card mb-5 p-5 sm:p-6">
            <div class="flex flex-wrap justify-between gap-3">
                <div>
                    <p class="text-sm text-slate-100">{{ $order->created_at->format('M j, Y · H:i') }}</p>
                    <h2 class="mt-1 text-xl font-bold">
                        {{ $order->customer_name }}
                        <span class="text-sm font-normal text-slate-100">· {{ __('Order #:id', ['id' => $order->public_id]) }}</span>
                    </h2>
                </div>
                <strong>{{ \App\Support\PriceFormatter::format($order->total, $order->currency) }}</strong>
            </div>
            <div class="mt-4 grid gap-2 text-sm text-slate-100 sm:grid-cols-3">
                <a class="underline" href="tel:+{{ $order->customer_phone }}">{{ $order->customer_phone }}</a>
                <a class="underline" href="https://wa.me/{{ preg_replace('/\D+/', '', $order->customer_phone) }}" target="_blank" rel="noopener">{{ __('WhatsApp customer') }}</a>
                <span>{{ $order->customer_location }}</span>
            </div>
            <ul class="my-4 grid gap-1 border-y border-white/15 py-4 text-sm">
                @foreach($order->items as $item)
                    <li>{{ $item->quantity }} × {{ $item->product_name }}@if($item->product_code) · {{ __('Code: :code', ['code' => $item->product_code]) }}@endif — {{ \App\Support\PriceFormatter::format($item->unit_price, $item->currency) }}</li>
                @endforeach
            </ul>
            <form action="{{ route('owner.orders.done', $order) }}" method="POST">
                @csrf
                <button class="button-primary" type="submit">{{ __('Mark done') }}</button>
            </form>
        </article>
    @empty
        <p class="glass-card p-7 text-slate-100">{{ __('No pending orders right now.') }}</p>
    @endforelse
    <section class="mt-12">
        <div class="mb-5">
            <p class="eyebrow">{{ __('Curate the collection') }}</p>
            <h2 class="text-2xl font-bold">{{ __('Products') }}</h2>
        </div>
        <form action="{{ route('owner.products.store') }}" method="POST" enctype="multipart/form-data" class="glass-card mb-6 grid gap-4 p-5 sm:grid-cols-2">
            @csrf
            <h3 class="text-lg font-semibold sm:col-span-2">{{ __('Add a product') }}</h3>
            <label>
                {{ __('Product name') }}
                <input class="field" name="name" required maxlength="120">
            </label>
            <label>
                {{ __('Price') }}
                <input class="field" name="price" type="number" min="0" step="0.01" required>
            </label>
            <label>
                {{ __('Category') }}
                <select class="field" name="category">
                    <option value="stickers">{{ __('Stickers') }}</option>
                    <option value="keyboards">{{ __('Keyboards') }}</option>
                    <option value="sets">{{ __('Sets') }}</option>
                </select>
            </label>
            <label>
                {{ __('Photo') }}
                <input class="field" type="file" name="image" accept=".jpg,.jpeg,.png,.webp" required>
            </label>
            <button class="button-primary sm:col-span-2 sm:w-fit" type="submit">{{ __('Add product') }}</button>
        </form>
        <div class="grid gap-4">
            @php($sheetIntegration = config('sparkle.sticker_sheet.id') !== '')
            @foreach(\App\Models\Product::query()->orderBy('name')->get() as $product)
                <article class="glass-card grid gap-5 p-5 lg:grid-cols-[1fr_2fr]">
                    <div class="flex items-center gap-4">
                        <div class="product-art h-20 w-20 shrink-0 rounded-2xl">
                            @if($product->image_path)
                                <img src="{{ asset('storage/'.$product->image_path) }}" alt="{{ $product->name }}" class="h-full w-full rounded-2xl object-cover">
                            @elseif($product->image_url)
                                <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="h-full w-full rounded-2xl object-cover">
                            @elseif($product->image)
                                <img src="{{ asset('storage/'.$product->image) }}" alt="{{ $product->name }}" class="h-full w-full rounded-2xl object-cover">
                            @else
                                <span class="placeholder-sparkle">✦</span>
                            @endif
                        </div>
                        <div>
                            <h3 class="font-bold">{{ $product->name }}</h3>
                            <p class="text-sm text-slate-100">{{ \App\Support\PriceFormatter::format($product->price) }} · {{ __(ucfirst($product->category)) }}</p>
                        </div>
                    </div>
                    @if($product->source === 'sheet')
                        <div class="grid gap-3 self-center">
                            <p class="font-semibold text-violet-200">{{ __('Managed in Google Sheets') }}</p>
                            @if($product->image_path)
                                <p class="text-sm text-slate-100">{{ __('Photo added') }}</p>
                            @else
                                <p class="text-sm text-slate-100">{{ __('No website photo') }}</p>
                            @endif
                            <form action="{{ route('owner.products.photo.upload', $product) }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                                @csrf
                                <label class="button-secondary cursor-pointer">
                                    {{ $product->image_path ? __('Replace') : __('Upload photo') }}
                                    <input class="sr-only" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp" required onchange="this.form.submit()">
                                </label>
                            </form>
                            @if($product->image_path)
                                <form action="{{ route('owner.products.photo.remove', $product) }}" method="POST">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-sm text-rose-100 underline" type="submit">{{ __('Remove photo') }}</button>
                                </form>
                            @endif
                        </div>
                    @elseif($sheetIntegration && $product->category === 'stickers')
                        <p class="self-center font-semibold text-slate-100">{{ __('Hidden while Google Sheets is connected.') }}</p>
                    @else
                    <div class="flex flex-col gap-3">
                        <form action="{{ route('owner.products.update', $product) }}" method="POST" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-2">
                            @csrf
                            @method('PUT')
                            <label>
                                {{ __('Product name') }}
                                <input class="field" name="name" required value="{{ $product->name }}">
                            </label>
                            <label>
                                {{ __('Price') }}
                                <input class="field" name="price" type="number" min="0" step="0.01" required value="{{ $product->price }}">
                            </label>
                            <label>
                                {{ __('Category') }}
                                <select class="field" name="category">
                                    @foreach(['stickers','keyboards','sets'] as $category)
                                        <option value="{{ $category }}" @selected($product->category === $category)>{{ __(ucfirst($category)) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>
                                {{ __('Replace photo') }}
                                <input class="field" type="file" name="image" accept=".jpg,.jpeg,.png,.webp">
                            </label>
                            <button class="button-secondary sm:col-span-2 sm:w-fit">{{ __('Save product') }}</button>
                        </form>
                        <form action="{{ route('owner.products.destroy', $product) }}" method="POST" onsubmit="return confirm('{{ __('Delete this product?') }}')">
                            @csrf
                            @method('DELETE')
                            <button class="text-sm text-rose-100 underline">{{ __('Delete product') }}</button>
                        </form>
                    </div>
                    @endif
                </article>
            @endforeach
        </div>
        @if($sheetIntegration)
            <section class="glass-card mt-5 p-5">
                <h3 class="text-lg font-semibold">{{ __('Bulk upload sticker photos') }}</h3>
                <p class="mt-2 text-sm text-slate-100">{{ __('Each file name must match a sticker code, such as ST-056.png.') }}</p>
                <form id="bulk-sticker-photo-form" class="mt-4 grid gap-3 sm:grid-cols-[1fr_auto]" enctype="multipart/form-data">
                    <input id="bulk-sticker-photo-files" class="field" type="file" accept=".jpg,.jpeg,.png,.webp" multiple>
                    <button class="button-primary" type="submit">{{ __('Upload photos') }}</button>
                </form>
                <p id="bulk-sticker-photo-progress" class="mt-3 text-sm text-slate-100" role="status" aria-live="polite"></p>
                <div id="bulk-sticker-photo-report" class="mt-3 grid gap-2 text-sm text-slate-100" aria-live="polite"></div>
            </section>
            <script>
                (() => {
                    const form = document.getElementById('bulk-sticker-photo-form');
                    const input = document.getElementById('bulk-sticker-photo-files');
                    const progress = document.getElementById('bulk-sticker-photo-progress');
                    const report = document.getElementById('bulk-sticker-photo-report');
                    const csrf = @json(csrf_token());
                    const labels = {
                        selectFiles: @json(__('Choose photo files first.')),
                        uploading: @json(__('Uploading batch :current of :total…')),
                        matched: @json(__('Matched')),
                        unmatched: @json(__('Files without a matching sticker')),
                        missing: @json(__('Stickers still without a photo')),
                        failed: @json(__('Files that failed')),
                        requestFailed: @json(__('This batch failed to upload.')),
                        reportFailed: @json(__('Could not refresh the missing photo report.')),
                        complete: @json(__('Photo upload finished.'))
                    };
                    const fill = (text, values) => Object.entries(values).reduce((result, [key, value]) => result.replace(`:${key}`, value), text);

                    form.addEventListener('submit', async (event) => {
                        event.preventDefault();
                        const files = Array.from(input.files || []);
                        if (!files.length) {
                            progress.textContent = labels.selectFiles;
                            return;
                        }
                        const batches = [];
                        for (let index = 0; index < files.length; index += 10) {
                            batches.push(files.slice(index, index + 10));
                        }
                        const summary = { matched: [], unmatched: [], failed: [] };
                        for (const [index, batch] of batches.entries()) {
                            progress.textContent = fill(labels.uploading, { current: index + 1, total: batches.length });
                            const data = new FormData();
                            data.append('_token', csrf);
                            batch.forEach((file) => data.append('photos[]', file));
                            try {
                                const response = await fetch(@json(route('owner.products.photos.bulk')), {
                                    method: 'POST',
                                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                                    body: data
                                });
                                const result = await response.json();
                                if (!response.ok) {
                                    batch.forEach((file) => summary.failed.push({ file: file.name, reason: labels.requestFailed }));
                                    continue;
                                }
                                summary.matched.push(...(result.matched || []));
                                summary.unmatched.push(...(result.unmatched || []));
                                summary.failed.push(...(result.failed || []));
                            } catch (error) {
                                batch.forEach((file) => summary.failed.push({ file: file.name, reason: labels.requestFailed }));
                            }
                        }
                        let missing = [];
                        try {
                            const response = await fetch(@json(route('owner.products.photos.report')), { headers: { 'Accept': 'application/json' } });
                            if (response.ok) {
                                missing = (await response.json()).missing_photos || [];
                            } else {
                                summary.failed.push({ file: '', reason: labels.reportFailed });
                            }
                        } catch (error) {
                            summary.failed.push({ file: '', reason: labels.reportFailed });
                        }
                        const list = (items, format) => items.length
                            ? `<ul class="mt-1 list-disc pl-5">${items.map((item) => `<li>${format(item)}</li>`).join('')}</ul>`
                            : `<p class="mt-1">—</p>`;
                        const escape = (value) => String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]));
                        report.innerHTML = `
                            <div><strong>${labels.matched} (${summary.matched.length})</strong>${list(summary.matched, (item) => `${escape(item.file)} → ${escape(item.code)}`)}</div>
                            <div><strong>${labels.unmatched} (${summary.unmatched.length})</strong>${list(summary.unmatched, escape)}</div>
                            <div><strong>${labels.missing} (${missing.length})</strong>${list(missing, escape)}</div>
                            <div><strong>${labels.failed} (${summary.failed.length})</strong>${list(summary.failed, (item) => `${escape(item.file)} ${escape(item.reason)}`)}</div>`;
                        progress.textContent = labels.complete;
                        input.value = '';
                    });
                })();
            </script>
        @endif
    </section>
@endsection
