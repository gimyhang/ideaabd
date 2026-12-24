<a href="{{ route('admin.registrations.print', $user) }}" target="_blank" rel="noopener noreferrer"
   class="btn btn-sm btn-outline-primary rounded-pill text-nowrap"><i class="fa-solid fa-print" aria-hidden="true"></i> আবেদন প্রিন্ট</a>
@if (!empty($user->reg_data['nid_file']) && ($canViewDocument ?? auth()->user()->hasPermission('users.manage')))
    <a href="{{ route('admin.registrations.document-preview', $user) }}" target="_blank" rel="noopener noreferrer"
       class="btn btn-sm btn-outline-secondary rounded-pill text-nowrap"><i class="fa-regular fa-id-card" aria-hidden="true"></i> এনআইডি প্রিভিউ</a>
@endif
@if (!empty($user->reg_data['nid_back_file']) && ($canViewDocument ?? auth()->user()->hasPermission('users.manage')))
    <a href="{{ route('admin.registrations.document-preview', [$user, 'side' => 'back']) }}" target="_blank" rel="noopener noreferrer"
       class="btn btn-sm btn-outline-secondary rounded-pill text-nowrap"><i class="fa-regular fa-id-card" aria-hidden="true"></i> এনআইডি (পেছনের পিঠ)</a>
@endif
