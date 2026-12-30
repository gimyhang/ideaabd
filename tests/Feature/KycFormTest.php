<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Author\Models\Author;
use Tests\TestCase;

class KycFormTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $handle, array $attributes = []): User
    {
        return User::create($attributes + [
            'name' => 'Person ' . $handle, 'email' => "$handle@kyc.test", 'password' => 'secret123456',
            'role' => 'customer', 'is_active' => true,
        ]);
    }

    private function save(User $user, array $data)
    {
        return $this->actingAs($user)->post(route('my-account.kyc.update'), $data);
    }

    private function writer(): Author
    {
        return Author::create(['name' => 'বিখ্যাত লেখক', 'name_bn' => 'বিখ্যাত লেখক', 'slug' => 'famous', 'bio' => 'original', 'is_verified' => true, 'is_active' => true]);
    }

    public function test_typing_a_writers_name_does_not_take_their_profile(): void
    {
        $profile = $this->writer();
        $user = $this->account('copy');

        $this->save($user, ['requested_role' => 'author', 'name_bn' => 'বিখ্যাত লেখক', 'bio' => 'hijacked'])->assertSessionHasNoErrors();

        $this->assertNull($profile->fresh()->user_id);
        $this->assertSame('original', $profile->fresh()->bio);
        $this->assertNull($user->fresh()->getAuthorRecord(), 'a pending applicant claims nothing by name');
        $this->assertNull(Author::findOrCreateUnified(['name' => 'বিখ্যাত লেখক', 'user_id' => $user->id, 'bio' => 'hijacked'], false));
        $this->assertNull($profile->fresh()->user_id);
    }

    public function test_author_registration_never_signs_into_an_existing_account(): void
    {
        $owner = $this->account('owner', ['phone' => '01711111111', 'role' => 'admin']);
        $hash = $owner->password;

        $this->post(route('author.store-registration'), [
            'name' => 'Intruder', 'email' => $owner->email, 'phone' => '01799999999', 'password' => 'Zx9#Tq!mW4$vLr7', 'terms_agreed' => '1',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame($hash, $owner->fresh()->password);
    }

    public function test_changing_an_approved_role_needs_a_confirmation(): void
    {
        $user = $this->account('approved', ['role' => 'author', 'reg_type' => 'author', 'reg_status' => 'approved']);

        $this->save($user, ['requested_role' => 'publisher'])->assertSessionHasErrors('confirm_role_change');
        $this->assertSame('approved', $user->fresh()->reg_status);

        $this->save($user, ['requested_role' => 'buyer'])->assertSessionHasErrors('requested_role');

        $this->save($user, ['requested_role' => 'publisher', 'confirm_role_change' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('pending', $user->fresh()->reg_status);
        $this->assertSame('author', $user->fresh()->role);
    }

    public function test_an_application_can_be_withdrawn_and_a_reader_is_never_pending(): void
    {
        $user = $this->account('withdraw', ['reg_type' => 'seller', 'reg_status' => 'pending']);
        $this->save($user, ['requested_role' => 'buyer'])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->reg_type);
        $this->assertSame('approved', $user->fresh()->reg_status);

        $reader = $this->account('reader');
        $this->save($reader, ['requested_role' => 'buyer', 'name_bn' => 'অন্য নাম']);
        $this->assertSame('approved', $reader->fresh()->reg_status);
        $this->assertSame('Person reader', $reader->fresh()->name, 'the account name is not changed here');
    }

    public function test_emptied_boxes_clear_and_numbers_are_checked(): void
    {
        $user = $this->account('clear', ['reg_data' => ['nid' => '1234567890', 'address' => 'Old road', 'name_en' => 'Old']]);
        $this->save($user, ['requested_role' => 'buyer', 'nid' => '', 'address' => '', 'name_en' => ''])->assertSessionHasNoErrors();
        $data = $user->fresh()->reg_data;
        $this->assertArrayNotHasKey('nid', $data);
        $this->assertArrayNotHasKey('name_en', $data);
        $this->assertSame('', $data['address']);

        $this->save($user, ['nid' => 'abc'])->assertSessionHasErrors('nid');
        $this->save($user, ['payout_account_details' => '01712345678'])->assertSessionHasErrors('payout_account_details');
        $this->save($user, ['payout_account_type' => 'bkash', 'payout_account_details' => '123'])->assertSessionHasErrors('payout_account_details');

        $this->save($user, ['nid' => '১২৩৪ ৫৬৭৮ ৯০', 'payout_account_type' => 'bkash', 'payout_account_details' => '+880 1712-345678'])->assertSessionHasNoErrors();
        $this->assertSame('1234567890', $user->fresh()->reg_data['nid']);
        $this->assertSame('01712345678', $user->fresh()->reg_data['payout_details']);

        $blank = $this->account('blank');
        $this->save($blank, ['payout_account_type' => '']);
        $this->assertArrayNotHasKey('payout_type', $blank->fresh()->reg_data);
    }

    public function test_an_approved_authors_public_page_waits_for_the_admin(): void
    {
        Storage::fake('public');
        $user = $this->account('writer', ['role' => 'author', 'reg_type' => 'author', 'reg_status' => 'approved']);
        $profile = Author::create(['user_id' => $user->id, 'name' => 'Writer', 'slug' => 'writer', 'bio' => 'approved bio', 'is_active' => true]);

        $this->save($user, ['requested_role' => 'author', 'bio' => 'new bio', 'avatar' => UploadedFile::fake()->image('me.jpg')])
            ->assertSessionHasNoErrors();

        $this->assertSame('approved bio', $profile->fresh()->bio);
        $this->assertStringNotContainsString((string) $user->fresh()->avatar, (string) $profile->fresh()->avatar_url);
        $this->assertSame('pending', $user->fresh()->reg_data['profile_update_status']);
    }

    public function test_both_sides_of_the_nid_are_kept_privately(): void
    {
        $user = $this->account('nid');
        $this->actingAs($user)->postJson(route('my-account.kyc.update'), [
            'nid_file' => UploadedFile::fake()->create('front.pdf', 20, 'application/pdf'),
            'nid_back_file' => UploadedFile::fake()->create('back.pdf', 20, 'application/pdf'),
        ])->assertOk()->assertJsonStructure(['redirect']);

        $data = $user->fresh()->reg_data;
        $this->assertTrue(\App\Support\PrivateDocs::isPrivate($data['nid_file']));
        $this->assertTrue(\App\Support\PrivateDocs::isPrivate($data['nid_back_file']));
    }

    public function test_errors_name_the_field_in_bangla_and_the_page_renders(): void
    {
        $user = $this->account('view', ['reg_type' => 'seller', 'reg_status' => 'pending']);
        $response = $this->actingAs($user)->postJson(route('my-account.kyc.update'), ['bio' => str_repeat('a', 6000)])->assertStatus(422);
        $this->assertStringContainsString('লেখক বায়ো', $response->json('errors.bio.0'));

        $this->get('/my-account?tab=kyc')->assertOk()
            ->assertSee('name="nid_back_file"', false)->assertSee('id="kycDistrict"', false)->assertSee('js/kyc-form.js', false);
    }

    public function test_a_large_photo_of_a_document_is_stored_small(): void
    {
        Storage::fake('local');
        $user = $this->account('photo');
        $this->save($user, ['nid_file' => UploadedFile::fake()->image('nid.png', 4000, 3000), 'nid_back_file' => UploadedFile::fake()->create('back.pdf', 20, 'application/pdf')])
            ->assertSessionHasNoErrors();

        $data = $user->fresh()->reg_data;
        $front = substr($data['nid_file'], strlen(\App\Support\PrivateDocs::PREFIX));
        $this->assertStringEndsWith('.jpg', $front);
        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($front));
        $this->assertSame([2000, 1500], [$width, $height]);
        $this->assertStringEndsWith('.pdf', $data['nid_back_file']);
    }
}
