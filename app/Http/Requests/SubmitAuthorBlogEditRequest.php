<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitAuthorBlogEditRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title'          => 'required|string|max:255',
            'subtitle'       => 'nullable|string|max:500',
            'category_id'    => 'nullable|integer',
            'excerpt'        => 'nullable|string|max:1000',
            'content'        => 'required|string',
            'featured_image' => 'nullable|image|max:8192',
            'notes'          => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'title.required'       => 'ব্লগ পোস্টের শিরোনাম দিন।',
            'content.required'     => 'ব্লগের মূল বিষয়বস্তু বা রচনা লিখুন।',
            'featured_image.image' => 'ছবি ফাইলটি একটি বৈধ ইমেজ হতে হবে।',
        ];
    }
}
