<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAuthorBlogPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'title'          => 'required|string|max:255',
            'subtitle'       => 'nullable|string|max:500',
            'category_id'    => 'nullable|integer',
            'excerpt'        => 'nullable|string|max:1000',
            'content'        => 'required|string',
            'featured_image' => 'nullable|image|max:8192',
            'action_type'    => 'required|in:draft,submit',
        ];

        if ($this->input('action_type') === 'submit') {
            $rules['agree_policy'] = 'accepted';
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'title.required'        => 'ব্লগ পোস্টের শিরোনাম দিন।',
            'content.required'      => 'ব্লগের মূল বিষয়বস্তু বা রচনা লিখুন।',
            'featured_image.image'  => 'ফটোকার্ডটি একটি বৈধ ছবি (JPG, PNG, WebP) হতে হবে।',
            'featured_image.max'    => 'ছবি ফাইলের সর্বোচ্চ সাইজ ৮ মেগাবাইট হতে পারবে।',
            'agree_policy.accepted' => 'লেখা জমা দেওয়ার পূর্বে প্রকাশনার শর্তাবলি ও সম্পাদকীয় নীতিমালায় সম্মতি প্রদান করুন।',
        ];
    }
}
