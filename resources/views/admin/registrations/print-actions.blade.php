<a href="{{ route('admin.registrations.print', $user) }}" target="_blank" rel="noopener noreferrer"
   class="{{ $itemClass ?? 'btn btn-sm btn-outline-primary rounded-pill text-nowrap' }}"><i class="fa-solid fa-print" aria-hidden="true"></i> আবেদন প্রিন্ট</a>
@if (!empty($user->reg_data['nid_file']) && ($canViewDocument ?? auth()->user()->hasPermission('users.manage')))
    <a href="{{ route('admin.registrations.document-preview', $user) }}" target="_blank" rel="noopener noreferrer"
       class="{{ $itemClass ?? 'btn btn-sm btn-outline-secondary rounded-pill text-nowrap' }}"><i class="fa-regular fa-id-card" aria-hidden="true"></i> এনআইডি প্রিভিউ</a>
@endif
@if (!empty($user->reg_data['nid_back_file']) && ($canViewDocument ?? auth()->user()->hasPermission('users.manage')))
    <a href="{{ route('admin.registrations.document-preview', [$user, 'side' => 'back']) }}" target="_blank" rel="noopener noreferrer"
       class="{{ $itemClass ?? 'btn btn-sm btn-outline-secondary rounded-pill text-nowrap' }}"><i class="fa-regular fa-id-card" aria-hidden="true"></i> এনআইডি (পেছনের পিঠ)</a>
@endif
@if (auth()->user()->isAdmin() && ($user->role === 'seller' || $user->reg_type === 'seller') && \App\Support\SellerProfile::type(is_array($user->reg_data) ? $user->reg_data : []) !== 'business')
    <a href="{{ route('admin.registrations.appointment', $user) }}"
       class="{{ $itemClass ?? 'btn btn-sm btn-outline-success rounded-pill text-nowrap' }}"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> নিয়োগপত্র</a>
    <a href="{{ route('subadmin.dashboard', ['seller_id' => $user->id]) }}"
       class="{{ $itemClass ?? 'btn btn-sm btn-success rounded-pill text-nowrap' }}"><i class="fa-solid fa-user-check" aria-hidden="true"></i> ড্যাশবোর্ড ও নিয়োগ</a>
@endif
