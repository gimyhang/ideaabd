@extends($embed ? 'admin.books._scan_bare' : 'layouts.admin')

@section('title', 'বই চিনুন — প্রচ্ছদ, বারকোড বা নাম')
@section('heading', 'বই চিনুন')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.books') }}">Books</a></li>
    <li class="breadcrumb-item active" aria-current="page">বই চিনুন</li>
@endsection

@push('styles')
<link rel="stylesheet" href="{{ asset('css/cover-scan.css') }}?v={{ @filemtime(public_path('css/cover-scan.css')) ?: 1 }}">
@endpush

@section('content')
<div class="cs" id="coverScan"
     data-index="{{ route('admin.books.scan.index') }}"
     data-build="{{ route('admin.books.scan.build') }}"
     data-lookup="{{ route('admin.books.scan.lookup') }}"
     data-embed="{{ $embed ? '1' : '0' }}">

    <div class="cs-modes" role="tablist">
        <button type="button" class="is-on" data-mode="camera" role="tab">ক্যামেরা</button>
        <button type="button" data-mode="photo" role="tab">ছবি থেকে</button>
        <button type="button" data-mode="type" role="tab">নাম / কোড</button>
    </div>

    <div class="cs-stage" data-pane="camera">
        <div class="cs-cam" id="csCam">
            <video id="csVideo" playsinline muted autoplay></video>
            <div class="cs-frame" id="csFrame"><span></span></div>
            <div class="cs-cam-msg" id="csCamMsg">ক্যামেরা চালু হচ্ছে…</div>
        </div>
        <button type="button" class="cs-shoot" id="csShoot" aria-label="ছবি তুলুন" disabled></button>
        <p class="cs-hint">প্রচ্ছদটা ফ্রেমের ভেতরে ধরে বোতাম চাপুন। বারকোড দেখালে নিজেই ধরবে।</p>
    </div>

    <div class="cs-stage" data-pane="photo" hidden>
        <label class="cs-drop" id="csDrop">
            <input type="file" accept="image/*" capture="environment" id="csFile" hidden>
            <img id="csPreview" alt="" hidden>
            <span id="csDropText">প্রচ্ছদের ছবি বেছে নিন বা এখানে ছাড়ুন</span>
        </label>
    </div>

    <div class="cs-stage" data-pane="type" hidden>
        <form class="cs-type" id="csTypeForm">
            <input type="search" id="csQuery" class="form-control" placeholder="বইয়ের নাম, লেখক, ISBN বা কোড" autocomplete="off">
            <button type="submit" class="btn btn-dark">খুঁজুন</button>
        </form>
    </div>

    <div class="cs-status" id="csStatus" hidden></div>
    <div class="cs-results" id="csResults" aria-live="polite"></div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/cover-scan.js') }}?v={{ @filemtime(public_path('js/cover-scan.js')) ?: 1 }}" defer></script>
@endpush
