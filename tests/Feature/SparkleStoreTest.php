<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Product;
use App\Models\Setting;
use App\Support\OrderWhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SparkleStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_and_cart_render_products_and_total(): void
    {
        Setting::current();
        $product = Product::factory()->create([
            'name' => 'Star stickers',
            'price' => '12.50',
            'category' => 'stickers',
        ]);
        $this->post(route('cart.add', $product))->assertRedirect();

        $this->get(route('home'))->assertOk()->assertSee('Star stickers');
        $this->get(route('cart'))->assertOk()->assertSee('12.50 EGP');
    }

    public function test_home_defaults_to_stickers_and_only_renders_sticker_products(): void
    {
        Setting::current();
        Product::factory()->create(['name' => 'Sticker-only product', 'category' => 'stickers']);
        Product::factory()->create(['name' => 'Keyboard-only product', 'category' => 'keyboards']);
        Product::factory()->create(['name' => 'Set-only product', 'category' => 'sets']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Sticker-only product')
            ->assertDontSee('Keyboard-only product')
            ->assertDontSee('Set-only product');
    }

    public function test_home_category_query_renders_only_keyboards(): void
    {
        Setting::current();
        Product::factory()->create(['name' => 'Sticker-only product', 'category' => 'stickers']);
        Product::factory()->create(['name' => 'Keyboard-only product', 'category' => 'keyboards']);
        Product::factory()->create(['name' => 'Set-only product', 'category' => 'sets']);

        $this->get(route('home', ['category' => 'keyboards']))
            ->assertOk()
            ->assertSee('Keyboard-only product')
            ->assertDontSee('Sticker-only product')
            ->assertDontSee('Set-only product');
    }

    public function test_invalid_home_category_falls_back_to_stickers(): void
    {
        Setting::current();
        Product::factory()->create(['name' => 'Sticker-only product', 'category' => 'stickers']);
        Product::factory()->create(['name' => 'Keyboard-only product', 'category' => 'keyboards']);

        $this->get(route('home', ['category' => 'unknown']))
            ->assertOk()
            ->assertSee('Sticker-only product')
            ->assertDontSee('Keyboard-only product');
    }

    public function test_home_marks_the_selected_category_link_as_current(): void
    {
        Setting::current();

        $this->get(route('home', ['category' => 'sets']))
            ->assertOk()
            ->assertSee('aria-current="page"', false)
            ->assertSee('category-pill bg-violet-700 border-violet-300 shadow-lg', false);
    }

    public function test_adding_a_product_returns_to_the_selected_category(): void
    {
        $product = Product::factory()->create(['category' => 'keyboards']);

        $this->post(route('cart.add', $product), ['category' => 'keyboards'])
            ->assertRedirect(route('home', ['category' => 'keyboards']));

        $this->assertSame([$product->id => 1], session('cart'));
    }

    public function test_order_snapshots_items_and_protects_customer_confirmation(): void
    {
        Setting::current();
        $token = 'customer-secret-token';
        $customer = Customer::factory()->create(['token_hash' => hash('sha256', $token)]);
        $product = Product::factory()->create(['name' => 'Moon set', 'price' => '18.00']);
        $this->withCookie('sparkle_customer', $token)->withSession(['cart' => [$product->id => 2]]);

        $response = $this->post(route('orders.store'));
        $order = Order::query()->firstOrFail();
        $response->assertRedirect(route('orders.confirmation', $order->public_id));
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'product_name' => 'Moon set', 'unit_price' => '18.00', 'quantity' => 2]);
        $product->update(['name' => 'Changed', 'price' => '99.00']);
        $this->assertSame('18.00', $order->items()->firstOrFail()->unit_price);
        $this->get(route('orders.confirmation', $order->public_id))->assertOk();
        $this->withCookie('sparkle_customer', 'another-customer-token')->get(route('orders.confirmation', $order->public_id))->assertNotFound();
    }

    public function test_customer_profile_is_required_before_order_placement(): void
    {
        $token = Str::random(80);
        Customer::factory()->create([
            'token_hash' => hash('sha256', $token),
            'name' => null,
            'phone' => null,
            'location' => null,
        ]);
        $product = Product::factory()->create();
        $this->withCookie('sparkle_customer', $token)
            ->withSession(['cart' => [$product->id => 1]])
            ->post(route('orders.store'))
            ->assertRedirect(route('profile'));

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_profile_history_only_shows_the_current_customers_orders(): void
    {
        $firstToken = Str::random(80);
        $secondToken = Str::random(80);
        $firstCustomer = Customer::factory()->create([
            'token_hash' => hash('sha256', $firstToken),
            'name' => 'First Customer',
        ]);
        $secondCustomer = Customer::factory()->create([
            'token_hash' => hash('sha256', $secondToken),
            'name' => 'Second Customer',
        ]);
        $firstOrder = Order::factory()->create([
            'customer_id' => $firstCustomer->id,
            'customer_name' => 'First Customer',
        ]);
        $secondOrder = Order::factory()->create([
            'customer_id' => $secondCustomer->id,
            'customer_name' => 'Second Customer',
        ]);

        $this->withCookie('sparkle_customer', $firstToken)
            ->get(route('profile'))
            ->assertOk()
            ->assertSee($firstOrder->public_id)
            ->assertSee('First Customer')
            ->assertDontSee($secondOrder->public_id)
            ->assertDontSee('Second Customer');

        $this->withCookie('sparkle_customer', $secondToken)
            ->get(route('orders.confirmation', $firstOrder->public_id))
            ->assertNotFound();
    }

    public function test_owner_login_rejects_wrong_password_and_throttles_after_five_attempts(): void
    {
        $owner = Owner::factory()->create();
        $wrongPassword = Str::random(40);

        $this->post(route('owner.login.submit'), [
            'email' => $owner->email,
            'password' => $wrongPassword,
        ])->assertSessionHasErrors('email');

        for ($attempt = 2; $attempt <= 5; $attempt++) {
            $this->post(route('owner.login.submit'), [
                'email' => $owner->email,
                'password' => $wrongPassword,
            ])->assertRedirect();
        }

        $this->post(route('owner.login.submit'), [
            'email' => $owner->email,
            'password' => $wrongPassword,
        ])->assertTooManyRequests();
    }

    public function test_owner_product_can_be_added_with_valid_image_and_rejects_invalid_files(): void
    {
        Storage::fake('public');
        $owner = Owner::factory()->create();
        $this->actingAs($owner, 'owner');

        $this->post(route('owner.products.store'), [
            'name' => 'Photo stickers',
            'price' => '15.00',
            'category' => 'stickers',
            'image' => $this->fakePng('photo.png'),
        ])->assertRedirect();

        $product = Product::query()->where('name', 'Photo stickers')->firstOrFail();
        $this->assertNotNull($product->image);
        Storage::disk('public')->assertExists($product->image);

        $invalidFiles = [
            UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            $this->fakePng('oversized.png')->size(3073),
            UploadedFile::fake()->create('wrong.gif', 20, 'image/gif'),
        ];

        foreach ($invalidFiles as $index => $file) {
            $this->post(route('owner.products.store'), [
                'name' => 'Invalid upload '.$index,
                'price' => '10.00',
                'category' => 'stickers',
                'image' => $file,
            ])->assertSessionHasErrors('image');
        }

        $this->assertDatabaseCount('products', 1);
    }

    public function test_product_edit_and_delete_preserve_order_item_snapshot(): void
    {
        $owner = Owner::factory()->create();
        $customer = Customer::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Original keycap',
            'price' => '25.00',
            'category' => 'keyboards',
        ]);
        $order = Order::factory()->create(['customer_id' => $customer->id]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $product->price,
            'quantity' => 2,
            'currency' => 'EGP',
        ]);
        $this->actingAs($owner, 'owner');

        $this->put(route('owner.products.update', $product), [
            'name' => 'Updated keycap',
            'price' => '30.00',
            'category' => 'sets',
        ])->assertRedirect();
        $product->refresh();
        $this->assertSame('Updated keycap', $product->name);

        $this->delete(route('owner.products.destroy', $product))->assertRedirect();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'product_id' => null,
            'product_name' => 'Original keycap',
            'unit_price' => '25.00',
            'quantity' => 2,
        ]);
    }

    public function test_settings_save_currency_whatsapp_and_logo_upload_and_removal(): void
    {
        Storage::fake('public');
        $owner = Owner::factory()->create();
        $this->actingAs($owner, 'owner');

        $this->put(route('owner.settings.update'), [
            'owner_whatsapp' => '+201000000000',
            'currency' => 'USD',
            'sticker_price' => '10.00',
            'low_stock_threshold' => 5,
            'logo' => $this->fakePng('sparkle.png'),
        ])->assertRedirect();

        $settings = Setting::query()->firstOrFail();
        $this->assertSame('+201000000000', $settings->owner_whatsapp);
        $this->assertSame('USD', $settings->currency);
        Storage::disk('public')->assertExists($settings->logo);

        $logo = $settings->logo;
        $this->put(route('owner.settings.update'), [
            'owner_whatsapp' => $settings->owner_whatsapp,
            'currency' => 'USD',
            'sticker_price' => '10.00',
            'low_stock_threshold' => 5,
            'remove_logo' => '1',
        ])->assertRedirect();

        $this->assertNull($settings->fresh()->logo);
        Storage::disk('public')->assertMissing($logo);
    }

    public function test_whatsapp_message_contains_order_and_customer_details_and_item_total_currency(): void
    {
        $customer = Customer::factory()->create();
        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'public_id' => '01JSPARKLEORDER000000000000',
            'customer_name' => 'Test Shopper',
            'customer_phone' => '201000000000',
            'customer_location' => 'Cairo',
            'total' => '45.00',
            'currency' => 'USD',
        ]);
        $order->items()->create([
            'product_name' => 'Moon sticker set',
            'product_code' => 'STICK-12',
            'unit_price' => '15.00',
            'quantity' => 3,
            'currency' => 'USD',
        ]);

        $message = app(OrderWhatsAppMessage::class)->build($order->load('items'));

        foreach (['01JSPARKLEORDER000000000000', 'Test Shopper', '201000000000', 'Cairo', 'Code: STICK-12', 'Moon sticker set × 3', '45.00 USD', '15.00 USD'] as $expected) {
            $this->assertStringContainsString($expected, $message);
        }
    }

    public function test_confirmation_hides_whatsapp_action_when_owner_number_is_missing(): void
    {
        $token = Str::random(80);
        $customer = Customer::factory()->create(['token_hash' => hash('sha256', $token)]);
        $order = Order::factory()->create(['customer_id' => $customer->id]);
        Setting::current()->update(['owner_whatsapp' => null]);

        $this->withCookie('sparkle_customer', $token)
            ->get(route('orders.confirmation', $order->public_id))
            ->assertOk()
            ->assertDontSee(__('Send order on WhatsApp'))
            ->assertSee(__('Your order has been received. We will be in touch soon.'));
    }

    public function test_owner_area_requires_owner_authentication_and_can_complete_orders(): void
    {
        $this->get(route('owner.dashboard'))->assertRedirect(route('owner.login'));
        $customerToken = 'unprivileged-customer-token';
        Customer::factory()->create(['token_hash' => hash('sha256', $customerToken)]);
        $this->withCookie('sparkle_customer', $customerToken)->get(route('owner.dashboard'))->assertRedirect(route('owner.login'));
        $owner = Owner::factory()->create();
        $customer = Customer::factory()->create();
        $order = Order::factory()->create(['customer_id' => $customer->id]);
        $this->actingAs($owner, 'owner')->get(route('owner.dashboard'))->assertOk();
        $this->post(route('owner.orders.done', $order))->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'done']);
    }

    private function fakePng(string $name): File
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/gWQAAAAASUVORK5CYII='),
        );
    }
}
