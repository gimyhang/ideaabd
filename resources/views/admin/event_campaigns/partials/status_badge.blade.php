{{-- One look for a registration's answer everywhere. Needs $reg. --}}
@php
    $won = $reg->status === 'selected' || ($reg->isScholarship() && !empty($reg->form_data['is_scholarship_awarded']));
    $key = $won ? 'selected' : ($reg->status === 'approved' ? 'confirmed' : $reg->status);
@endphp
<span class="cp-state cp-state--{{ $key }}">{{ $won ? \App\Models\EventRegistration::STATUS_LABELS['selected'] : $reg->statusLabel() }}</span>
