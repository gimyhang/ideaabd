{{-- Where to send the money and the TrxID: the cart page and the drawer. Filled by IdeaCart.payBox (public/js/cart-sync.js).
     $box, $trxId, $phoneId: element ids. --}}
<div id="{{ $box }}" class="pb d-none" data-paybox>
    <div data-pb="wallet">
        <ol class="pb-steps">
            <li>
                <span>আগে এই <b data-pb="title">নম্বরে</b></span>
                <span class="pb-copy"><strong data-pb="number"></strong><button type="button" data-pb-copy="number">কপি</button></span>
            </li>
            <li>
                <span><b data-pb="how">সেন্ড মানি</b> করুন</span>
                <span class="pb-copy"><strong data-pb="amount"></strong><button type="button" data-pb="copy-amount" data-pb-copy="amount">কপি</button></span>
            </li>
            <li><span>ফিরতি মেসেজের TrxID নিচে লিখুন, তারপর অর্ডার করুন</span></li>
        </ol>
    </div>
    <dl class="pb-account" data-pb="account" hidden></dl>
    <figure class="pb-qr" data-pb="qr" hidden><img alt="পেমেন্টের QR কোড" loading="lazy" width="150" height="150"><figcaption>অ্যাপ দিয়ে স্ক্যান করতে পারেন</figcaption></figure>
    <p class="pb-help" data-pb="help" hidden></p>
    <div class="pb-fields">
        <div>
            <label for="{{ $trxId }}"><span data-pb="trx-word">TrxID</span> <i data-pb="trx-star">*</i></label>
            <input type="text" id="{{ $trxId }}" name="transaction_id" class="form-control text-uppercase" maxlength="40" pattern="[A-Za-z0-9\- ]{6,40}" title="মেসেজে আসা ইংরেজি অক্ষর ও সংখ্যা, অন্তত ৬টি" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="যেমন 9J3K8L2M" value="{{ old('transaction_id') }}" disabled>
        </div>
        <div>
            <label for="{{ $phoneId }}" data-pb="phone-word">যে নম্বর থেকে পাঠালেন</label>
            <input type="tel" id="{{ $phoneId }}" name="payment_phone" class="form-control" inputmode="tel" maxlength="20" autocomplete="off" placeholder="01XXXXXXXXX" value="{{ old('payment_phone') }}" disabled>
        </div>
    </div>
</div>
