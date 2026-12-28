<?php

declare(strict_types=1);

namespace Modules\Ebook\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Support\EbookLicense;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Ebook\Models\Ebook;

/**
 * The offline shelf (/my-ebooks). Its page is the same for everybody and holds nothing personal: the browser keeps
 * it (public/ebook-sw.js) and fills it from the copies stored on the device. The rest answers that page.
 */
class EbookOfflineController extends Controller
{
    public function page(): View
    {
        return view('ebook::frontend.offline');
    }

    /** Renew the copies on this device; also brings a fresh form token after days without a connection. */
    public function sync(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'login' => route('login', ['redirect_to' => '/my-ebooks'], false)], 401);
        }

        return $this->fresh([
            'success' => true,
            'user'    => (int) $user->id,
            'name'    => (string) $user->name,
            'csrf'    => csrf_token(),
            'now'     => time(),
            'books'   => (object) EbookLicense::renew($user, $this->device($request)),
        ]);
    }

    public function keep(Request $request, int $id): JsonResponse
    {
        $ebook = Ebook::find($id);
        $res = $ebook ? EbookLicense::keep($request->user(), $ebook, $this->device($request), (string) $request->input('name', 'ডিভাইস')) : 'ই-বুক পাওয়া যায়নি।';

        return is_string($res)
            ? response()->json(['success' => false, 'message' => $res], 422)
            : $this->fresh(['success' => true, 'user' => (int) $request->user()->id, 'now' => time(), 'book' => $res]);
    }

    public function drop(Request $request, int $id): JsonResponse
    {
        EbookLicense::drop($request->user(), $id, $request->boolean('all') ? null : $this->device($request));

        return $this->fresh(['success' => true]);
    }

    private function device(Request $request): string
    {
        $request->validate(['device' => ['required', 'string', 'regex:/^[a-z0-9-]{8,40}$/']]);

        return (string) $request->input('device');
    }

    private function fresh(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
