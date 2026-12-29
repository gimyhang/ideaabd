{{-- the last change made to many products can be taken back for a day --}}
@php $undoBatch = session('undo') ?: ($lastBatch->batch ?? null); @endphp
@if($undoBatch)
    <form method="POST" action="{{ route('admin.products.undo') }}" class="pr-undo" data-confirm="শেষবার একসঙ্গে যা বদলেছেন, সব আগের অবস্থায় ফিরবে। ফেরাবেন?">
        @csrf
        <input type="hidden" name="batch" value="{{ $undoBatch }}">
        <span>{{ session('undo') ? 'বদলটি ভুল হয়ে থাকলে ফেরানো যায়।' : 'শেষ একসঙ্গে বদল: ' . \App\Support\Bn::date($lastBatch->created_at, true) }}</span>
        <button class="btn btn-outline-secondary pr-act">আগের অবস্থায় ফেরান</button>
    </form>
@endif
