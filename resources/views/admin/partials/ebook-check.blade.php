{{-- What the editor looks at before approving an e-book: the files, what the check found, and what the author changed. --}}
@php
    $draft = $ebook->draft();
    $changes = \App\Support\EbookRevision::changes($ebook);
    $q = $ebook->pending_changes ? ['pending' => 1] : [];
@endphp
<div class="modal fade text-start" id="checkModal{{ $ebook->id }}" tabindex="-1" aria-labelledby="checkTitle{{ $ebook->id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold" id="checkTitle{{ $ebook->id }}">{{ $draft->title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="বন্ধ করুন"></button>
            </div>
            <div class="modal-body">
                @if($changes)
                    <p class="fw-bold mb-2">লেখক যা বদলেছেন (এখনো পাঠক দেখছেন না)</p>
                    <div class="table-responsive"><table class="table table-sm align-top">
                        <thead><tr><th>ঘর</th><th>এখন আছে</th><th>নতুন</th></tr></thead>
                        <tbody>@foreach($changes as $c)<tr><th scope="row">{{ $c['label'] }}</th><td class="text-break">{{ $c['now'] }}</td><td class="text-break fw-bold">{{ $c['new'] }}</td></tr>@endforeach</tbody>
                    </table></div>
                @elseif($ebook->is_active)
                    <p>বইটি চালু আছে। লেখক কিছু না বদলে আবার জমা দিয়েছেন।</p>
                @endif
                <p class="fw-bold mb-2">ফাইল</p>
                @foreach(['main' => 'file_path', 'epub' => 'epub_file_path', 'sample' => 'sample_file_path'] as $w => $f)
                    @continue(!$draft->{$f})
                    @php $p = \App\Support\EbookShop::path($draft->{$f}); $r = $p ? \App\Support\EbookUpload::inspect($p) : null; @endphp
                    <div class="border rounded-3 p-2 mb-2">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span><strong>{{ \App\Support\EbookRevision::LABELS[$f] }}</strong>
                                {{ $p ? strtoupper((string) $r['kind']) . ', ' . \App\Support\EbookUpload::size((int) filesize($p)) . (!empty($r['meta']['pages']) ? ', প্রায় ' . \App\Support\Bn::num($r['meta']['pages']) . ' পৃষ্ঠা' : '') : 'সার্ভারে নেই' }}</span>
                            @if($p)<a class="btn btn-sm btn-primary fw-bold" href="{{ route('admin.ebooks.file', [$ebook->id, $w] + $q) }}">খুলে দেখুন</a>@endif
                        </div>
                        @foreach($r['errors'] ?? [] as $t)<div class="text-danger small fw-bold mt-1">{{ $t }}</div>@endforeach
                        @foreach($r['warnings'] ?? [] as $t)<div class="text-warning-emphasis small mt-1">{{ $t }}</div>@endforeach
                    </div>
                @endforeach
                @if(!$draft->file_path && !$draft->epub_file_path)<p class="text-danger fw-bold">কোনো ফাইল নেই। অনুমোদন দেওয়া যাবে না।</p>@endif
                @if($draft->category && !$draft->category->is_active)<p class="mb-1">বিষয় “{{ $draft->category->name }}” লেখকের যোগ করা, এখনো চালু হয়নি। <a href="{{ route('admin.categories', ['search' => $draft->category->name]) }}">বিষয়ের তালিকা</a></p>@endif
                <p class="small text-muted mb-0">{{ $ebook->terms_agreed_at ? 'শর্তে সম্মতি: ' . \App\Support\Bn::date($ebook->terms_agreed_at, true) : 'শর্তে সম্মতির তারিখ রাখা নেই (আগের জমা, বা অ্যাডমিনের তোলা বই)।' }}</p>
            </div>
        </div>
    </div>
</div>
