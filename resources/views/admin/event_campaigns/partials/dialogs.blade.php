{{-- One person's windows, fetched when a button in the row is pressed. Needs $campaign, $reg, $conflict. --}}
@php
    use App\Models\EventRegistration as ER;
    use App\Support\Bn;
    $fd = $reg->form_data ?? [];
    $isScholarship = $campaign->isScholarship();
    $isLibrary = $campaign->isLibrary();
    $isWriter = $campaign->isWriter();
    $money = \App\Support\CampaignTable::hasMoney($campaign);
    $canManage = auth()->user()?->hasPermission('users.manage') ?? false;
    $photoSrc = $reg->photoUrl();
    $title = $reg->displayName();
    $rt = 'admin.event-campaigns.registrations.';
    $val = function (string ...$keys) use ($fd) {
        foreach ($keys as $k) {
            $v = $fd[$k] ?? null;
            $v = is_array($v) ? implode(', ', array_filter($v, 'is_scalar')) : trim((string) $v);
            if ($v !== '') {
                return $v;
            }
        }

        return '';
    };
    $abroad = ($fd['resident_type'] ?? '') === 'international';
    $sections = array_filter(array_map(fn ($rows) => array_filter($rows, fn ($v) => trim((string) $v) !== ''), [
        'পরিচয় ও যোগাযোগ' => [
            'পাঠাগার' => $isLibrary ? $title : '', 'নাম' => $reg->name, 'কলমি নাম' => $val('pen_name'), 'মোবাইল' => $reg->phone, 'ই-মেইল' => $reg->email,
            'প্রতিষ্ঠান / সংগঠন' => $isLibrary ? '' : ($reg->institution_or_org ?: $val('organization_name')), 'পদবি / শাখা' => $reg->designation_or_class,
        ],
        'ঠিকানা' => $abroad ? [
            'দেশ' => $val('country_name'), 'শহর / রাজ্য' => $val('state_or_city'), 'পোস্টকোড' => $val('zip_code'), 'ঠিকানা' => $val('foreign_address') ?: $reg->address,
        ] : [
            'বিভাগ' => $reg->resolved_division, 'জেলা' => $reg->resolved_district, 'উপজেলা / থানা' => $reg->resolved_thana, 'ডাকঘর' => $val('perm_post_office'), 'গ্রাম / সড়ক' => $val('perm_village'), 'পূর্ণ ঠিকানা' => $reg->address,
        ],
        'লেখালেখি' => $isLibrary ? [] : [
            'ক্যাটাগরি' => $val('author_categories', 'author_category'), 'ধারা' => $val('genres'), 'প্রকাশিত বই' => Bn::digits($val('published_books_count', 'published_book_count')), 'উল্লেখযোগ্য বই' => $val('notable_books'),
            'পত্রিকা' => $val('magazine_name'), 'প্রকাশিত সংখ্যা' => Bn::digits($val('magazine_issue_count')), 'শিল্পমাধ্যম' => $val('art_medium'),
        ],
        'পাঠাগার' => $isLibrary ? [
            'ধরন' => $val('library_type'), 'প্রতিষ্ঠার সাল' => Bn::digits($val('established_year')), 'পাঠাগারের নিবন্ধন নম্বর' => $val('reg_no'), 'সভাপতি' => trim($val('president_name') . ' ' . $val('president_phone')),
            'সম্পাদক' => trim($val('secretary_name') . ' ' . $val('secretary_phone')), 'পাঠক' => Bn::digits($val('reader_count')), 'এখন বই আছে' => Bn::digits($val('current_book_count')), 'পছন্দের বই' => $val('preferred_genres'),
        ] : [],
        'অন্যান্য উত্তর' => collect($campaign->custom_fields ?? [])->filter(fn ($f) => is_array($f) && !empty($f['name']))
            ->mapWithKeys(fn ($f) => [(string) ($f['label'] ?? $f['name']) => $val((string) $f['name'])])->all(),
        'পেমেন্ট' => $money ? ['জমা' => Bn::tk($reg->amount_paid), 'অবস্থা' => $reg->paymentLabel(), 'মাধ্যম' => $reg->payment_method, 'লেনদেন নম্বর' => $reg->transaction_id] : [],
    ]));
@endphp

@if($isScholarship)
    @include('admin.event_campaigns.partials.scholarship_preview')
    @if($canManage)
        @include('admin.event_campaigns.partials.scholarship_edit')
        <div class="modal fade" id="vivaModal{{ $reg->id }}" tabindex="-1" aria-labelledby="vivaTitle{{ $reg->id }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content cp-win" action="{{ route($rt . 'viva-evaluation', $reg->id) }}" method="POST" data-cp-form>
                    @csrf
                    <div class="modal-header">
                        <div><h2 class="modal-title" id="vivaTitle{{ $reg->id }}">ভাইভার নম্বর</h2><small>{{ $reg->registration_number }} · {{ $reg->name }}</small></div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                    </div>
                    <div class="modal-body">
                        <table class="cp-viva">
                            <thead><tr><th>বিষয়</th><th>পূর্ণ নম্বর</th><th>পেয়েছেন</th></tr></thead>
                            <tbody>
                                @foreach(['viva_attendance' => ['উপস্থিতি', 1], 'viva_documents' => ['কাগজপত্র', 2], 'viva_attire' => ['পোশাক', 10], 'viva_future_plan' => ['ভবিষ্যৎ পরিকল্পনা', 10], 'viva_reading_habit' => ['পড়ার অভ্যাস', 10], 'viva_volunteer_exp' => ['স্বেচ্ছাসেবা', 10], 'viva_iq' => ['বুদ্ধিমত্তা', 7]] as $name => [$label, $max])
                                    <tr><td><label for="{{ $name . $reg->id }}">{{ $label }}</label></td><td>{{ Bn::num($max) }}</td>
                                        <td><input type="number" id="{{ $name . $reg->id }}" name="{{ $name }}" min="0" max="{{ $max }}" step="0.5" inputmode="decimal" class="form-control" data-viva value="{{ $fd[$name] ?? '' }}"></td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><th>মোট</th><td>{{ Bn::num(50) }}</td><td data-viva-total>{{ Bn::digits((string) ($fd['viva_total'] ?? 0)) }}</td></tr></tfoot>
                        </table>
                        <label class="cp-check"><input type="checkbox" class="form-check-input" name="is_awarded" value="1" @checked($reg->status === 'selected' || !empty($fd['is_scholarship_awarded']))> বৃত্তির জন্য বাছাই</label>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-primary">নম্বর সংরক্ষণ</button></div>
                </form>
            </div>
        </div>
    @endif
@else
    <div class="modal fade" id="viewDetailsModal{{ $reg->id }}" tabindex="-1" aria-labelledby="viewTitle{{ $reg->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
            <div class="modal-content cp-win">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title" id="viewTitle{{ $reg->id }}">{{ $title }}</h2>
                        <small>{{ $reg->registration_number }} · {{ Bn::date($reg->created_at, true) }}</small>
                        @include('admin.event_campaigns.partials.status_badge')
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                </div>
                <div class="modal-body">
                    @if($conflict)
                        <div class="cp-warn">
                            <strong>মিলিয়ে দেখুন</strong>
                            <ul>
                                @if($conflict['geo_conflict'])<li>{{ $conflict['geo_conflict_details'] }}</li>@endif
                                @if($conflict['duplicate_phone'])<li>একই মোবাইল নম্বরে আরও আছে: {{ collect($conflict['other_regs_with_phone'])->map(fn ($o) => $o['reg_no'] . ' ' . $o['name'])->implode(', ') }}</li>@endif
                                @if($conflict['user_mismatch'])<li>ফরমে {{ $reg->phone }}, কিন্তু অ্যাকাউন্টে {{ $conflict['user_phone'] }}</li>@endif
                                @if($conflict['duplicate_email'])<li>একই ই-মেইলে একাধিক নিবন্ধন আছে।</li>@endif
                            </ul>
                        </div>
                    @endif
                    <div class="cp-view">
                        <div class="cp-photo">
                            @if($photoSrc)
                                <button type="button" data-cp="photo" data-src="{{ $photoSrc }}" data-name="{{ $title }}" data-no="{{ $reg->registration_number }}" title="বড় করে দেখুন"><img src="{{ $photoSrc }}" alt="{{ $title }}-এর ছবি"></button>
                                <a class="btn btn-sm btn-light" href="{{ $photoSrc }}" download="photo-{{ $reg->registration_number }}">ছবি নামান</a>
                            @else
                                <span aria-hidden="true">{{ mb_substr($title, 0, 1) }}</span><small>ছবি নেই</small>
                            @endif
                        </div>
                        <div class="cp-facts">
                            @foreach($sections as $head => $rows)
                                <section><h3>{{ $head }}</h3><dl>@foreach($rows as $label => $v)<div><dt>{{ $label }}</dt><dd>{{ $v }}</dd></div>@endforeach</dl></section>
                            @endforeach
                            @if($reg->admin_notes)<section><h3>নিজেদের নোট</h3><p>{{ $reg->admin_notes }}</p></section>@endif
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <a class="btn btn-light" href="{{ route($rt . 'print', $reg->id) }}" target="_blank" rel="noopener">প্রিন্ট</a>
                    <a class="btn btn-light" href="{{ route($rt . 'pdf', $reg->id) }}">পিডিএফ</a>
                    @if($reg->user)<a class="btn btn-light" href="{{ route('admin.users', ['search' => $reg->user->phone ?: $reg->user->email]) }}" target="_blank" rel="noopener">অ্যাকাউন্ট দেখুন</a>@endif
                    @if($canManage)<button type="button" class="btn btn-primary" data-bs-target="#editRegModal{{ $reg->id }}" data-bs-toggle="modal">সম্পাদনা</button>@endif
                </div>
            </div>
        </div>
    </div>

    @if($canManage)
        @php
            $cats = array_values(array_filter((array) ($campaign->form_settings['categories'] ?? []), 'is_string'))
                ?: ['লেখক', 'কবি', 'কথাসাহিত্যিক', 'গল্পকার', 'ছড়াকার', 'প্রাবন্ধিক', 'গবেষক', 'অনুবাদক', 'লিটিলম্যাগাজিন সম্পাদক', 'সম্পাদক', 'প্রকাশক', 'নাট্যকার', 'শিল্পী / সংস্কৃতিকর্মী', 'সংগঠক', 'অন্যান্য'];
            $cat = (string) ($fd['author_category'] ?? ($fd['author_categories'][0] ?? ''));
            $in = fn (string $name, string $label, $value, string $w = 'col-sm-6', string $more = '') => '<div class="' . $w . '"><label class="form-label" for="ed_' . $name . $reg->id . '">' . e($label) . '</label><input class="form-control" id="ed_' . $name . $reg->id . '" name="' . $name . '" value="' . e((string) $value) . '" ' . $more . '></div>';
        @endphp
        <div class="modal fade" id="editRegModal{{ $reg->id }}" tabindex="-1" aria-labelledby="editTitle{{ $reg->id }}" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <form class="modal-content cp-win" action="{{ route($rt . 'update', $reg->id) }}" method="POST" enctype="multipart/form-data" data-cp-form>
                    @csrf @method('PATCH')
                    <input type="hidden" name="send_sms" value="0">
                    <div class="modal-header">
                        <div><h2 class="modal-title" id="editTitle{{ $reg->id }}">তথ্য সম্পাদনা</h2><small>{{ $reg->registration_number }} · {{ $title }}</small></div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
                    </div>
                    <div class="modal-body">
                        <fieldset><legend>পরিচয়</legend>
                            <div class="cp-pick">
                                <span class="cp-pick__img" id="edPhoto{{ $reg->id }}">@if($photoSrc)<img src="{{ $photoSrc }}" alt="এখনকার ছবি">@else{{ mb_substr($title, 0, 1) }}@endif</span>
                                <div><label class="form-label" for="edPhotoFile{{ $reg->id }}">ছবি বদলান</label>
                                    <input class="form-control" type="file" id="edPhotoFile{{ $reg->id }}" name="photo" accept="image/jpeg,image/png,image/webp,image/avif" data-crop="edPhoto{{ $reg->id }}">
                                    <input type="hidden" name="cropped_photo_data"></div>
                                @if($photoSrc)<button type="button" class="btn btn-sm btn-light" data-cp="crop" data-crop-for="edPhotoFile{{ $reg->id }}">এই ছবিটি কাটুন</button>@endif
                            </div>
                            <div class="row g-2">
                                @if($isLibrary){!! $in('institution_or_org', 'পাঠাগারের নাম', $title, 'col-12', 'required maxlength="255"') !!}@endif
                                {!! $in('name', $isLibrary ? 'যোগাযোগের ব্যক্তি' : 'নাম', $reg->name, 'col-sm-6', 'required maxlength="255"') !!}
                                {!! $in('phone', 'মোবাইল', $reg->phone, 'col-sm-6', 'required inputmode="tel" maxlength="30"') !!}
                                {!! $in('email', 'ই-মেইল', $reg->email, 'col-sm-6', 'type="email" maxlength="255"') !!}
                                @if($isWriter){!! $in('pen_name', 'কলমি নাম', $fd['pen_name'] ?? '') !!}@else @if(!$isLibrary){!! $in('institution_or_org', 'প্রতিষ্ঠান / সংগঠন', $reg->institution_or_org) !!}@endif {!! $in('designation_or_class', 'পদবি / শ্রেণি', $reg->designation_or_class) !!}@endif
                            </div>
                            @if($reg->user && $reg->user->phone && $reg->user->phone !== $reg->phone)
                                <label class="cp-check"><input class="form-check-input" type="checkbox" name="sync_user_phone" value="1"> অ্যাকাউন্টের নম্বরও ({{ $reg->user->phone }}) এটাই করুন</label>
                            @endif
                        </fieldset>
                        <fieldset><legend>ঠিকানা</legend>
                            <div class="cp-radio" role="radiogroup" aria-label="কোথায় থাকেন">
                                <label><input type="radio" class="form-check-input" name="resident_type" value="domestic" data-abroad="0" @checked(!$abroad)> বাংলাদেশে</label>
                                <label><input type="radio" class="form-check-input" name="resident_type" value="international" data-abroad="1" @checked($abroad)> বিদেশে</label>
                            </div>
                            <div class="row g-2" data-place="0" @if($abroad) hidden @endif>
                                <div class="col-sm-4"><label class="form-label" for="edDiv{{ $reg->id }}">বিভাগ</label>
                                    <select class="form-select" id="edDiv{{ $reg->id }}" name="perm_division" data-div-for="edDist{{ $reg->id }}"><option value="">বেছে নিন</option>
                                        @foreach(\App\Support\BangladeshGeo::DIVISIONS as $dv => $list)<option @selected($reg->resolved_division === $dv)>{{ $dv }}</option>@endforeach</select></div>
                                <div class="col-sm-4"><label class="form-label" for="edDist{{ $reg->id }}">জেলা</label>
                                    <input class="form-control" id="edDist{{ $reg->id }}" name="district" list="cpDistricts" value="{{ $reg->district ?: $val('permanent_district') }}"></div>
                                {!! $in('thana', 'উপজেলা / থানা', $reg->thana ?: $val('perm_upazila'), 'col-sm-4') !!}
                                {!! $in('perm_post_office', 'ডাকঘর', $val('perm_post_office'), 'col-sm-4') !!}
                                {!! $in('perm_village', 'গ্রাম / সড়ক', $val('perm_village'), 'col-sm-8') !!}
                                {!! $in('address', 'পূর্ণ ঠিকানা', $reg->address, 'col-12', 'maxlength="500"') !!}
                            </div>
                            <div class="row g-2" data-place="1" @if(!$abroad) hidden @endif>
                                {!! $in('country_name', 'দেশ', $abroad ? $val('country_name') : '', 'col-sm-4') !!}
                                {!! $in('state_or_city', 'শহর / রাজ্য', $val('state_or_city'), 'col-sm-4') !!}
                                {!! $in('zip_code', 'পোস্টকোড', $val('zip_code'), 'col-sm-4') !!}
                                {!! $in('foreign_address', 'ঠিকানা', $val('foreign_address'), 'col-12') !!}
                            </div>
                        </fieldset>
                        @if($isWriter)
                            <fieldset><legend>লেখালেখি</legend>
                                <div class="row g-2">
                                    <div class="col-sm-6"><label class="form-label" for="edCat{{ $reg->id }}">ক্যাটাগরি</label>
                                        <select class="form-select" id="edCat{{ $reg->id }}" name="author_category">
                                            @if($cat !== '' && !in_array($cat, $cats, true))<option selected>{{ $cat }}</option>@elseif($cat === '')<option value="">বেছে নিন</option>@endif
                                            @foreach($cats as $c)<option @selected($c === $cat)>{{ $c }}</option>@endforeach</select></div>
                                    {!! $in('published_books_count', 'প্রকাশিত বই', $val('published_books_count', 'published_book_count')) !!}
                                    {!! $in('magazine_name', 'পত্রিকার নাম', $val('magazine_name')) !!}
                                    {!! $in('magazine_issue_count', 'প্রকাশিত সংখ্যা', $val('magazine_issue_count')) !!}
                                    {!! $in('notable_books', 'উল্লেখযোগ্য বই', $val('notable_books'), 'col-12') !!}
                                    {!! $in('art_medium', 'শিল্পমাধ্যম', $val('art_medium')) !!}
                                    {!! $in('organization_name', 'সংগঠন', $val('organization_name')) !!}
                                </div>
                                @if(!empty($fd['previous_magazine']['magazine_name']))<p class="cp-hint">আগে "{{ $fd['previous_magazine']['magazine_name'] }}" পত্রিকার সম্পাদক ছিলেন। আবার সম্পাদক বাছলে নামটি ফিরে আসবে।</p>@endif
                            </fieldset>
                        @elseif($isLibrary)
                            <fieldset><legend>পাঠাগার</legend>
                                <div class="row g-2">
                                    {!! $in('library_type', 'ধরন', $val('library_type'), 'col-sm-4') !!}{!! $in('established_year', 'প্রতিষ্ঠার সাল', $val('established_year'), 'col-sm-4') !!}{!! $in('reg_no', 'নিবন্ধন নম্বর', $val('reg_no'), 'col-sm-4') !!}
                                    {!! $in('president_name', 'সভাপতি', $val('president_name')) !!}{!! $in('president_phone', 'সভাপতির মোবাইল', $val('president_phone')) !!}
                                    {!! $in('secretary_name', 'সম্পাদক', $val('secretary_name')) !!}{!! $in('secretary_phone', 'সম্পাদকের মোবাইল', $val('secretary_phone')) !!}
                                    {!! $in('reader_count', 'পাঠক', $val('reader_count')) !!}{!! $in('current_book_count', 'এখন বই আছে', $val('current_book_count')) !!}
                                </div>
                            </fieldset>
                        @endif
                        <fieldset><legend>অবস্থা{{ $money ? ' ও পেমেন্ট' : '' }}</legend>
                            <div class="row g-2">
                                <div class="col-sm-6"><label class="form-label" for="edSt{{ $reg->id }}">নিবন্ধনের অবস্থা</label>
                                    <select class="form-select" id="edSt{{ $reg->id }}" name="status">
                                        @foreach(\Illuminate\Support\Arr::except(ER::STATUS_LABELS, ['approved']) as $k => $l)<option value="{{ $k }}" @selected($reg->status === $k || ($k === 'confirmed' && $reg->status === 'approved'))>{{ $l }}</option>@endforeach</select></div>
                                <div class="col-sm-6 d-flex align-items-end"><label class="cp-check"><input class="form-check-input" type="checkbox" name="send_sms" value="1"> অবস্থা বদলালে এসএমএস পাঠান</label></div>
                                @if($money)
                                    {!! $in('amount_paid', 'জমা (৳)', (float) $reg->amount_paid, 'col-sm-6', 'type="number" min="0" step="any"') !!}
                                    <div class="col-sm-6"><label class="form-label" for="edPay{{ $reg->id }}">পেমেন্ট</label>
                                        <select class="form-select" id="edPay{{ $reg->id }}" name="payment_status">
                                            @foreach(\Illuminate\Support\Arr::except(ER::PAYMENT_LABELS, ['paid']) as $k => $l)<option value="{{ $k }}" @selected($reg->payment_status === $k)>{{ $l }}</option>@endforeach</select></div>
                                    {!! $in('transaction_id', 'লেনদেন নম্বর', $reg->transaction_id) !!}{!! $in('payment_method', 'কোন মাধ্যমে', $reg->payment_method) !!}
                                @endif
                                <div class="col-12"><label class="form-label" for="edNote{{ $reg->id }}">নিজেদের নোট (আবেদনকারী দেখেন না)</label>
                                    <textarea class="form-control" id="edNote{{ $reg->id }}" name="admin_notes" rows="2" maxlength="2000">{{ $reg->admin_notes }}</textarea></div>
                            </div>
                        </fieldset>
                        <p class="cp-err" role="alert" hidden></p>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">বাতিল</button><button type="submit" class="btn btn-primary">সংরক্ষণ করুন</button></div>
                </form>
            </div>
        </div>
    @endif
@endif

@if($canManage)
    @include('admin.event_campaigns.partials.sms_modal')
@endif
