<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Book\Models\Book;

/** An order for one book without the cart: priced, checked and saved by the same checkout. */
class OrderController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'book_id'  => 'required|exists:books,id',
            'quantity' => 'nullable|integer|min:1|max:50',
            'format'   => 'nullable|in:paperback,hardcover',
        ]);
        $book = Book::findOrFail($data['book_id']);
        $request->merge(['cart_items' => json_encode([[
            'id' => $book->id, 'title' => $book->title, 'quantity' => (int) ($data['quantity'] ?? 1), 'format' => $data['format'] ?? 'paperback',
        ]])]);

        return app(CartController::class)->checkout($request);
    }
}
