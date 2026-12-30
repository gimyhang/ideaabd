{{-- Options of the two role windows, in Bangla --}}
@foreach ($assignableRoles ?? [] as $r)
    <option value="{{ $r['slug'] }}" data-custom-id="{{ $r['id'] ?? '' }}">{{ \App\Support\AccountRole::LABELS[$r['slug']] ?? trim(preg_replace('/\s*\([^)]*\)/u', '', $r['name'])) }}</option>
@endforeach
