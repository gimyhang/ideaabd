@php $ic = $c->icon_details; @endphp
<li class="adm-card {{ $sub ? 'is-sub' : '' }} {{ $c->is_active ? '' : 'is-hidden' }}">
    <div class="pr-catrow">
        <span class="pr-catpic">@if($ic['type'] === 'image')<img src="{{ $ic['value'] }}" alt="">@else<i class="{{ $ic['value'] }}" aria-hidden="true"></i>@endif</span>
        <div class="flex-grow-1 min-w-0"><b>{{ $c->name }}</b><div class="pr-t-sub"><a href="{{ route('admin.products.' . $c->type, ['category_id' => $c->id]) }}">@bn($c->products_count)টি পণ্য</a>{{ $c->is_active ? '' : ' · লুকানো' }}</div></div>
        <form method="POST" action="{{ route('admin.products.categories.move', $c->id) }}" class="d-flex gap-1">@csrf
            <button name="do" value="up" class="btn btn-outline-secondary pr-act" aria-label="{{ $c->name }} উপরে তুলুন">উপরে</button><button name="do" value="down" class="btn btn-outline-secondary pr-act" aria-label="{{ $c->name }} নিচে নামান">নিচে</button><button name="do" value="toggle" class="btn btn-outline-secondary pr-act">{{ $c->is_active ? 'লুকান' : 'দেখান' }}</button>
        </form>
    </div>
    <details><summary>বদলান বা মুছুন</summary>
        <form method="POST" action="{{ route('admin.products.categories.update', $c->id) }}" enctype="multipart/form-data" class="pr-catnew">
            @csrf @method('PUT')
            <label>নাম<input type="text" name="name" class="form-control" value="{{ $c->name }}" maxlength="150" required></label>
            <label>কোনটির ভেতরে<select name="parent_id" class="form-select"><option value="">সবার উপরে</option>@foreach($top as $t)@continue($t->id === $c->id)<option value="{{ $t->id }}" @selected($c->parent_id === $t->id)>{{ $t->name }}</option>@endforeach</select></label>
            <label>দোকানে দেখানোর কথা<input type="text" name="description" class="form-control" value="{{ $c->description }}" maxlength="500"></label>
            <label>আইকন<input type="text" name="icon" class="form-control font-monospace" value="{{ $c->icon }}" maxlength="100" placeholder="fas fa-seedling"></label>
            <label>ছবি<span class="pr-file"><b>ছবি বাছুন</b> <em></em><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp" onchange="this.previousElementSibling.textContent = this.files[0] ? this.files[0].name : ''"></span></label>
            @if($c->image)<label class="d-flex align-items-center gap-2"><input type="checkbox" name="image_remove" value="1"> ছবি সরান</label>@endif
            <button class="btn btn-primary pr-btn">সেভ করুন</button>
        </form>
        @if(auth()->user()->hasPermission('catalog.delete'))
        <form method="POST" action="{{ route('admin.products.categories.destroy', $c->id) }}" class="pr-catnew" data-confirm="“{{ $c->name }}” ক্যাটাগরি মুছবেন?">
            @csrf @method('DELETE')
            @if($c->products_count)<label>এর @bn($c->products_count)টি পণ্য কোথায় যাবে<select name="move_to" class="form-select" required><option value="" disabled selected>বাছুন</option>@foreach($all as $o)@continue($o->id === $c->id)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach<option value="0">ক্যাটাগরি ছাড়া থাকবে</option></select></label>@else<input type="hidden" name="move_to" value="0">@endif
            <button class="btn btn-outline-danger pr-btn">ক্যাটাগরি মুছুন</button>
        </form>
        @endif
    </details>
</li>
