{{--
    One file of an e-book, sent in pieces by js/ebook-upload.js (without the script it is an ordinary file field).
    $field, $label, $icon, $hint; optional: $current (stored value), $removable, $needed, $file (address to open the current file)
--}}
@php
    $U = \App\Support\EbookUpload::class;
    $mb = $U::MAX_MB[$field];
    $accept = ['file_path' => '.pdf,.epub', 'epub_file_path' => '.epub', 'sample_file_path' => '.pdf,.epub', 'cover_image' => 'image/jpeg,image/png,image/webp,image/avif,image/gif'][$field];
    $wait = $U::waiting(auth()->user(), $field, old($field . '_token'));
    $current ??= null; $removable ??= false; $needed ??= false; $file ??= null; $hint ??= '';
    $curPath = $current && $field !== 'cover_image' ? \App\Support\EbookShop::path($current) : null;
@endphp
<div class="up-box @error($field) is-bad @enderror" data-up="{{ $field }}" data-max="{{ $mb }}" @if($needed && !$current) data-needed @endif>
    <div class="up-head">
        <label for="f-{{ $field }}"><i class="fa-solid {{ $icon }}" aria-hidden="true"></i> {{ $label }} @if($needed && !$current)<b class="up-star" title="দিতেই হবে">*</b>@endif</label>
        <small>সর্বোচ্চ @bn($mb) MB</small>
    </div>
    @if($hint)<p class="up-hint" id="h-{{ $field }}">{{ $hint }}</p>@endif
    @if($current && $field !== 'cover_image')
        <div class="up-now" data-up-now>
            <span><i class="fa-solid {{ $curPath ? 'fa-circle-check' : 'fa-triangle-exclamation' }}" aria-hidden="true"></i>
                {{ $curPath ? 'এখন আছে: ' . strtoupper((string) \App\Support\EbookShop::kind($curPath)) . ', ' . $U::size((int) filesize($curPath)) : 'আগের ফাইলটি সার্ভারে নেই। আবার দিন।' }}</span>
            @if($file && $curPath)<a href="{{ $file }}" class="up-key">খুলে দেখুন</a>@endif
            @if($removable)<label class="up-off"><input type="checkbox" name="remove_{{ $field }}" value="1" @checked(old('remove_' . $field))> সরিয়ে দিন</label>@endif
        </div>
    @endif
    <div class="up-drop">
        <input type="file" id="f-{{ $field }}" name="{{ $field }}" accept="{{ $accept }}" class="up-input" @if($hint) aria-describedby="h-{{ $field }}" @endif>
        <label for="f-{{ $field }}" class="up-key up-key--pri"><i class="fa-solid fa-folder-open" aria-hidden="true"></i> {{ $current ? 'নতুন ফাইল দিন' : 'ফাইল বেছে নিন' }}</label>
        <span class="up-or">বা ফাইলটি টেনে এনে এখানে ছাড়ুন</span>
    </div>
    <input type="hidden" name="{{ $field }}_token" value="{{ $wait ? old($field . '_token') : '' }}">
    <div class="up-file" data-up-file @if(!$wait) hidden @endif>
        <span class="up-name" data-up-name>{{ $wait['name'] ?? '' }}</span>
        <span class="up-size" data-up-size>{{ $wait ? $U::size((int) $wait['size']) . ', আপলোড হয়ে আছে' : '' }}</span>
        <button type="button" class="up-key" data-up-again hidden>আবার চেষ্টা</button>
        <button type="button" class="up-key up-key--bad" data-up-cancel>বাদ দিন</button>
        <div class="up-bar" data-up-bar role="progressbar" aria-label="{{ $label }} আপলোড" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $wait ? 100 : 0 }}"><i style="width: {{ $wait ? 100 : 0 }}%"></i></div>
    </div>
    <div class="up-say" data-up-say role="status">@error($field)<p class="is-bad">{{ $message }}</p>@enderror</div>
</div>
