<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RawMaterial;
use App\Models\RawMaterialMove;
use App\Services\AdminAccessService;
use App\Support\Bn;
use App\Support\Csv;
use App\Support\RawMaterialStock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Book\Models\Book;

/**
 * Raw-material stock book: what the press bought (from raw-material purchases), what it used for which
 * book / job, what is left and what it is worth.
 */
class RawMaterialController extends Controller
{
    private const STATES = ['' => 'সব অবস্থা', 'in' => 'আছে', 'low' => 'কম বা শেষ', 'out' => 'শেষ', 'inactive' => 'তালিকা থেকে সরানো'];

    private const SORTS = ['name' => 1, 'balance' => 1, 'value' => 1, 'last' => 1];

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        RawMaterialStock::ensureSchema();

        $pick = fn (string $k, array $of) => is_string($v = $request->input($k)) && array_key_exists($v, $of) ? $v : '';
        $f = ['search' => is_scalar($s = $request->input('search')) ? mb_substr(trim((string) $s), 0, 100) : '', 'group' => $pick('group', RawMaterial::GROUPS),
            'status' => $pick('status', self::STATES), 'sort' => $pick('sort', self::SORTS), 'dir' => $pick('dir', ['asc' => 1, 'desc' => 1])];

        $totals = RawMaterialStock::totals();
        $known = RawMaterial::orderBy('name')->get()->each(function ($m) use ($totals) {
            $m->t = $totals[$m->id] ?? RawMaterialStock::emptyTotals();
            $m->state = $this->state($m);
        });
        $active = $known->where('is_active', true);
        $stocked = $active->filter(fn ($m) => $m->isStocked());

        $words = array_filter(preg_split('/\s+/u', mb_strtolower($f['search'])));
        $rows = $known->where('is_active', $f['status'] !== 'inactive')
            ->when($f['group'], fn ($c) => $c->where('group', $f['group']))
            ->filter(function ($m) use ($words) {
                $text = mb_strtolower("{$m->name} {$m->spec} {$m->notes} {$m->unit} " . $m->groupLabel());

                return collect($words)->every(fn ($w) => str_contains($text, $w));
            })
            ->filter(fn ($m) => match ($f['status']) { 'low' => in_array($m->state, ['low', 'out'], true), 'in' => in_array($m->state, ['in', 'low'], true), 'out' => $m->state === 'out', default => true });
        $order = array_flip(array_keys(RawMaterial::GROUPS));
        $rows = match ($f['sort']) {
            'balance', 'value' => $rows->sortBy(fn ($m) => $m->t[$f['sort']], SORT_REGULAR, $f['dir'] !== 'asc'),
            'last'  => $rows->sortBy(fn ($m) => (string) $m->t['last_at'], SORT_REGULAR, $f['dir'] !== 'asc'),
            'name'  => $rows->sortBy(fn ($m) => mb_strtolower($m->name), SORT_REGULAR, $f['dir'] === 'desc'),
            default => $rows->sortBy(fn ($m) => [$order[$m->group] ?? 99, mb_strtolower($m->name)]),
        };
        $rows = $rows->values();

        if ($request->input('export') === 'csv') {
            return $this->exportCsv($rows);
        }

        // six months of buying and using, services (printing, binding bills) left out
        $months = [];
        for ($i = 0; $i < 6; $i++) {
            $months[now()->startOfMonth()->subMonths($i)->format('Y-m')] = ['in' => 0.0, 'out' => 0.0];
        }
        DB::table('raw_material_moves as v')->join('raw_materials as m', 'm.id', '=', 'v.raw_material_id')
            ->whereIn('m.group', array_keys(array_filter(RawMaterial::GROUPS, fn ($g) => $g[1])))
            ->where('v.moved_at', '>=', array_key_last($months) . '-01')->whereIn('v.type', ['in', 'out'])->get(['v.moved_at', 'v.type', 'v.amount'])
            ->each(function ($r) use (&$months) {
                $k = substr((string) $r->moved_at, 0, 7);
                if (isset($months[$k])) {
                    $months[$k][$r->type] += (float) $r->amount;
                }
            });

        return view('admin.purchases.raw-materials', [
            'rows' => $rows, 'f' => $f, 'states' => self::STATES, 'groups' => array_map(fn ($g) => $g[0], RawMaterial::GROUPS), 'months' => $months,
            'counts' => $active->countBy('group'), 'pickable' => $stocked->values(),
            'sum' => ['value' => $stocked->sum(fn ($m) => $m->t['value']), 'kinds' => $stocked->count(), 'month' => reset($months),
                'low' => $stocked->where('state', 'low')->count(), 'out' => $stocked->where('state', 'out')->count(),
                'services' => $active->reject(fn ($m) => $m->isStocked())->sum(fn ($m) => $m->t['in_amount'])],
            'recent' => RawMaterialMove::with(['material:id,name,spec,unit', 'purchase:id,purchase_no', 'book:id,title'])->latest('moved_at')->latest('id')->limit(15)->get(),
            'books' => Book::where('is_active', true)->latest('id')->limit(400)->pluck('title')->unique()->values(),
            'canDelete' => $request->user()->hasPermission('purchases.delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        RawMaterialStock::ensureSchema();
        $data = $request->validate($this->rules() + [
            'opening_qty'  => 'nullable|numeric|min:0|max:99999999',
            'opening_rate' => 'nullable|numeric|min:0|max:99999999',
            'opening_date' => 'nullable|date_format:Y-m-d|after:2000-01-01|before_or_equal:today',
        ], $this->words());
        $key = RawMaterialStock::key($data['name'], $data['spec'] ?? null, $data['unit']);
        if ($old = RawMaterial::where('key', $key)->first()) {
            return back()->withInput()->withErrors(['name' => 'এই নাম, মাপ ও এককের উপকরণ আগে থেকেই আছে।' . ($old->is_active ? '' : ' “তালিকা থেকে সরানো” ফিল্টারে পাবেন।')]);
        }

        DB::transaction(function () use ($data, $key) {
            $m = RawMaterial::create(['key' => $key] + $this->fields($data));
            if ((float) ($data['opening_qty'] ?? 0) > 0) {
                $qty = round((float) $data['opening_qty'], 3);
                $rate = (float) ($data['opening_rate'] ?? 0);
                RawMaterialMove::create([
                    'raw_material_id' => $m->id, 'type' => 'opening', 'qty' => $qty, 'unit_cost' => $rate,
                    'amount' => round($qty * $rate, 2), 'moved_at' => $data['opening_date'] ?? now()->toDateString(), 'created_by' => auth()->id(),
                ]);
            }
        });

        return back()->with('success', "“{$data['name']}” যোগ হয়েছে।");
    }

    public function update(Request $request, RawMaterial $material): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['is_active' => 'nullable|boolean'], $this->words());
        $left = (float) (RawMaterialStock::totals([$material->id])[$material->id]['balance'] ?? 0);
        if ($left > 0 && $material->isStocked() && ! RawMaterial::GROUPS[$data['group']][1]) {
            return back()->withInput()->withErrors(['group' => 'এর মজুদ আছে ' . $this->qty($left) . " {$material->unit}, তাই “সেবা” করা যাবে না।"]);
        }
        if ($left > 0 && ! $request->boolean('is_active', true)) {
            return back()->withInput()->withErrors(['is_active' => 'এর মজুদ আছে ' . $this->qty($left) . " {$material->unit}। শেষ হলে তালিকা থেকে সরান।"]);
        }
        // the matching key stays as it was, so later purchase lines with the old wording still land here
        $material->fill($this->fields($data) + ['is_active' => $request->boolean('is_active', true)])->save();

        return back()->with('success', "“{$material->name}” সংশোধন হয়েছে।");
    }

    /** Use for a book / job, count correction, or opening stock. */
    public function storeMove(Request $request): RedirectResponse|JsonResponse
    {
        RawMaterialStock::ensureSchema();
        $request->merge(['qty' => is_scalar($q = $request->input('qty')) ? Bn::latin($q) : null]);
        $data = $request->validate([
            'raw_material_id' => 'required|integer|exists:raw_materials,id',
            'type'            => 'required|in:out,adjust,opening',
            'direction'       => 'nullable|in:plus,minus',
            'qty'             => 'required|numeric|gt:0|max:99999999',
            'unit_cost'       => 'nullable|numeric|min:0|max:99999999',
            'moved_at'        => 'required|date_format:Y-m-d|after:2000-01-01|before_or_equal:today',
            'job'             => 'nullable|string|max:250',
            'note'            => ['nullable', 'string', 'max:500', Rule::requiredIf($request->input('type') === 'adjust')],
            'submit_key'      => 'nullable|string|max:64',
        ], [
            'raw_material_id.*' => 'কোন উপকরণ, তালিকা থেকে বাছুন।',
            'qty.*'             => 'পরিমাণ সংখ্যায় লিখুন।',
            'moved_at.*'        => 'সঠিক তারিখ দিন, আজকের পরে নয়।',
            'note.required'     => 'মজুদ কেন ঠিক করছেন, নোটে লিখুন।',
        ]);
        $qty = round((float) $data['qty'], 3);
        $minus = $data['type'] === 'out' || ($data['type'] === 'adjust' && ($data['direction'] ?? 'minus') === 'minus');
        $job = trim((string) ($data['job'] ?? ''));
        // the same form sent twice (double click, back button) is one entry
        $once = empty($data['submit_key']) ? null : 'raw-move:' . auth()->id() . ':' . $data['submit_key'];
        if ($once && ! Cache::add($once, 1, now()->addDay())) {
            return $this->fail($request, 'এই এন্ট্রি আগেই লেখা হয়েছে, দ্বিতীয়বার যোগ হয়নি।', false);
        }

        try {
            [$m, $move] = DB::transaction(function () use ($data, $qty, $minus, $job) {
                $m = RawMaterial::whereKey($data['raw_material_id'])->lockForUpdate()->firstOrFail();   // two people at once: one after the other
                if (! $m->isStocked()) {
                    throw ValidationException::withMessages(['raw_material_id' => 'এটি সেবা বা বিল, এর কোনো মজুদ নেই।']);
                }
                if ($minus && $qty > ($free = max(0, RawMaterialStock::lowestFrom($m->id, $data['moved_at']))) + 0.0005) {
                    $now = (float) (RawMaterialStock::totals([$m->id])[$m->id]['balance'] ?? 0);
                    throw ValidationException::withMessages(['qty' => $qty > $now + 0.0005
                        ? 'মজুদে আছে ' . $this->qty(max(0, $now)) . " {$m->unit}, এর বেশি বাদ দেওয়া যাবে না।"
                        : Bn::date($data['moved_at']) . ' তারিখে সর্বোচ্চ ' . $this->qty($free) . " {$m->unit} বাদ দেওয়া যায়। তারিখ দেখুন, আগের মজুদ থাকলে “শুরুর মজুদ” লিখুন।"]);
                }
                $avg = RawMaterialStock::averageCost($m->id);
                $own = isset($data['unit_cost']) && $data['unit_cost'] !== '' ? (float) $data['unit_cost'] : null;
                $rate = $minus ? $avg : ($own ?? $avg);
                $signed = $data['type'] === 'adjust' && $minus ? -$qty : $qty;

                return [$m, RawMaterialMove::create([
                    'raw_material_id' => $m->id, 'type' => $data['type'], 'qty' => $signed, 'unit_cost' => round($rate, 4), 'amount' => round($signed * $rate, 2),
                    // a book of the catalogue when the title matches, else kept as the job name
                    'book_id' => $data['type'] === 'out' && $job !== '' ? Book::where('title', $job)->value('id') : null,
                    'job' => $data['type'] === 'out' && $job !== '' ? $job : null,
                    'note' => $data['note'] ?? null, 'moved_at' => $data['moved_at'], 'created_by' => auth()->id(),
                ])];
            });
        } catch (\Throwable $e) {
            if ($once) {
                Cache::forget($once);        // nothing was written: the corrected form may be sent
            }
            throw $e;
        }

        $label = RawMaterialMove::TYPES[$move->type];
        if ($request->expectsJson()) {
            $nt = RawMaterialStock::totals([$m->id])[$m->id];

            return response()->json(['ok' => true, 'message' => "{$label} লেখা হয়েছে।", 'balance' => $nt['balance'], 'value' => $nt['value']]);
        }

        return back()->with('success', "{$m->name}: {$label} " . $this->qty($qty) . " {$m->unit} লেখা হয়েছে।");
    }

    public function destroyMove(RawMaterialMove $move): RedirectResponse
    {
        if ($move->purchase_id) {
            return back()->with('error', 'কেনার এন্ট্রি এখান থেকে মোছা যায় না। ক্রয় বিলটি সংশোধন করুন।');
        }
        $m = $move->material;
        if ($move->signedQty() > 0 && RawMaterialStock::lowestFrom($move->raw_material_id, $move->moved_at->toDateString(), $move->id) < -0.0005) {
            return back()->with('error', 'এই মাল থেকে পরে ব্যবহার লেখা আছে। আগে সেই ব্যবহার মুছুন, না হলে মজুদ শূন্যের নিচে যাবে।');
        }
        $move->delete();
        app(AdminAccessService::class)->log('raw_move_delete', "{$m?->name}: " . RawMaterialMove::TYPES[$move->type] . ' ' . (float) $move->qty . " {$m?->unit} ({$move->moved_at->toDateString()}) মোছা হয়েছে", RawMaterialMove::class, $move->id);

        return back()->with('success', 'এন্ট্রিটি মোছা হয়েছে, মজুদ আবার হিসাব হয়েছে।');
    }

    /** Ledger of one material (modal body). */
    public function ledger(Request $request, RawMaterial $material): View
    {
        $day = fn (string $k) => is_string($v = $request->input($k)) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $v : null;
        [$from, $to] = [$day('from'), $day('to')];
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return view('admin.purchases.partials.raw-ledger', ['material' => $material, 'from' => $from, 'to' => $to, 'ledger' => RawMaterialStock::ledger($material, $from, $to),
            't' => RawMaterialStock::totals([$material->id])[$material->id] ?? RawMaterialStock::emptyTotals(), 'canDelete' => $request->user()->hasPermission('purchases.delete')]);
    }

    /** Re-reads all raw-material purchases into the stock book. */
    public function resync(): RedirectResponse
    {
        RawMaterialStock::ensureSchema();
        $n = RawMaterialStock::backfill();

        return back()->with('success', Bn::num($n) . 'টি ক্রয় বিল আবার পড়ে মজুদ মেলানো হয়েছে।');
    }

    // ── helpers ────────────────────────────────────────────────────────────

    /** in · low (at or under its level) · out · new (nothing ever written) · service (no stock) */
    private function state(RawMaterial $m): string
    {
        $level = (float) $m->reorder_level;

        return match (true) {
            ! $m->isStocked()                                                                       => 'service',
            $m->t['balance'] <= 0 && ! $m->t['last_at'] && $level <= 0                               => 'new',
            $m->t['balance'] <= 0                                                                    => 'out',
            $level > 0 && $m->t['balance'] <= $level                                                 => 'low',
            default                                                                                  => 'in',
        };
    }

    private function rules(): array
    {
        return [
            'name'          => 'required|string|max:200',
            'group'         => ['required', Rule::in(array_keys(RawMaterial::GROUPS))],
            'unit'          => 'required|string|max:30',
            'spec'          => 'nullable|string|max:200',
            'reorder_level' => 'nullable|numeric|min:0|max:99999999',
            'notes'         => 'nullable|string|max:1000',
        ];
    }

    private function words(): array
    {
        return ['name.*' => 'উপকরণের নাম লিখুন।', 'group.*' => 'ধরন বাছুন।', 'unit.*' => 'একক লিখুন, যেমন রিম।', 'reorder_level.*' => 'কত নামলে জানাবে, সংখ্যায় লিখুন।',
            'opening_qty.*' => 'শুরুর পরিমাণ সংখ্যায় লিখুন।', 'opening_rate.*' => 'শুরুর দর সংখ্যায় লিখুন।', 'opening_date.*' => 'শুরুর সঠিক তারিখ দিন, আজকের পরে নয়।'];
    }

    private function fields(array $data): array
    {
        return ['name' => trim($data['name']), 'group' => $data['group'], 'unit' => trim($data['unit']), 'spec' => trim((string) ($data['spec'] ?? '')) ?: null,
            'reorder_level' => (float) ($data['reorder_level'] ?? 0), 'notes' => $data['notes'] ?? null];
    }

    private function qty(float $v): string
    {
        return Bn::digits(rtrim(rtrim(number_format($v, 3), '0'), '.'));
    }

    private function fail(Request $request, string $msg, bool $input = true): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['ok' => false, 'message' => $msg], 422)
            : ($input ? back()->withInput() : back())->with('error', $msg);
    }

    private function exportCsv($rows): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $out = $rows->map(fn ($m) => [$m->name, $m->spec, $m->groupLabel(), $m->unit, $m->t['in_qty'], $m->t['out_qty'], $m->t['adj_qty'], $m->isStocked() ? $m->t['balance'] : '',
            Csv::n($m->t['avg_cost']), $m->isStocked() ? Csv::n($m->t['value']) : '', (float) $m->reorder_level, Csv::n($m->t['in_amount']), Csv::n($m->t['out_amount']), substr((string) $m->t['last_at'], 0, 10)]);

        return Csv::download('raw-materials', ['উপকরণ', 'মাপ', 'ধরন', 'একক', 'কেনা', 'ব্যবহার', 'কম-বেশি', 'মজুদ', 'গড় দর', 'মজুদের মূল্য', 'কত নামলে জানাবে', 'কেনার টাকা', 'ব্যবহারের টাকা', 'শেষ লেনদেন'], $out);
    }
}
