{{-- What this buyer buys: the last order again, lists for the month. A reminder is an e-mail; nothing is ordered by itself. --}}
@php $J = fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $every = \App\Http\Controllers\ShoppingListController::EVERY; @endphp
<div class="offcanvas offcanvas-end sf-drawer" tabindex="-1" id="sfMine" aria-labelledby="sfMineLabel" style="--shop-theme-primary: {{ $look[1] }};">
    <div class="offcanvas-header"><h2 class="h5 m-0" id="sfMineLabel">আমার বাজার</h2><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="বন্ধ"></button></div>
    <div class="offcanvas-body sf-mine">
        @if($mine === null)
            <p>লগইন করলে আগের অর্ডার এক চাপে আবার নিতে পারবেন, আর মাসের বাজারের তালিকা রাখতে পারবেন।</p>
            <a class="btn btn-primary" href="{{ route('login') }}">লগইন করুন</a>
        @else
            @if($mine['last'])
                <section class="sf-minebox"><h3>গতবার যা নিয়েছিলেন</h3>
                    <p>{{ \App\Support\Bn::date($mine['last']['on']) }} · @bn(count($mine['last']['cart']))টি পণ্য · এখনকার দামে {{ \App\Support\Bn::tk($mine['last']['total']) }}</p>
                    <ul>@foreach(array_slice($mine['last']['cart'], 0, 5) as $l)<li>{{ $l['title'] }} <small>× @bn($l['quantity'])</small></li>@endforeach</ul>
                    @if($mine['last']['gone'])<p class="sf-gone">@bn($mine['last']['gone'])টি এখন পাওয়া যাচ্ছে না, বাদ থাকবে।</p>@endif
                    <button type="button" class="btn btn-primary" data-sf-addall="{{ $J($mine['last']['cart']) }}">সব কার্টে নিন</button>
                </section>
            @endif
            @foreach($mine['lists'] as $l)
                <section class="sf-minebox" id="list{{ $l['id'] }}"><h3>{{ $l['name'] }}</h3>
                    <p>@bn(count($l['cart']))টি পণ্য · এখনকার দামে {{ \App\Support\Bn::tk($l['total']) }}</p>
                    <ul>@foreach(array_slice($l['cart'], 0, 6) as $i)<li>{{ $i['title'] }} <small>× @bn($i['quantity'])</small></li>@endforeach</ul>
                    @if($l['gone'])<p class="sf-gone">এখন নেই: {{ implode(', ', array_slice($l['gone'], 0, 4)) }}</p>@endif
                    @if($l['cart'])<button type="button" class="btn btn-primary" data-sf-addall="{{ $J($l['cart']) }}">সব কার্টে নিন</button>@endif
                    <form method="POST" action="{{ route('lists.update', $l['id']) }}" class="sf-every">@csrf @method('PUT')
                        <label>মনে করিয়ে দিন<select name="every_days" class="form-select" onchange="this.form.submit()"><option value="0">দরকার নেই</option>@foreach($every as $d => $w)<option value="{{ $d }}" @selected($l['every'] === $d)>{{ $w }}</option>@endforeach</select></label>
                        @if($l['next'])<small>পরেরবার {{ \App\Support\Bn::date($l['next']) }}, ই-মেইলে</small>@endif
                    </form>
                    <form method="POST" action="{{ route('lists.destroy', $l['id']) }}" onsubmit="return confirm('তালিকাটি মুছে ফেলবেন?')">@csrf @method('DELETE')<button class="sf-link">তালিকা মুছুন</button></form>
                </section>
            @endforeach
            <form method="POST" action="{{ route('lists.store') }}" class="sf-minebox" data-sf-savelist><h3>এখনকার কার্ট তালিকা করে রাখুন</h3>@csrf
                <input type="hidden" name="items" value="[]">
                <label>তালিকার নাম<input type="text" name="name" class="form-control" maxlength="80" placeholder="মাসের বাজার"></label>
                <label>মনে করিয়ে দিন<select name="every_days" class="form-select"><option value="0">দরকার নেই</option>@foreach($every as $d => $w)<option value="{{ $d }}">{{ $w }}</option>@endforeach</select></label>
                <button class="btn btn-primary">তালিকা রাখুন</button><small>নিজে থেকে কোনো অর্ডার যায় না।</small>
            </form>
        @endif
    </div>
</div>
