<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The seller portal opens only after an admin approves and switches the account on.
 * A seller can complete the profile to 100% while waiting, but that never opens the portal by itself.
 */
class SellerPortalSecurityTest extends TestCase
{
    use RefreshDatabase;

    /** Every seller item ProfileCompletion asks for, filled in. */
    private const FULL_PROFILE = [
        'shop_name' => 'Boi Ghor', 'trade_license' => 'TL-1234', 'nid' => '1990123456789',
        'address' => 'Central Road', 'district' => 'Rangpur',
    ];

    private function seller(array $o = []): User
    {
        static $n = 0;
        $n++;

        return User::create(array_merge([
            'name' => 'Seller ' . $n, 'email' => "seller{$n}@example.test", 'phone' => '0171000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'password' => Hash::make('Zx9#Tq!mW4$vLr7'), 'role' => 'seller', 'reg_type' => 'seller',
            'reg_status' => User::STATUS_APPROVED, 'is_active' => true, 'avatar' => 'avatars/s.jpg',
            'email_verified_at' => now(), 'phone_verified_at' => now(), 'reg_data' => self::FULL_PROFILE,
        ], $o));
    }

    public function test_a_complete_profile_never_opens_the_portal_without_approval(): void
    {
        foreach ([
            'pending'                        => ['reg_status' => User::STATUS_PENDING],
            'rejected'                       => ['reg_status' => User::STATUS_REJECTED],
            'approved but switched off'      => ['is_active' => false],
            'role set by hand, never approved' => ['reg_type' => 'buyer', 'reg_status' => User::STATUS_PENDING],
        ] as $case => $state) {
            $seller = $this->seller($state);
            $this->assertSame(100, \App\Support\ProfileCompletion::of($seller)['percent'], $case);

            $this->actingAs($seller)->get(route('subadmin.dashboard'))->assertRedirect(route('pending.approval'));
            $this->get(route('subadmin.bills.create'))->assertRedirect(route('pending.approval'));
            $this->post(route('subadmin.bills.store'), [])->assertRedirect(route('pending.approval'));
            $this->getJson(route('subadmin.bills.index'))->assertForbidden();
            $this->assertSame(0, Bill::count(), $case);
        }
    }

    public function test_the_waiting_page_shows_progress_and_where_to_finish_it(): void
    {
        $seller = $this->seller(['reg_status' => User::STATUS_PENDING, 'avatar' => null, 'reg_data' => ['shop_name' => 'Boi Ghor']]);

        $this->actingAs($seller)->get(route('pending.approval'))->assertOk()
            ->assertSee('অনুমোদনের অপেক্ষায়')
            ->assertSee('প্রোফাইল পূরণ')
            ->assertSee('ট্রেড লাইসেন্স')
            ->assertSee(route('my-account', ['tab' => 'kyc']), false)
            ->assertSee('এডমিন অনুমোদন ও সক্রিয় না করা পর্যন্ত ড্যাশবোর্ড খুলবে না')
            ->assertDontSee(route('user.portal'), false);   // no dashboard button while waiting

        // the profile page stays open while waiting, so the seller can reach 100%
        $this->get(route('my-account', ['tab' => 'kyc']))->assertOk();
    }

    public function test_an_approved_but_switched_off_seller_is_not_welcomed(): void
    {
        $seller = $this->seller(['is_active' => false]);

        $this->actingAs($seller)->get(route('pending.approval'))->assertOk()
            ->assertDontSee('স্বাগতম')->assertDontSee(route('user.portal'), false);
    }

    public function test_approved_seller_dashboard_has_the_feature_keys_and_profile_reminder(): void
    {
        $seller = $this->seller(['reg_data' => ['shop_name' => 'Boi Ghor']]);   // approved, profile not complete

        $this->actingAs($seller)->get(route('subadmin.dashboard'))->assertOk()
            ->assertSee('বিক্রেতার মেনু')->assertSee('বিল ও ক্রেতা')->assertSee('টাকা ও হিসাব')
            ->assertDontSee('sd-features', false)   // every page is in the menu once, not again on the page
            ->assertSee('দোকানের প্রোফাইল সম্পূর্ণ করুন')
            ->assertSee('যাচাই করা');

        $complete = $this->seller();
        $this->actingAs($complete)->get(route('subadmin.dashboard'))->assertOk()
            ->assertDontSee('দোকানের প্রোফাইল সম্পূর্ণ করুন');
    }

    public function test_a_seller_never_sees_or_touches_another_sellers_bills(): void
    {
        $owner = $this->seller();
        $other = $this->seller();
        $bill = Bill::create([
            'seller_id' => $owner->id, 'type' => 'invoice', 'bill_no' => 'BILL-X1', 'customer_name' => 'Rahim',
            'items' => [['title' => 'Book', 'quantity' => 1, 'price' => 100]], 'subtotal' => 100, 'total' => 100,
            'paid_amount' => 0, 'due_amount' => 100, 'payment_status' => 'unpaid',
        ]);

        $this->actingAs($other)->get(route('subadmin.bills.show', $bill))->assertForbidden();
        $this->get(route('subadmin.bills.receipt', $bill))->assertForbidden();
        $this->post(route('subadmin.bills.quick-pay', $bill))->assertForbidden();
        $this->delete(route('subadmin.bills.destroy', $bill))->assertForbidden();
        $this->post(route('subadmin.bills.bulk-action'), ['bulk_action' => 'delete', 'bill_ids' => [$bill->id]]);
        $this->assertNotNull($bill->fresh());
        $this->get(route('subadmin.dashboard', ['seller_id' => $owner->id]))->assertOk()->assertDontSee('BILL-X1');

        $this->actingAs($owner)->get(route('subadmin.bills.show', $bill))->assertOk();
    }
}
