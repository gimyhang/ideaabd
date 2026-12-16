<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAdminBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_name'   => 'nullable|string|max:255',
            'customer_phone'  => 'required|string|max:50',
            'customer_email'  => 'nullable|email|max:255',
            'book_title'      => 'required|string|max:255',
            'author_name'     => 'nullable|string|max:255',
            'edition'         => 'nullable|string|max:100',
            'additional_info' => 'nullable|string|max:1000',
            'admin_notes'     => 'nullable|string|max:1000',
            'status'          => 'required|in:pending,processing,available,closed',
        ];
    }
}
