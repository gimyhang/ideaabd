{{-- ═══════════════════════════════════════════════════════════════════════════ --}}
{{-- DEDICATED TWO-COLUMN E-BOOK CREATION & EDIT FORM                            --}}
{{-- ═══════════════════════════════════════════════════════════════════════════ --}}

@push('styles')
<link rel="stylesheet" href="{{ \App\Support\AssetBundle::versioned('css/ebook-upload.css') }}">
@endpush
{{-- LEFT COLUMN: MAIN CONTENT & DIGITAL FILES (Width: ~67%) --}}
<div class="col-12 col-lg-8">
    
    {{-- CARD 1: BASIC INFORMATION & CONTRIBUTORS --}}
    <div class="adm-card bg-white rounded-4 shadow-sm border-0 p-3 p-md-4 mb-4">
        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
            <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2"><span>বিস্তারিত</span></h2>
        </div>

        <div class="row g-3">
            {{-- 1. E-Book Title --}}
            <div class="col-12 col-md-8">
                <label for="f-title" class="form-label small fw-bold text-dark mb-1">শিরোনাম <span class="text-danger">*</span></label>
                <input type="text" id="f-title" name="title" value="{{ $val('title') }}" required
                       class="form-control form-control-sm rounded-3 fw-semibold @error('title') is-invalid @enderror" oninput="updateEbookLivePreview()">
                @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            {{-- 2. ISBN / E-Book Code --}}
            <div class="col-12 col-md-4">
                <label for="f-isbn" class="form-label small fw-bold text-dark mb-1">ISBN</label>
                <input type="text" id="f-isbn" name="isbn" value="{{ $val('isbn') }}"
                       class="form-control form-control-sm rounded-3 font-monospace @error('isbn') is-invalid @enderror">
                @error('isbn')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            {{-- 3. Subtitle / Tagline --}}
            <div class="col-12">
                <label for="f-subtitle" class="form-label small fw-bold text-dark mb-1">উপশিরোনাম</label>
                <input type="text" id="f-subtitle" name="subtitle" value="{{ $val('subtitle') }}"
                       class="form-control form-control-sm rounded-3 @error('subtitle') is-invalid @enderror">
                @error('subtitle')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            {{-- 4. Category & Publisher --}}
            <div class="col-12 col-md-6">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <label for="f-category_id" class="form-label small fw-bold text-dark mb-0">বিভাগ <span class="text-danger">*</span></label>
                    <button type="button" class="btn btn-xs btn-link text-primary text-decoration-none p-0 fw-semibold" 
                            data-bs-toggle="modal" data-bs-target="#quickAddCategoryModal" style="font-size: 12px;">
                        + নতুন
                    </button>
                </div>
                <select id="f-category_id" name="category_id" required
                        class="form-select form-select-sm rounded-3 @error('category_id') is-invalid @enderror">
                    <option value="">বাছুন</option>
                    @foreach ($lookups['categories'] ?? [] as $id => $label)
                        <option value="{{ $id }}" @selected((string)$val('category_id') === (string)$id)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="col-12 col-md-6">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <label for="f-publisher_id" class="form-label small fw-bold text-dark mb-0">প্রকাশক</label>
                    <button type="button" class="btn btn-xs btn-link text-primary text-decoration-none p-0 fw-semibold" 
                            data-bs-toggle="modal" data-bs-target="#quickAddPublisherModal" style="font-size: 12px;">
                        + নতুন
                    </button>
                </div>
                <select id="f-publisher_id" name="publisher_id"
                        class="form-select form-select-sm rounded-3 @error('publisher_id') is-invalid @enderror">
                    <option value="">বাছুন</option>
                    @foreach ($lookups['publishers'] ?? [] as $id => $label)
                        <option value="{{ $id }}" @selected((string)$val('publisher_id') === (string)$id)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('publisher_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            {{-- 5. Pricing & Page Count --}}
            <div class="col-12 mt-2">
                <div class="p-3 bg-light bg-opacity-75 rounded-3 border">
                    <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom">
                        <label class="form-label small fw-bold text-dark mb-0">দাম</label>
                    </div>

                    <div class="row g-2">
                        {{-- Regular Price --}}
                        <div class="col-12 col-md-4">
                            <label for="f-price" class="form-label small fw-semibold text-dark mb-1">দাম <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white fw-bold">৳</span>
                                <input type="number" step="0.01" min="0" id="f-price" name="price" 
                                       value="{{ $val('price', 0) }}" required
                                       class="form-control rounded-end-3 font-monospace fw-semibold @error('price') is-invalid @enderror" oninput="calculateEbookDiscount()">
                            </div>
                            @error('price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        {{-- Discount Price --}}
                        <div class="col-12 col-md-4">
                            <label for="f-discount_price" class="form-label small fw-semibold text-dark mb-1">অফার</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white fw-bold text-danger">৳</span>
                                <input type="number" step="0.01" min="0" id="f-discount_price" name="discount_price" 
                                       value="{{ $val('discount_price') }}" 
                                       class="form-control rounded-end-3 font-monospace fw-semibold text-danger @error('discount_price') is-invalid @enderror" oninput="calculateEbookDiscount()">
                            </div>
                            <div id="ebookSavingsBadge" class="mt-1 d-none">
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-0.5 small fw-bold">
                                    <i class="fa-solid fa-fire me-1"></i> ছাড়: ৳<span id="ebookSavingsAmount">0</span> (<span id="ebookSavingsPercent">0</span>%)
                                </span>
                            </div>
                            @error('discount_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>

                        {{-- Page Count --}}
                        <div class="col-12 col-md-4">
                            <label for="f-pages" class="form-label small fw-semibold text-dark mb-1">পৃষ্ঠা</label>
                            <input type="number" min="0" id="f-pages" name="pages" 
                                   value="{{ $val('pages', 0) }}" 
                                   class="form-control form-control-sm rounded-3 font-monospace @error('pages') is-invalid @enderror">
                            @error('pages')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- 5.1 Royalty & Earnings Model --}}
            @php
                $isRoyaltyFree = old('is_royalty_free', $editing ? (bool) ($record->is_royalty_free ?? false) : false);
                $royaltyPct = old('royalty_percentage', $editing ? ($record->royalty_percentage ?? 50) : 50);
            @endphp
            <div class="col-12 mt-2">
                <div class="p-3 bg-light bg-opacity-75 rounded-3 border" style="border-left: 4px solid #10b981 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom">
                        <label class="form-label small fw-bold text-dark mb-0">রয়্যালটি</label>
                    </div>
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-md-6">
                            <div class="form-check form-switch p-2 bg-white rounded-3 border">
                                <input type="hidden" name="is_royalty_free" value="0">
                                <input class="form-check-input ms-0 me-2 cursor-pointer" type="checkbox" role="switch" 
                                       id="f-is_royalty_free" name="is_royalty_free" value="1" 
                                       @checked($isRoyaltyFree) onchange="toggleEbookRoyaltyInputs(this)">
                                <label class="form-check-label fw-bold text-dark small cursor-pointer" for="f-is_royalty_free">ছাড় আছে</label>
                            </div>
                        </div>

                        <div class="col-12 col-md-6" id="ebookRoyaltyPercentGroup">
                            <label for="f-royalty_percentage" class="form-label small fw-semibold text-dark mb-1">শেয়ার</label>
                            <div class="input-group input-group-sm">
                                <input type="number" step="0.5" min="0" max="100" id="f-royalty_percentage" 
                                       name="royalty_percentage" value="{{ $royaltyPct }}" 
                                       class="form-control rounded-start-3 font-monospace fw-bold @error('royalty_percentage') is-invalid @enderror">
                                <span class="input-group-text bg-white fw-bold">%</span>
                            </div>
                            @error('royalty_percentage')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- 6. Authors & Contributors (Single Section) --}}
            @php
                $curAuthorId   = old('author_id', old('author_link_id', $editing ? ($record->author_id ?? ($record->author_link_id ?? '')) : ''));
                $curAuthorName = old('author_name',  $editing ? ($record->author_name  ?? '') : '');
                $curEditor     = old('editor_name',   $editing ? ($record->editor_name   ?? '') : '');
                $curRewriter   = old('rewriter_name', $editing ? ($record->rewriter_name ?? '') : '');
                $curTranslator = old('translator_name', $editing ? ($record->translator_name ?? '') : '');
                $authorOptions = $lookups['authors'] ?? [];
            @endphp
            <div class="col-12 mt-2">
                <div class="p-3 bg-light bg-opacity-75 rounded-3 border">
                    <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom">
                        <label class="form-label small fw-bold text-dark mb-0">দল <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2.5 rounded-pill fw-semibold" 
                                data-bs-toggle="modal" data-bs-target="#quickAddAuthorModal" style="font-size: 12px;">
                            + নতুন
                        </button>
                    </div>

                    {{-- Primary Author Selection --}}
                    <div class="row g-2 mb-2.5">
                        <div class="col-12 col-md-7">
                            <label for="f-author_id" class="form-label small fw-semibold text-dark mb-1">লেখক</label>
                            <select name="author_id" id="f-author_id"
                                    class="form-select form-select-sm rounded-3 @error('author_id') is-invalid @enderror"
                                    onchange="onEbookAuthorChange(this)">
                                <option value="">বাছুন</option>
                                @foreach ($authorOptions as $aId => $aName)
                                    <option value="{{ $aId }}" @selected((string)$curAuthorId === (string)$aId || (!$curAuthorId && $curAuthorName === $aName))>
                                        {{ $aName }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="hidden" name="author_link_id" id="f-author_link_id" value="{{ $curAuthorId }}">
                            @error('author_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-5">
                            <label for="f-author_name" class="form-label small fw-semibold text-dark mb-1">নাম</label>
                            <input type="text" name="author_name" id="f-author_name"
                                   value="{{ $curAuthorName }}"
                                   class="form-control form-control-sm rounded-3 @error('author_name') is-invalid @enderror"
                                   oninput="updateEbookLivePreview()">
                            @error('author_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>

                    {{-- Editor, Rewriter & Translator Row --}}
                    <div class="row g-2 pt-2 border-top">
                        <div class="col-12 col-md-4">
                            <label for="f-editor_name" class="form-label small fw-semibold text-dark mb-1">সম্পাদক</label>
                            <input type="text" id="f-editor_name" name="editor_name" value="{{ $curEditor }}"
                                   class="form-control form-control-sm rounded-3 @error('editor_name') is-invalid @enderror">
                            @error('editor_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="f-rewriter_name" class="form-label small fw-semibold text-dark mb-1">পুনর্লেখক</label>
                            <input type="text" id="f-rewriter_name" name="rewriter_name" value="{{ $curRewriter }}"
                                   class="form-control form-control-sm rounded-3 @error('rewriter_name') is-invalid @enderror">
                            @error('rewriter_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="f-translator_name" class="form-label small fw-semibold text-dark mb-1">অনুবাদক</label>
                            <input type="text" id="f-translator_name" name="translator_name" value="{{ $curTranslator }}"
                                   class="form-control form-control-sm rounded-3 @error('translator_name') is-invalid @enderror">
                            @error('translator_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- 7. Description & Synopsis --}}
            <div class="col-12 mt-3">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <label for="f-description" class="form-label small fw-bold text-dark mb-0">বিবরণ</label>
                    <span class="text-muted small" style="font-size: 12px;">HTML ও সাজানো লেখা দেওয়া যাবে</span>
                </div>
                <textarea id="f-description" name="description" rows="7" 
                          class="form-control rounded-3 @error('description') is-invalid @enderror">{{ $val('description') }}</textarea>
                @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </div>

    {{-- CARD 2: E-BOOK FILES & DIGITAL FORMATS --}}
    <div class="adm-card bg-white rounded-4 shadow-sm border-0 p-3 p-md-4 mb-4">
        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
            <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-2"><span>ফাইল</span></h2>
        </div>

        <div class="row g-3">
            @php $open = fn ($w, $p = []) => $editing ? route('admin.ebooks.file', [$record->id, $w] + $p) : null; @endphp
            <div class="col-12">@include('partials.ebook-upload-box', ['field' => 'file_path', 'label' => 'মূল ফাইল (PDF বা EPUB)', 'icon' => 'fa-book', 'current' => $record->file_path ?? null, 'file' => $open('main')])</div>
            <div class="col-12 col-md-6">@include('partials.ebook-upload-box', ['field' => 'epub_file_path', 'label' => 'আলাদা EPUB', 'icon' => 'fa-mobile-screen', 'current' => $record->epub_file_path ?? null, 'removable' => true, 'file' => $open('epub')])</div>
            <div class="col-12 col-md-6">@include('partials.ebook-upload-box', ['field' => 'sample_file_path', 'label' => 'নমুনা (ফ্রি অংশ)', 'icon' => 'fa-eye', 'current' => $record->sample_file_path ?? null, 'removable' => true, 'file' => $open('sample'), 'hint' => 'খালি রাখলে বইয়ের শুরু থেকে তৈরি হবে।'])</div>
            @if ($editing && $record->pending_changes)
                <div class="col-12"><div class="up-alert"><strong>লেখকের একটি বদল অনুমোদনের অপেক্ষায়।</strong> এখানে সেভ করলে সেটি মুছে যায় না। <a href="{{ route('admin.ebooks', ['mod_status' => 'pending']) }}">দেখুন</a></div></div>
            @endif
        </div>
    </div>
</div>

{{-- RIGHT SIDEBAR: VISIBILITY, COVER & ACTIONS (Width: ~33%) --}}
<div class="col-12 col-lg-4">
    
    {{-- CARD 1: PUBLISH ACTIONS & STORE VISIBILITY --}}
    <div class="adm-card bg-white rounded-4 shadow-sm border-0 p-3 p-md-4 mb-4">
        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
            <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-1.5"><span>প্রকাশ করুন</span></h2>
        </div>

        {{-- Store Visibility Switch --}}
        <div class="p-3 bg-light rounded-3 border mb-3">
            <div class="form-check form-switch d-flex align-items-center justify-content-between ps-0 mb-0">
                <label class="form-check-label fw-bold text-dark small mb-0 cursor-pointer" for="f-is_active">চালু</label>
                <input type="hidden" name="is_active" value="0">
                <input class="form-check-input ms-0 cursor-pointer" type="checkbox" role="switch" id="f-is_active" 
                       name="is_active" value="1" @checked($val('is_active', true) == 1 || $val('is_active') === null)>
            </div>
        </div>

        {{-- Primary Action Button --}}
        <button type="submit" form="contentMainForm" id="btnSubmitEbookForm" 
                class="btn btn-success btn-lg w-100 rounded-pill fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2 mb-2 py-2.5">
            <i class="fa-solid fa-circle-check fs-5"></i>
            <span>সংরক্ষণ</span>
        </button>

        <a href="{{ route($spec['listRoute']) }}" class="btn btn-outline-secondary w-100 rounded-pill fw-semibold btn-sm py-2">
            বাতিল করে তালিকায় ফিরুন
        </a>
    </div>

    {{-- CARD 2: COVER IMAGE & LIVE PREVIEW --}}
    <div class="adm-card bg-white rounded-4 shadow-sm border-0 p-3 p-md-4 mb-4">
        <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
            <h2 class="h6 fw-bold mb-0 text-dark d-flex align-items-center gap-1.5"><span>প্রচ্ছদ</span></h2>
        </div>

        @php
            $rawCover = $val('cover_image');
            $existingCover = null;
            if ($rawCover) {
                $existingCover = str_starts_with($rawCover, 'http') ? $rawCover : asset('storage/' . ltrim($rawCover, '/'));
            }
        @endphp

        {{-- Interactive Preview Box --}}
        <div class="position-relative mx-auto rounded-3 overflow-hidden border shadow-xs mb-3 text-center d-flex align-items-center justify-content-center" 
             style="width: 175px; aspect-ratio: 7 / 10; background: linear-gradient(145deg, #1e293b 0%, #0f172a 100%);">
            
            <img id="ebookCoverPreviewImg" @if(!empty($existingCover)) src="{{ $existingCover }}" @endif 
                 alt="প্রচ্ছদ" class="w-100 h-100 object-fit-cover {{ $existingCover ? '' : 'd-none' }}">

            <div id="ebookCoverPlaceholder" class="w-100 h-100 d-flex flex-column justify-content-between p-3 text-start {{ $existingCover ? 'd-none' : '' }}" style="border-left: 4px solid #38bdf8;">
                <div class="d-flex justify-content-between align-items-start">
                    <span class="badge bg-primary bg-opacity-25 text-info border border-info border-opacity-25 px-1.5 py-0.5 rounded-pill" style="font-size: 12px;">ই-বুক</span>
                    <i class="fa-solid fa-bookmark text-warning opacity-75" style="font-size: 12px;"></i>
                </div>
                <div class="my-auto py-1">
                    <h6 id="mockupEbookTitle" class="fw-bold text-white mb-1" style="font-size: 0.8rem; line-height: 1.35; font-family: 'Hind Siliguri', 'Inter', sans-serif; color: #f8fafc !important;">
                        {{ $val('title') ?: 'E-Book Title' }}
                    </h6>
                    <p id="mockupEbookAuthor" class="text-white-50 small mb-0 text-truncate" style="font-size: 12px;">
                        আইডিয়া প্রকাশন
                    </p>
                </div>
                <div class="d-flex justify-content-between align-items-center pt-1.5 border-top border-secondary border-opacity-25">
                    <span class="text-white-50 small" style="font-size: 12px;">আইডিয়া ডিজিটাল</span>
                    <i class="fa-solid fa-feather-pointed text-info opacity-75" style="font-size: 12px;"></i>
                </div>
            </div>
        </div>

        {{-- File Input --}}
        <div>
            <label for="f-cover_image" class="form-label small fw-bold text-dark mb-1">প্রচ্ছদ</label>
            <input type="file" id="f-cover_image" name="cover_image" accept="image/*"
                   class="form-control form-control-sm rounded-3 @error('cover_image') is-invalid @enderror"
                   onchange="previewEbookCover(this)">
            @error('cover_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>

</div>

@push('scripts')
<script src="{{ asset('js/extracted/admin-content-ebooks_form.js') }}"></script>
<script src="{{ \App\Support\AssetBundle::versioned('js/ebook-upload.js') }}"></script>
@endpush
