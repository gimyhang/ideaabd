{{-- Special commission rates of a pay plan: by the month's total, by category, by book. $plan: SellerPayPlan|null --}}
@php
    $saved = $plan->rates ?? [];
    $names = \Modules\Book\Models\Book::withoutGlobalScopes()->whereIn('id', array_keys($saved['books'] ?? []) ?: [0])->pluck('title', 'id');
    // one empty row is always there to type in
    $fill = fn (array $rows, array $blank) => [...array_values($rows), $blank];
    $tiers = old('tiers') ?? $fill(array_map(fn ($t) => ['from' => $t[0], 'percent' => $t[1]], $saved['tiers'] ?? []), ['from' => '', 'percent' => '']);
    $byCategory = old('category_rates') ?? $fill(array_map(fn ($id, $p) => ['id' => $id, 'percent' => $p], array_keys($saved['categories'] ?? []), $saved['categories'] ?? []), ['id' => '', 'percent' => '']);
    $byBook = old('book_rates') ?? $fill(array_map(fn ($id, $p) => ['book' => $id . ' — ' . ($names[$id] ?? ''), 'percent' => $p], array_keys($saved['books'] ?? []), $saved['books'] ?? []), ['book' => '', 'percent' => '']);
    $byPublisher = old('publisher_rates') ?? $fill(array_map(fn ($id, $p) => ['id' => $id, 'percent' => $p], array_keys($saved['publishers'] ?? []), $saved['publishers'] ?? []), ['id' => '', 'percent' => '']);
    $publishers = [0 => \App\Support\PosTerminal::OWN_NAME] + \Illuminate\Support\Facades\DB::table('publishers')->where('id', '<>', 2)->orderBy('name')->pluck('name', 'id')->all();
    $categories = \Illuminate\Support\Facades\DB::table('categories')->orderBy('name')->pluck('name', 'id');
@endphp
<div class="col-12">
    <details class="sb-rates" @if(!empty($saved) || $errors->hasAny(['tiers.*', 'category_rates.*', 'publisher_rates.*', 'book_rates.*'])) open @endif>
        <summary class="fw-bold small">বিশেষ কমিশন হার (ঐচ্ছিক)</summary>
        <p class="small text-muted my-2">বইয়ের নিজের হার থাকলে সেটি, না হলে প্রকাশনীর, না হলে ক্যাটাগরির হার, না হলে ওপরের সাধারণ হার। মাসের নিশ্চিত টাকা কোনো ধাপে পৌঁছালে সাধারণ হারের জায়গায় ওই ধাপের হার বসে।</p>
        <div data-rates="tiers">
            <b class="small d-block mb-1">বিক্রির ধাপ</b>
            @foreach($tiers as $i => $row)
                <div class="sb-rate"><input type="number" min="1" step="1" name="tiers[{{ $i }}][from]" value="{{ $row['from'] ?? '' }}" class="form-control form-control-sm" placeholder="মাসে কত টাকা থেকে" aria-label="মাসে কত টাকা থেকে">
                    <input type="number" min="0" max="100" step="0.01" name="tiers[{{ $i }}][percent]" value="{{ $row['percent'] ?? '' }}" class="form-control form-control-sm" placeholder="%" aria-label="হার (%)"></div>
            @endforeach
        </div>
        <div data-rates="category_rates" class="mt-2">
            <b class="small d-block mb-1">ক্যাটাগরি</b>
            @foreach($byCategory as $i => $row)
                <div class="sb-rate"><select name="category_rates[{{ $i }}][id]" class="form-select form-select-sm" aria-label="ক্যাটাগরি"><option value="">বেছে নিন</option>@foreach($categories as $id => $name)<option value="{{ $id }}" @selected((string) ($row['id'] ?? '') === (string) $id)>{{ $name }}</option>@endforeach</select>
                    <input type="number" min="0" max="100" step="0.01" name="category_rates[{{ $i }}][percent]" value="{{ $row['percent'] ?? '' }}" class="form-control form-control-sm" placeholder="%" aria-label="হার (%)"></div>
            @endforeach
        </div>
        <div data-rates="publisher_rates" class="mt-2">
            <b class="small d-block mb-1">প্রকাশনী</b>
            @foreach($byPublisher as $i => $row)
                <div class="sb-rate"><select name="publisher_rates[{{ $i }}][id]" class="form-select form-select-sm" aria-label="প্রকাশনী"><option value="">বেছে নিন</option>@foreach($publishers as $id => $name)<option value="{{ $id }}" @selected((string) ($row['id'] ?? '') === (string) $id)>{{ $name }}</option>@endforeach</select>
                    <input type="number" min="0" max="100" step="0.01" name="publisher_rates[{{ $i }}][percent]" value="{{ $row['percent'] ?? '' }}" class="form-control form-control-sm" placeholder="%" aria-label="হার (%)"></div>
            @endforeach
        </div>
        <input type="hidden" name="typed_known" value="1">
        <label class="form-check small fw-semibold mt-2"><input type="checkbox" class="form-check-input" name="typed" value="1" @checked(old('typed_known') ? old('typed') : ($saved['typed'] ?? true))> কাউন্টারে বা বিলে হাতে লেখা আইটেমেও কমিশন দিন</label>
        <div data-rates="book_rates" class="mt-2">
            <b class="small d-block mb-1">বই</b>
            @foreach($byBook as $i => $row)
                <div class="sb-rate"><input type="text" list="rateBooks" name="book_rates[{{ $i }}][book]" value="{{ $row['book'] ?? '' }}" class="form-control form-control-sm" placeholder="বইয়ের নাম লিখে বেছে নিন" autocomplete="off" aria-label="বই">
                    <input type="number" min="0" max="100" step="0.01" name="book_rates[{{ $i }}][percent]" value="{{ $row['percent'] ?? '' }}" class="form-control form-control-sm" placeholder="%" aria-label="হার (%)"></div>
            @endforeach
        </div>
        <datalist id="rateBooks"></datalist>
        <p class="small text-muted mb-0 mt-2">মুছতে ঘর দুটি খালি করে সংরক্ষণ করুন।</p>
    </details>
</div>
<script>
(function () {
    var timer;
    document.querySelectorAll('[data-rates]').forEach(function (box) {
        // the last row filled in: offer another
        box.addEventListener('input', function (e) {
            var rows = box.querySelectorAll('.sb-rate'), last = rows[rows.length - 1];
            if (last.contains(e.target) && e.target.value !== '') {
                var next = last.cloneNode(true);
                next.querySelectorAll('input, select').forEach(function (el) { el.name = el.name.replace(/\[\d+\]/, '[' + (Date.now() % 1e9) + ']'); el.value = ''; });
                box.appendChild(next);
            }
            if (e.target.getAttribute('list')) {
                clearTimeout(timer);
                var q = e.target.value.trim();
                if (!q || /^\d+\s*—/.test(q)) return;
                timer = setTimeout(function () {
                    fetch(@json(route('subadmin.books.search')) + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (list) {
                        document.getElementById('rateBooks').replaceChildren.apply(document.getElementById('rateBooks'), list.map(function (b) {
                            var o = document.createElement('option'); o.value = b.id + ' — ' + b.title; return o;
                        }));
                    }).catch(function () {});
                }, 250);
            }
        });
    });
})();
</script>
