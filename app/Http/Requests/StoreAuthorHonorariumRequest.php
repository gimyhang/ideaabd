<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAuthorHonorariumRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'blog_post_id'          => 'required|exists:blog_posts,id',
            'amount'                => 'required|numeric|min:5|max:100000',
            'payment_method'        => 'nullable|string|in:bkash,nagad,rocket,card,sslcommerz,manual',
            'sender_name'           => 'nullable|string|max:150',
            'sender_phone'          => 'nullable|string|max:50',
            'sender_email'          => 'nullable|email|max:150',
            'sender_account_number' => 'nullable|string|max:50',
            'trx_id'                => 'required|string|max:100',
            'message'               => 'nullable|string|max:1000',
            'is_anonymous'          => 'nullable|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'অনুগ্রহ করে সম্মানির টাকার পরিমাণ লিখুন বা নির্বাচন করুন।',
            'amount.min'      => 'সম্মানির পরিমাণ সর্বনিম্ন ৫ টাকা হতে হবে।',
            'amount.max'      => 'সম্মানির পরিমাণ সর্বোচ্চ ১,০০,০০০ টাকা হতে পারে।',
            'trx_id.required' => 'অনুগ্রহ করে পেমেন্টের ট্রানজেকশন আইডি (TrxID) প্রদান করুন।',
        ];
    }
}
