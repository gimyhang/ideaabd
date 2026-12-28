{{-- New e-book and editing one. $live: the book on sale (null: new); $ebook: the same with the author's waiting changes. --}}
@extends('author.layout')

@section('title', $ebook ? 'ই-বুক সম্পাদনা — ' . $ebook->title : 'নতুন ই-বুক — লেখক পোর্টাল')
@section('heading', $ebook ? 'ই-বুক সম্পাদনা' : 'নতুন ই-বুক')

@push('styles')
<link rel="stylesheet" href="{{ \App\Support\AssetBundle::versioned('css/ebook-upload.css') }}">
@endpush

@php
    $val = fn (string $k, $or = null) => old($k, $ebook?->{$k} ?? $or);
    $share = $live ? (float) $live->getRoyaltyPercentage() : 50.0;
    $limit = (int) $val('preview_page_limit', \App\Support\SiteSetting::ebookPreviewLimit());
@endphp

@section('content')
<form action="{{ $ebook ? route('author.ebooks.update', $ebook->id) : route('author.ebooks.store') }}" method="POST" enctype="multipart/form-data" id="ebookForm" class="up-form"
      data-upload="{{ route('author.ebook-upload', [], false) }}" data-pdf="{{ asset('vendor/reader/pdf.min.js') }}" data-pdf-worker="{{ asset('vendor/reader/pdf.worker.min.js') }}">
    @csrf
    @if($ebook) @method('PUT') @endif

    @if($errors->any())
        <div class="up-alert is-bad" role="alert"><strong>কয়েকটি ঘর ঠিক করতে হবে।</strong> আপলোড করা ফাইল থেকে গেছে, আবার দিতে হবে না।
            <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif
    @if($live && $live->mod_status === 'rejected')
        <div class="up-alert is-bad"><strong>{{ $live->is_active ? 'বদলটি নেওয়া হয়নি।' : 'সংশোধন দরকার।' }}</strong> {{ $live->rejection_reason }}</div>
    @endif
    @if($guarded)
        <div class="up-alert"><strong>বইটি পাঠকের কাছে আছে।</strong> এখানে যা বদলাবেন, অ্যাডমিন অনুমোদন দেওয়ার পর তা দেখা যাবে। ততক্ষণ আগের সংস্করণ চলবে।</div>
    @endif

    <div class="up-cols">
        <div>
            <section class="up-card">
                <h2>বইয়ের ফাইল</h2>
                @include('partials.ebook-upload-box', ['field' => 'file_path', 'label' => 'মূল ফাইল (PDF বা EPUB)', 'icon' => 'fa-book', 'needed' => true, 'current' => $ebook?->file_path, 'hint' => 'EPUB হলে মোবাইলে পড়া সহজ হয়। ফাইল থেকে নাম, পৃষ্ঠা ও ISBN নিজে থেকে বসবে।'])
                <div class="up-two">
                    @include('partials.ebook-upload-box', ['field' => 'epub_file_path', 'label' => 'আলাদা EPUB', 'icon' => 'fa-mobile-screen', 'current' => $ebook?->epub_file_path, 'removable' => true, 'hint' => 'মূল ফাইল PDF হলে সঙ্গে EPUB দিতে পারেন। না দিলেও চলে।'])
                    @include('partials.ebook-upload-box', ['field' => 'sample_file_path', 'label' => 'নমুনা (ফ্রি অংশ)', 'icon' => 'fa-eye', 'current' => $ebook?->sample_file_path, 'removable' => true, 'hint' => 'খালি রাখলে বইয়ের শুরু থেকে নিজে তৈরি হবে।'])
                </div>
                <div class="up-field up-field--short">
                    <label for="f-preview_page_limit">নমুনায় সর্বোচ্চ কত পৃষ্ঠা</label>
                    <input type="number" min="1" max="100" id="f-preview_page_limit" name="preview_page_limit" value="{{ $limit }}" inputmode="numeric">
                    <small>পুরো বইয়ের ১৫%-এর বেশি কখনো দেখানো হয় না।</small>
                </div>
            </section>

            <section class="up-card">
                <h2>বইয়ের পরিচয়</h2>
                <div class="up-field"><label for="f-title">বইয়ের নাম <b class="up-star">*</b></label>
                    <input type="text" id="f-title" name="title" value="{{ $val('title') }}" maxlength="255" required></div>
                <div class="up-field"><label for="f-subtitle">উপশিরোনাম</label>
                    <input type="text" id="f-subtitle" name="subtitle" value="{{ $val('subtitle') }}" maxlength="255"></div>
                <div class="up-two">
                    <div class="up-field"><label for="f-category_id">বিষয় <b class="up-star">*</b></label>
                        <select id="f-category_id" name="category_id" required>
                            <option value="">বেছে নিন</option>
                            @foreach($categories as $cat)<option value="{{ $cat->id }}" @selected((int) $val('category_id') === $cat->id)>{{ $cat->name }}</option>@endforeach
                        </select>
                        <details class="up-new"><summary>তালিকায় নেই?</summary>
                            <div class="up-row"><input type="text" id="newCategory" maxlength="100" aria-label="নতুন বিষয়ের নাম" placeholder="বিষয়ের নাম লিখুন">
                                <button type="button" class="up-key" id="addCategory" data-url="{{ route('author.categories.quick-store', [], false) }}">যোগ করুন</button></div>
                            <small id="categorySay" role="status"></small></details>
                    </div>
                    <div class="up-field"><label for="f-publisher_id">প্রকাশক</label>
                        <select id="f-publisher_id" name="publisher_id">
                            <option value="">আইডিয়া প্রকাশন</option>
                            @foreach($publishers as $pub)<option value="{{ $pub->id }}" @selected((int) $val('publisher_id') === $pub->id)>{{ $pub->name }}</option>@endforeach
                        </select></div>
                    <div class="up-field"><label for="f-isbn">ISBN</label>
                        <input type="text" id="f-isbn" name="isbn" value="{{ $val('isbn') }}" maxlength="50" placeholder="978-984-..."></div>
                    <div class="up-field"><label for="f-pages">মোট পৃষ্ঠা</label>
                        <input type="number" min="0" id="f-pages" name="pages" value="{{ $val('pages') ?: '' }}" inputmode="numeric">
                        <small>খালি রাখলে ফাইল থেকে বসবে।</small></div>
                </div>
                <div class="up-field"><label for="f-description">বইটি কী নিয়ে <b class="up-star">*</b></label>
                    <textarea id="f-description" name="description" rows="6" required minlength="20" maxlength="20000">{{ $val('description') }}</textarea></div>
            </section>
        </div>

        <aside>
            <section class="up-card">
                <h2>কভার</h2>
                <div class="up-cover"><img id="coverShow" src="{{ $ebook?->cover_url }}" alt="" @if(!$ebook?->cover_url) hidden @endif><span>{{ $val('title', 'কভার') ?: 'কভার' }}</span></div>
                @include('partials.ebook-upload-box', ['field' => 'cover_image', 'label' => $ebook ? 'কভার বদলান' : 'কভারের ছবি', 'icon' => 'fa-image', 'current' => $ebook?->cover_image, 'hint' => $ebook ? '' : 'না দিলে EPUB-এর ভেতরের কভার বসবে। সেটিও না থাকলে নাম দিয়ে তৈরি হবে।'])
            </section>
            <section class="up-card">
                <h2>দাম</h2>
                <div class="up-field"><label for="f-price">বিক্রির দাম (টাকা) <b class="up-star">*</b></label>
                    <input type="number" step="0.01" min="0" id="f-price" name="price" value="{{ $val('price') }}" required inputmode="decimal" data-share="{{ $share }}">
                    <small>ফ্রি বই হলে ০ লিখুন।</small></div>
                <p class="up-share">প্রতি কপিতে আপনি পাবেন <strong id="myShare">৳০</strong> <small>(@bn($share)%)</small></p>
                @if($live?->discount_price !== null || $live?->is_preorder)
                    <small>অ্যাডমিনের দেওয়া {{ implode(' ও ', array_filter([$live->discount_price !== null ? 'ছাড়ের দাম' : '', $live->is_preorder ? 'প্রি-অর্ডারের তারিখ' : ''])) }} আগের মতোই থাকবে।</small>
                @endif
            </section>
            <section class="up-card">
                @unless($ebook)
                    <label class="up-agree"><input type="checkbox" name="terms_agree" value="1" required @checked(old('terms_agree'))> <span>বইটির স্বত্ব আমার, এবং প্রকাশনার শর্তে আমি রাজি। <b class="up-star">*</b></span></label>
                @endunless
                <p class="up-say" id="formSay" role="status"></p>
                <button type="submit" class="up-key up-key--go" id="ebookSend"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> <span>{{ $ebook ? 'বদল জমা দিন' : 'বই জমা দিন' }}</span></button>
                <a href="{{ route('author.ebooks.index') }}" class="up-key up-key--wide">ফিরে যান</a>
            </section>
        </aside>
    </div>
</form>
@endsection

@push('scripts')
<script src="{{ \App\Support\AssetBundle::versioned('js/ebook-upload.js') }}"></script>
@endpush
