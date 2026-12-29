{{-- Call, WhatsApp or SMS a customer about what they owe. The seller's own phone sends it; the site sends nothing. $name, $phone, $due: float --}}
@php
    $digits = preg_replace('/\D/', '', \App\Support\Bn::latin((string) $phone));
    $local = preg_match('/^(?:88)?(01\d{9})$/', $digits, $m) ? $m[1] : null;
    $shopName = \App\Support\SiteSetting::siteName();
    $text = trim("আসসালামু আলাইকুম" . ($name ? " {$name}" : '')) . '। ' . $shopName . ' থেকে নেওয়া বইয়ের ৳' . \App\Support\Bn::num($due, fmod($due, 1) ? 2 : 0) . ' বাকি আছে। সুবিধামতো পরিশোধ করলে কৃতজ্ঞ থাকব।';
@endphp
@if($digits !== '')
    <span class="sb-remind align-self-start">
        <a href="tel:{{ $local ?? $digits }}">কল</a>
        @if($local && $due > 0)
            <a href="https://wa.me/88{{ $local }}?text={{ rawurlencode($text) }}" target="_blank" rel="noopener noreferrer">হোয়াটসঅ্যাপ</a>
            <a href="sms:+88{{ $local }}?body={{ rawurlencode($text) }}">এসএমএস</a>
        @endif
    </span>
@endif
