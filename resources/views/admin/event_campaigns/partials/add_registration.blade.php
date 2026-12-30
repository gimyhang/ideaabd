{{-- A registration typed in by the office. Needs $campaign, $money, $isWriter, $isLibrary, $isScholarship. --}}
@php
    $in = fn (string $name, string $label, string $w = 'col-sm-6', string $more = '') => '<div class="' . $w . '"><label class="form-label" for="ad_' . $name . '">' . e($label) . '</label><input class="form-control" id="ad_' . $name . '" name="' . $name . '" ' . $more . '></div>';
    $cats = array_values(array_filter((array) ($campaign->form_settings['categories'] ?? []), 'is_string'));
    if ($isWriter && !$cats) {
        $cats = ['কবি', 'কথাসাহিত্যিক', 'গল্পকার', 'ছড়াকার', 'প্রাবন্ধিক', 'গবেষক', 'অনুবাদক', 'লিটিলম্যাগাজিন সম্পাদক', 'প্রকাশক', 'অন্যান্য'];
    }
@endphp
<div class="modal fade" id="cpAdd" tabindex="-1" aria-labelledby="cpAddHead" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <form class="modal-content cp-win" action="{{ route('admin.event-campaigns.registrations.store', $campaign->id) }}" method="POST" enctype="multipart/form-data" data-cp-form="add">
            @csrf
            <div class="modal-header"><div><h2 class="modal-title" id="cpAddHead">নতুন নিবন্ধন</h2><small>নাম আর মোবাইল দিলেই হয়, বাকিটা পরেও লেখা যাবে</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button></div>
            <div class="modal-body">
                <fieldset><legend>পরিচয়</legend>
                    <div class="row g-2">
                        {!! $in('name', $isLibrary ? 'যোগাযোগের ব্যক্তি' : 'নাম', 'col-sm-6', 'required maxlength="255"') !!}
                        {!! $in('phone', 'মোবাইল', 'col-sm-6', 'required inputmode="tel" maxlength="30" placeholder="01XXXXXXXXX"') !!}
                        {!! $in('email', 'ই-মেইল', 'col-sm-6', 'type="email" maxlength="255"') !!}
                        @if($isLibrary){!! $in('institution_or_org', 'পাঠাগারের নাম', 'col-sm-6', 'required maxlength="255"') !!}
                        @elseif($isWriter){!! $in('pen_name', 'কলমি নাম') !!}
                        @else{!! $in('institution_or_org', 'প্রতিষ্ঠান / সংগঠন') !!}@endif
                    </div>
                    <div class="cp-pick">
                        <span class="cp-pick__img" id="adPhoto"><i class="fa-solid fa-user" aria-hidden="true"></i></span>
                        <div><label class="form-label" for="adPhotoFile">ছবি</label><input class="form-control" type="file" id="adPhotoFile" name="photo" accept="image/jpeg,image/png,image/webp,image/avif" data-crop="adPhoto"><input type="hidden" name="cropped_photo_data"></div>
                    </div>
                </fieldset>
                <fieldset><legend>ঠিকানা</legend>
                    <div class="row g-2">
                        <div class="col-sm-4"><label class="form-label" for="adDiv">বিভাগ</label><select class="form-select" id="adDiv" name="division" data-div-for="adDist"><option value="">বেছে নিন</option>@foreach(\App\Support\BangladeshGeo::DIVISIONS as $dv => $list)<option>{{ $dv }}</option>@endforeach</select></div>
                        <div class="col-sm-4"><label class="form-label" for="adDist">জেলা</label><input class="form-control" id="adDist" name="district" list="cpDistricts" autocomplete="off"></div>
                        {!! $in('thana', 'উপজেলা / থানা', 'col-sm-4') !!}
                        {!! $in('address', 'পূর্ণ ঠিকানা', 'col-12', 'maxlength="500"') !!}
                    </div>
                </fieldset>
                @if($cats || $isWriter)
                    <fieldset><legend>{{ $isWriter ? 'লেখালেখি' : 'ধরন' }}</legend>
                        <div class="row g-2">
                            <div class="col-sm-6"><label class="form-label" for="adCat">ক্যাটাগরি</label><select class="form-select" id="adCat" name="{{ $isLibrary ? 'form_data[library_type]' : 'author_category' }}"><option value="">বেছে নিন</option>@foreach($cats as $c)<option>{{ $c }}</option>@endforeach</select></div>
                            @if($isWriter){!! $in('published_books_count', 'প্রকাশিত বই') !!}{!! $in('magazine_name', 'পত্রিকার নাম') !!}{!! $in('magazine_issue_count', 'প্রকাশিত সংখ্যা') !!}@endif
                        </div>
                    </fieldset>
                @endif
                <fieldset><legend>অবস্থা{{ $money ? ' ও পেমেন্ট' : '' }}</legend>
                    <div class="row g-2">
                        <div class="col-sm-6"><label class="form-label" for="adSt">নিবন্ধনের অবস্থা</label><select class="form-select" id="adSt" name="status"><option value="confirmed">অনুমোদিত</option><option value="pending">অপেক্ষমাণ</option></select></div>
                        @if($money)
                            {!! $in('amount_paid', 'জমা (৳)', 'col-sm-6', 'type="number" min="0" step="any" inputmode="decimal"') !!}
                            <div class="col-sm-6"><label class="form-label" for="adPay">পেমেন্ট</label><select class="form-select" id="adPay" name="payment_status">@foreach(['pending' => 'যাচাই বাকি', 'verified' => 'যাচাই করা', 'waived' => 'মাফ'] as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                            {!! $in('transaction_id', 'লেনদেন নম্বর') !!}
                        @endif
                        {!! $in('admin_notes', 'নিজেদের নোট', 'col-12', 'maxlength="2000"') !!}
                    </div>
                    @if($campaign->isFull())<label class="cp-check"><input class="form-check-input" type="checkbox" name="over_limit" value="1"> আসন পূর্ণ হলেও যোগ করুন</label>@endif
                </fieldset>
                <p class="cp-err" role="alert" hidden></p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-primary">নিবন্ধন যোগ করুন</button></div>
        </form>
    </div>
</div>
