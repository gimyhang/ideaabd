{{--
    Review state of one book in the admin list. The page script (renderReviewState in admin/books.blade.php)
    draws exactly the same markup after an approve / reject / pending action, so both always look alike.

    @param int         $bookId
    @param string      $status  pending | approved | rejected
    @param string|null $reason  rejection reason
--}}
@if($status === 'pending')
    <span class="bk-state is-wait"><span class="bk-dot is-pulse" aria-hidden="true"></span>অপেক্ষমাণ</span>
    <button type="button" class="bk-mini is-ok" onclick="ajaxApproveBook({{ $bookId }})" title="অনুমোদন করে প্রকাশ">অনুমোদন</button>
    <button type="button" class="bk-mini is-bad" onclick="openBookRejectModal({{ $bookId }})" title="ফেরত দিন বা বদলাতে বলুন">বাতিল করুন</button>
@elseif($status === 'rejected')
    <span class="bk-state is-bad" title="{{ $reason ?: 'Rejected' }}"><span class="bk-dot" aria-hidden="true"></span>বাতিল হয়েছে</span>
    <button type="button" class="bk-mini is-ok" onclick="ajaxApproveBook({{ $bookId }})" title="অনুমোদন করে প্রকাশ">অনুমোদন</button>
@else
    <div class="dropdown">
        <button type="button" class="bk-state is-ok dropdown-toggle" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="পর্যালোচনা: অনুমোদিত">
            <span class="bk-dot" aria-hidden="true"></span>অনুমোদিত
        </button>
        <ul class="dropdown-menu dropdown-menu-end bk-dd">
            <li><button type="button" class="dropdown-item" onclick="ajaxApproveBook({{ $bookId }})">Approve &amp; make live</button></li>
            <li><button type="button" class="dropdown-item" onclick="ajaxSetBookPending({{ $bookId }})">অপেক্ষায় রাখুন</button></li>
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item text-danger" onclick="openBookRejectModal({{ $bookId }})">ফেরত দিন বা বদলাতে বলুন</button></li>
        </ul>
    </div>
@endif
