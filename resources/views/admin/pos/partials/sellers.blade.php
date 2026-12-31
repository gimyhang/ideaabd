{{-- Who sold what today: at the counter, and on their own bills. Sent back with every sale (PosAdminController::live). --}}
@if($people)
    <header class="ps-sales__head"><div><h2>{{ auth()->user()?->role === 'seller' ? 'আজ আমার বিক্রি' : 'আজ সেলারদের বিক্রি' }}</h2></div></header>
    <div class="table-responsive">
        <table class="ps-table">
            <thead><tr><th>সেলার</th><th class="text-end">কাউন্টারে</th><th class="text-end">নিজের বিলে</th><th class="text-end">মোট</th></tr></thead>
            <tbody>
                @foreach($people as $p)
                    <tr>
                        <td>@if($links)<a href="{{ route('subadmin.dashboard', ['seller_id' => $p['id']]) }}" class="ps-sale__name">{{ $p['name'] }}</a>@else<span class="ps-sale__name">{{ $p['name'] }}</span>@endif</td>
                        <td class="text-end">৳@bn($p['counter'])<div class="ps-sale__sub">@bn($p['counter_bills'])টি বিল</div></td>
                        <td class="text-end">৳@bn($p['own'])<div class="ps-sale__sub">@bn($p['own_bills'])টি বিল</div></td>
                        <td class="text-end ps-sale__amt">৳@bn($p['counter'] + $p['own'])</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
