<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Support\OrderBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Modules\Book\Models\Book;
use Tests\TestCase;

/**
 * The shop invoice lists every book of the order on its own line, and its money always adds up to what
 * the order charged; the amount is also written out correctly in words.
 */
class OrderInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Invoice Admin', 'email' => 'inv-admin@example.test', 'phone' => '01710000055',
            'password' => Hash::make('test-password'), 'role' => 'admin', 'reg_type' => 'admin',
            'reg_status' => 'approved', 'is_active' => true,
        ]);
    }

    private function book(string $title, float $price, ?float $hard = null, ?float $hardSale = null): Book
    {
        return Book::forceCreate(['title' => $title, 'slug' => 'b-' . uniqid(), 'price' => $price, 'hardcover_price' => $hard, 'hardcover_discount_price' => $hardSale, 'is_active' => true]);
    }

    private function order(array $over): Order
    {
        return Order::create(array_merge([
            'customer_name' => 'Test Customer', 'customer_phone' => '01856950141', 'customer_address' => 'Nadir',
            'district' => 'dhaka', 'quantity' => 1, 'unit_price' => 0, 'shipping_cost' => 60, 'discount_amount' => 0,
            'total_amount' => 0, 'payment_method' => 'cod', 'payment_status' => 'pending', 'status' => 'pending',
        ], $over));
    }

    public function test_amounts_in_words_include_hundreds_thousands_lakhs_and_paisa(): void
    {
        $this->assertSame('Two Hundred Seventy Nine Taka Only', OrderBill::words(279));
        $this->assertSame('One Hundred Taka Only', OrderBill::words(100));
        $this->assertSame('Two Thousand Three Hundred Forty Five Taka and Fifty Paisa Only', OrderBill::words(2345.50));
        $this->assertSame('One Lakh Five Thousand Taka Only', OrderBill::words(105000));
        $this->assertSame('One Hundred Fifty Crore Taka Only', OrderBill::words(1500000000));
        $this->assertSame('Zero Taka Only', OrderBill::words(0));
    }

    public function test_every_item_of_a_many_book_order_gets_its_own_line_and_the_total_adds_up(): void
    {
        $a = $this->book('রোকেয়া রচনাবলী', 600, 800, 700);
        $b = $this->book('পুরুষ', 250);
        $order = $this->order([
            'book_id' => $a->id, 'quantity' => 3, 'unit_price' => 550, 'total_amount' => 1710,   // 700 + 2×250 + 60 = 1260? see items
            'items' => [
                ['type' => 'book', 'id' => $a->id, 'title' => $a->title, 'format' => 'hardcover', 'qty' => 1, 'price' => 700],
                ['type' => 'book', 'id' => $b->id, 'title' => $b->title, 'format' => 'paperback', 'qty' => 2, 'price' => 250],
            ],
            'shipping_cost' => 60, 'discount_amount' => 0,
        ]);
        $order->update(['total_amount' => 700 + 500 + 60]);

        $bill = OrderBill::for($order->fresh());
        $this->assertCount(2, $bill['lines']);
        $this->assertSame(1200.0, $bill['subtotal']);
        $this->assertSame(0.0, $bill['adjustment']);
        $this->assertSame(1260.0, $bill['total']);
        $this->assertSame(3, $bill['pieces']);
        $this->assertSame(1260.0, $bill['due']);
        $this->assertSame(800.0, $bill['lines'][0]['mrp']);          // shown struck through next to 700

        $html = $this->actingAs($this->admin())->get(route('admin.ecommerce-orders.invoice', $order))->assertOk()->getContent();
        $this->assertStringContainsString('রোকেয়া রচনাবলী', $html);
        $this->assertStringContainsString('পুরুষ', $html);
        $this->assertStringContainsString('Tk 1,260.00', $html);
        $this->assertStringContainsString('One Thousand Two Hundred Sixty Taka Only', $html);
        $this->assertStringNotContainsString('অর্ডার আইটেম:', $html);   // the note no longer repeats the item list
    }

    public function test_an_old_order_known_only_from_its_note_is_itemised_and_still_totals_what_was_charged(): void
    {
        // Like order #14: ten books in the note, 219 for the items, 60 delivery, 279 total
        $titles = ['রোকেয়া রচনাবলী', 'অন্তরালে রোকেয়া', 'পাশ্চাত্য দর্শনের ইতিহাস', 'কৃষ্ণকান্তের উইল', 'পুরুষ'];
        foreach ($titles as $i => $t) {
            $this->book($t, 100 + $i * 10, 200, 150);
        }
        $note = 'অর্ডার আইটেম: রোকেয়া রচনাবলী [হার্ডকভার] (x1), অন্তরালে রোকেয়া [হার্ডকভার] (x1), পাশ্চাত্য দর্শনের ইতিহাস [হার্ডকভার] (x1), কৃষ্ণকান্তের উইল [হার্ডকভার] (x1), পুরুষ (x1)';
        $order = $this->order(['quantity' => 5, 'unit_price' => 43.8, 'total_amount' => 279, 'shipping_cost' => 60, 'admin_notes' => $note]);

        $bill = OrderBill::for($order);
        $this->assertCount(5, $bill['lines']);
        $this->assertTrue($bill['estimated']);
        $this->assertSame('hardcover', $bill['lines'][0]['format']);
        $this->assertSame(150.0, $bill['lines'][0]['unit']);               // hardcover sale price of the book
        $this->assertSame(140.0, $bill['lines'][4]['unit']);               // "পুরুষ" has no hardcover tag: paper price
        // listed prices add up to 4×150 + 140 = 740, but the order charged 219 for the items: shown as an adjustment
        $this->assertSame(740.0, $bill['subtotal']);
        $this->assertSame(-521.0, $bill['adjustment']);
        $this->assertSame(279.0, $bill['total']);
        $this->assertSame('Two Hundred Seventy Nine Taka Only', $bill['words']);

        $html = $this->actingAs($this->admin())->get(route('admin.ecommerce-orders.invoice', $order))->assertOk()->getContent();
        $this->assertStringContainsString('Price adjustment', $html);
        $this->assertStringContainsString('Tk 279.00', $html);
    }

    public function test_a_line_charged_far_below_the_books_price_is_flagged_for_the_admin(): void
    {
        $book = $this->book('তিস্তার আদ্যোপান্ত', 300, 450, 400);
        $order = $this->order([
            'total_amount' => 25 + 60,
            'items' => [['type' => 'book', 'id' => $book->id, 'title' => $book->title, 'format' => 'hardcover', 'qty' => 1, 'price' => 25]],
        ]);

        $bill = OrderBill::for($order);
        $this->assertTrue($bill['suspicious']);
        $this->assertTrue($bill['lines'][0]['suspicious']);

        $this->actingAs($this->admin())->get(route('admin.ecommerce-orders.invoice', $order))
            ->assertOk()
            ->assertSee('দাম বইয়ের বর্তমান দামের চেয়ে অনেক কম', false);
    }

    public function test_discount_paid_orders_and_money_are_exact(): void
    {
        $book = $this->book('সমাজতন্ত্র কেন', 333.33);
        $order = $this->order([
            'total_amount' => 3 * 333.33 - 100 + 60, 'discount_amount' => 100, 'payment_status' => 'paid',
            'items' => [['type' => 'book', 'id' => $book->id, 'title' => $book->title, 'qty' => 3, 'price' => 333.33]],
            'admin_notes' => 'অর্ডার আইটেম: সমাজতন্ত্র কেন (x3) | কুপন কোড: IDEA2026 (ছাড়: ৳100)',
        ]);

        $bill = OrderBill::for($order);
        $this->assertSame(999.99, $bill['subtotal']);
        $this->assertSame(0.0, $bill['adjustment']);
        $this->assertSame(959.99, $bill['total']);
        $this->assertSame(959.99, $bill['paid']);
        $this->assertSame(0.0, $bill['due']);
        $this->assertSame(['কুপন কোড: IDEA2026 (ছাড়: ৳100)'], $bill['discount_notes']);
        $this->assertSame('Nine Hundred Fifty Nine Taka and Ninety Nine Paisa Only', $bill['words']);
    }
}
