<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** The author and publisher forms: who may send one, and what it does to the account (asks for a portal, opens nothing). */
final class PortalApplication
{
    /** @throws ValidationException */
    public static function check(string $role, string $email, string $phone, string $countryCode): void
    {
        $label = AccountRole::label($role);
        $stop = fn (string $message) => throw ValidationException::withMessages(['email' => $message]);
        $typed = PhoneNormalizer::normalize($phone, $countryCode);
        $user = Auth::user();

        // An e-mail or phone number alone never opens an existing account: its owner has to sign in first.
        $taken = User::withTrashed()->where(fn ($q) => $q->where('email', strtolower($email))->orWhereIn('phone', $typed['query_phones']))
            ->when($user, fn ($q) => $q->whereKeyNot($user->id))->exists();
        if ($taken) {
            $stop($user ? 'এই ইমেইল বা মোবাইল নম্বর অন্য একটি অ্যাকাউন্টের।' : "এই ইমেইল বা মোবাইল নম্বরে আগে থেকেই অ্যাকাউন্ট আছে। লগইন করে {$label} আবেদন করুন।");
        }
        if (!$user) {
            return;
        }
        if (AccountRole::isStaff($user)) {
            $stop('কর্মকর্তার অ্যাকাউন্ট থেকে এই আবেদন করা যায় না।');
        }
        if ($user->reg_status === User::STATUS_APPROVED && in_array($role, AccountRole::granted($user), true)) {
            $stop("আপনি আগে থেকেই অনুমোদিত {$label}।");
        }
        if (AccountRole::granted($user)) {
            $stop('আপনার অন্য একটি অনুমোদিত ভূমিকা আছে। আমার অ্যাকাউন্ট → প্রোফাইল পাতা থেকে নতুন ভূমিকার আবেদন করুন।');
        }
    }

    public static function submit(string $role, array $account, array $regData, ?string $picture): User
    {
        $user = Auth::user() ?? new User([
            'name' => $account['name'], 'email' => $account['email'], 'phone' => $account['phone'],
            'password' => Hash::make((string) $account['password']), 'is_active' => true,
        ]);
        AccountRole::apply($user, $role);
        $user->reg_data = array_merge(is_array($user->reg_data) ? $user->reg_data : [], $regData);
        if ($picture) {
            $user->avatar = $picture;
        }
        $user->save();

        return $user;
    }
}
