<?php

namespace App\Http\Controllers;

use App\Support\EbookUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pieces of an e-book file, sent by js/ebook-upload.js from the author portal and the admin form. */
class EbookUploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $v = $request->validate([
            'id'     => ['required', 'regex:/^[a-f0-9]{32}$/'],
            'field'  => ['required', Rule::in(array_keys(EbookUpload::MAX_MB))],
            'name'   => 'required|string|max:255',
            'size'   => 'required|integer|min:1',
            'offset' => 'nullable|integer|min:0',
            'piece'  => 'nullable|file',
            'cancel' => 'nullable|boolean',
        ]);
        if (!empty($v['cancel'])) {
            EbookUpload::forget($request->user(), $v['id']);

            return response()->json(['cancelled' => true]);
        }
        @set_time_limit(120);
        [$answer, $status] = EbookUpload::receive($request->user(), ['size' => (int) $v['size']] + $v, $request->file('piece'));

        return response()->json($answer, $status);
    }
}
