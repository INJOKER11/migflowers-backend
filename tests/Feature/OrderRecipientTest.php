<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderRecipientTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'customer_name' => 'Олена',
            'customer_email' => 'olena@example.test',
            'customer_phone' => '+380671111111',
            'delivery_method' => 'delivery',
            'delivery_address' => 'Одеса, вул. Тестова, 1',
            'delivery_date' => now()->toDateString(),
            'payment_method' => 'card',
            'items' => [['product_id' => 999999, 'quantity' => 1]],
        ], $overrides);
    }

    public function test_a_bouquet_for_someone_else_needs_their_name_and_phone(): void
    {
        $this->postJson('/api/orders', $this->payload(['for_self' => false]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['recipient_name', 'recipient_phone']);
    }

    public function test_a_bouquet_for_yourself_needs_no_recipient(): void
    {
        $this->postJson('/api/orders', $this->payload(['for_self' => true]))
            ->assertStatus(422)
            ->assertJsonMissingValidationErrors(['recipient_name', 'recipient_phone']);
    }

    public function test_an_older_storefront_that_does_not_ask_is_not_blocked(): void
    {
        $this->postJson('/api/orders', $this->payload())
            ->assertStatus(422)
            ->assertJsonMissingValidationErrors(['recipient_name', 'recipient_phone']);
    }

    public function test_pickup_never_asks_for_a_recipient(): void
    {
        $this->postJson('/api/orders', $this->payload(['delivery_method' => 'takeaway', 'for_self' => false]))
            ->assertStatus(422)
            ->assertJsonMissingValidationErrors(['recipient_name', 'recipient_phone']);
    }

    public function test_the_recipient_is_saved_apart_from_the_customer(): void
    {
        $this->mock(OrderNotificationService::class)->shouldReceive('notifyNewOrder');
        $product = Product::create([
            'name' => ['uk' => 'Букет', 'ru' => 'Букет'],
            'slug' => ['uk' => 'buket', 'ru' => 'buket'],
            'description' => ['uk' => '', 'ru' => ''],
            'price' => 700,
            'is_active' => true,
        ]);

        $district = District::create(['name' => ['uk' => 'Київський', 'ru' => 'Киевский'], 'price_for_delivery' => 200]);

        $this->postJson('/api/orders', $this->payload([
            'district_id' => $district->id,
            'for_self' => false,
            'recipient_name' => 'Марія',
            'recipient_phone' => '+380672222222',
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]))->assertCreated();

        $order = Order::latest('id')->first();
        $this->assertFalse($order->for_self);
        $this->assertSame('+380671111111', $order->customer_phone);
        $this->assertSame('+380672222222', $order->recipient_phone);
        $this->assertSame('Марія', $order->recipient_name);
    }

    private function order(array $attributes): Order
    {
        return Order::create(array_merge([
            'customer_name' => 'Олена',
            'customer_email' => 'olena@example.test',
            'customer_phone' => '+380671111111',
            'delivery_address' => 'Одеса, вул. Тестова, 1',
            'delivery_date' => now()->toDateString(),
            'delivery_method' => 'delivery',
            'status' => 'pending',
            'total_amount' => 1290,
            'payment_method' => 'card',
        ], $attributes));
    }

    public function test_telegram_message_separates_customer_and_recipient(): void
    {
        $message = app(OrderNotificationService::class)->buildMessage($this->order([
            'for_self' => false,
            'recipient_name' => 'Марія',
            'recipient_phone' => '+380672222222',
        ]));

        $customer = strpos($message, 'Замовник');
        $recipient = strpos($message, 'Отримувач — інша людина');

        $this->assertNotFalse($customer);
        $this->assertNotFalse($recipient);
        // Each phone sits in its own block.
        $this->assertGreaterThan($customer, strpos($message, '+380671111111'));
        $this->assertLessThan($recipient, strpos($message, '+380671111111'));
        $this->assertGreaterThan($recipient, strpos($message, '+380672222222'));
        $this->assertStringContainsString('Марія', $message);
    }

    public function test_telegram_message_says_when_the_bouquet_is_for_the_customer(): void
    {
        $message = app(OrderNotificationService::class)->buildMessage($this->order(['for_self' => true]));

        $this->assertStringContainsString('Отримувач:</b> сам замовник', $message);
    }
}
