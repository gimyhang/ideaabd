{{-- copies of a stall (FairStall::copies): the same figures for the administrator and the seller --}}
@once<link rel="stylesheet" href="{{ asset('css/fair-stalls.css') }}?v={{ @filemtime(public_path('css/fair-stalls.css')) }}">@endonce
<section class="fs-copies" id="stallCopies" aria-label="স্টলের কপি">
    @foreach(['came' => 'মোট এসেছে', 'sold' => 'বিক্রি', 'here' => 'এখন আছে'] as $k => $label)
        <div class="is-{{ $k }}"><span>{{ $label }}</span><b>@bn($copies['all'][$k]) <small>কপি</small></b>
            @if($copies['own']['came'] && $copies['other']['came'])<em>আইডিয়া @bn($copies['own'][$k]) · অন্য @bn($copies['other'][$k])</em>@endif</div>
    @endforeach
</section>
