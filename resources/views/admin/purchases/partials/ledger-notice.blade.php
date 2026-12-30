@if(session('paid_voucher'))
    <div class="sl-done no-print"><span>ভাউচার তৈরি আছে।</span> <a class="btn btn-light btn-sm" href="{{ route('admin.purchases.payments.voucher', session('paid_voucher')) }}">ভাউচার দেখুন ও ছাপুন</a></div>
@endif
@if($f['turned'])
    <p class="sl-hint no-print">শুরুর তারিখ শেষের পরে ছিল, উল্টে নেওয়া হয়েছে।</p>
@endif
