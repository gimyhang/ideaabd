{{--
    Google AdSense unit. No ads on personal pages: the ad network would see (and crawl) their private URLs.
    Nothing is printed while the unit has no real slot number, and css/blog-post.css draws nothing around a unit
    until Google has filled it: readers never see an empty frame. The only label is "বিজ্ঞাপন" (AdSense policy).
    $type: sidebar | video-shorts | in-article | compact-banner | multiplex | sticky-anchor
--}}
@if(!request()->is(\App\Http\Middleware\SecurityHeaders::PRIVATE_PATHS))
@php
    $type = $type ?? 'sidebar';
    $adSettings = \App\Support\SchemaCache::has('admin_dashboard_settings')
        ? \App\Models\AdminDashboardSetting::where('key', 'advertisement_settings')->value('value')
        : null;
    $adClient = $adSettings['google_adsense_client'] ?? config('services.google_adsense.client_id', 'ca-pub-4534355865737776');
    $slotKey = str_replace('-', '_', $type);
    $adSlot = (string) ($slot ?? ($adSettings['slot_' . $slotKey] ?? config('services.google_adsense.slots.' . $slotKey, '')));
    $adFormat = $type === 'in-article' ? 'data-ad-layout="in-article" data-ad-format="fluid"' : 'data-ad-format="auto" data-full-width-responsive="true"';
@endphp
@if(ctype_digit($adSlot) && $adSlot !== '1234567890')
<div class="google-ad-container text-center">
    <span class="google-ad-label">বিজ্ঞাপন</span>
    <ins class="adsbygoogle" style="display:block" data-ad-client="{{ $adClient }}" data-ad-slot="{{ $adSlot }}" {!! $adFormat !!}></ins>
</div>

@once
    @push('scripts')
        <script>
            (function () {
                // the ad library loads after the page is drawn (layouts/app: ideaAdsLater); slots wait in the queue
                function load() {
                    if (document.querySelector('script[src*="adsbygoogle.js"]')) return;
                    var s = document.createElement('script');
                    s.async = true; s.crossOrigin = 'anonymous';
                    s.src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' + @json($adClient);
                    document.head.appendChild(s);
                }
                if (window.ideaAdsLater) window.ideaAdsLater(load); else load();
                document.addEventListener('DOMContentLoaded', function () {
                    try {
                        // one request per empty slot on the page
                        document.querySelectorAll('ins.adsbygoogle:not([data-adsbygoogle-status])').forEach(function () {
                            (window.adsbygoogle = window.adsbygoogle || []).push({});
                        });
                    } catch (e) {}
                });
            })();
        </script>
    @endpush
@endonce
@endif
@endif
