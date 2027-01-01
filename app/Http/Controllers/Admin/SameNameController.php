<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NameMerge;
use App\Services\AdminAccessService;
use App\Support\Bn;
use App\Support\SameNames;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** একই নামের প্রকাশনী ও ক্যাটাগরি: what is there twice, joined into one, and taken back when it was wrong. */
class SameNameController extends Controller
{
    public function __construct(private AdminAccessService $log)
    {
    }

    public function index(): View
    {
        $this->allowed();

        return view('admin.same-names', [
            'groups' => collect(SameNames::KINDS)->map(fn ($label, $kind) => SameNames::groups($kind)),
            'done' => NameMerge::latest('id')->limit(50)->get(),
            'all' => ['publisher' => \Modules\Publisher\Models\Publisher::orderBy('name')->pluck('name', 'id'), 'category' => \Modules\Book\Models\Category::orderBy('name')->pluck('name', 'id')],
        ]);
    }

    public function merge(Request $request): RedirectResponse
    {
        $this->allowed();
        $data = $request->validate(['kind' => 'required|in:' . implode(',', array_keys(SameNames::KINDS)), 'to' => 'required|integer', 'from' => 'required|array|min:1|max:100', 'from.*' => 'integer'],
            ['to.*' => 'কোনটি থাকবে বাছুন।', 'from.*' => 'কোনটি মার্জ হবে বাছুন।']);

        return $this->attempt(function () use ($data) {
            $n = SameNames::merge($data['kind'], (int) $data['to'], $data['from']);
            if (!$n) {
                throw new \DomainException('যেটি থাকবে সেটি ছাড়া আরেকটি বাছুন।');
            }
            $this->log->log('name_merge', "{$data['kind']} " . implode(', ', $data['from']) . " merged into {$data['to']}");

            return Bn::num($n) . 'টি ' . SameNames::KINDS[$data['kind']] . ' মার্জ হয়েছে।';
        });
    }

    public function undo(int $merge): RedirectResponse
    {
        $this->allowed();
        $row = NameMerge::findOrFail($merge);

        return $this->attempt(function () use ($row) {
            SameNames::undo($row);
            $this->log->log('name_merge', "{$row->kind} {$row->from_id} taken out of {$row->to_id} again");

            return "‘{$row->from_name}’ আবার আলাদা হয়েছে।";
        });
    }

    private function attempt(\Closure $do): RedirectResponse
    {
        try {
            return back()->with('success', $do());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    private function allowed(): void
    {
        abort_unless(SameNames::ready(), 503, 'ডাটাবেস আপডেট চলছে। কিছুক্ষণ পর আবার চেষ্টা করুন।');
        abort_unless(auth()->user()->isAdmin(), 403, 'এই কাজটি শুধু মূল অ্যাডমিন করতে পারেন।');
    }
}
