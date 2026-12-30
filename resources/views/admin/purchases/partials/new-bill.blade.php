{{-- "New purchase": one key, every kind of bill --}}
<div class="dropdown">
    <button class="btn btn-success dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">নতুন ক্রয়</button>
    <ul class="dropdown-menu dropdown-menu-end">
        @if($shop ?? false)
            @foreach(\App\Http\Controllers\Admin\ItemPurchaseController::TYPES as $k => $v)<li><a class="dropdown-item" href="{{ route('admin.purchases.' . $k) }}">{{ $v }}</a></li>@endforeach
        @else
            <li><a class="dropdown-item" href="{{ route('admin.purchases.create', ['type' => 'books']) }}">বই</a></li>
            <li><a class="dropdown-item" href="{{ route('admin.purchases.create', ['type' => 'raw_materials']) }}">কাগজ ও ছাপা</a></li>
            @foreach(\App\Http\Controllers\Admin\ItemPurchaseController::TYPES as $k => $v)<li><a class="dropdown-item" href="{{ route('admin.purchases.' . $k) }}">{{ $v }}</a></li>@endforeach
            <li><a class="dropdown-item" href="{{ route('admin.purchases.create', ['type' => 'other']) }}">অন্যান্য</a></li>
        @endif
    </ul>
</div>
