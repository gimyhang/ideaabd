@php
    $featureGroups = \App\Support\AdminNavigation::groups(auth()->user(), actionsOnly: true);
    $featureCount = array_sum(array_map('count', $featureGroups));
@endphp

@if ($featureCount)
<section class="feature-directory is-collapsed d-print-none" aria-labelledby="feature-directory-title" data-feature-directory>
    <header class="feature-directory__header">
        <div class="feature-directory__title">
            <i class="fa-solid fa-grip feature-directory__mark" aria-hidden="true"></i>
            <div>
                <h2 id="feature-directory-title">নতুন কাজ শুরু করুন</h2>
                <span>{{ \App\Support\Bn::num($featureCount) }}টি কাজ এক চাপে</span>
            </div>
        </div>
        <label class="feature-search" hidden>
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" aria-label="কাজ খুঁজুন" placeholder="কাজ খুঁজুন" autocomplete="off">
        </label>
        <button type="button" class="feature-directory__toggle" aria-expanded="false" aria-controls="featureDirectoryBody">
            <span>সব কাজ দেখুন</span> <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
        </button>
    </header>
    <nav class="feature-filters" aria-label="কাজের ধরন" hidden>
        @foreach ($featureGroups as $group => $items)
            <button type="button" data-feature-group="{{ $group ?: 'General' }}" aria-controls="feature-group-{{ $group ?: 'General' }}" aria-pressed="false">
                {{ \App\Support\AdminNavigation::label($group ?: 'General') }}
            </button>
        @endforeach
    </nav>
    <div class="feature-directory__body" id="featureDirectoryBody">
        @foreach ($featureGroups as $group => $items)
            @php $groupLabel = \App\Support\AdminNavigation::label($group ?: 'General'); @endphp
            <section class="feature-section" data-feature-group="{{ $group ?: 'General' }}" id="feature-group-{{ $group ?: 'General' }}">
                <h3>{{ $groupLabel }}</h3>
                <div class="feature-grid">
                    @foreach ($items as $item)
                        <a class="feature-tile" href="{{ $item['url'] ?? route($item['route'], $item['params'] ?? []) }}"
                           data-feature-keywords="{{ $group }} {{ $groupLabel }} {{ $item['label'] }} {{ $item['route'] }}"
                           @isset($item['target']) target="{{ $item['target'] }}" rel="noopener" @endisset>
                            <i class="fa-solid fa-{{ $item['icon'] }}" aria-hidden="true"></i>
                            <span>{{ \App\Support\AdminNavigation::label($item['label']) }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
        <p class="m-0" role="status" data-feature-empty hidden>এই নামে কোনো কাজ পাওয়া যায়নি।</p>
    </div>
</section>
@push('scripts')
    <script src="{{ asset('js/admin-feature-directory.js') }}?v={{ filemtime(public_path('js/admin-feature-directory.js')) }}" defer></script>
@endpush
@endif
