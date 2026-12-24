{{-- Seller details, grouped and coloured. Used by My Account → KYC and by the admin's edit form.
     $regData: saved answers. $skip: keys the surrounding form already has its own box for. $licenseName: input name for the licence. --}}
@php
    use App\Support\SellerProfile;

    $skip = $skip ?? [];
    $licenseName = $licenseName ?? 'trade_license';
    $sellerType = old('seller_type', SellerProfile::type($regData));
@endphp
<link rel="stylesheet" href="{{ asset('css/seller-3d.css') }}?v={{ @filemtime(public_path('css/seller-3d.css')) ?: 1 }}">

<div class="s3d-form" data-seller-form>
    <fieldset class="s3d-types">
        <legend>বিক্রেতার ধরন <span class="text-danger">*</span></legend>
        @foreach(SellerProfile::TYPES as $value => $label)
            <label class="s3d-type s3d-type--{{ $value }}">
                <input type="radio" name="seller_type" value="{{ $value }}" @checked($sellerType === $value)>
                <span><b>{{ $label }}</b><small>{{ $value === 'business' ? 'ট্রেড লাইসেন্স নম্বর লাগবে' : 'ট্রেড লাইসেন্স লাগবে না' }}</small></span>
            </label>
        @endforeach
        @error('seller_type')<div class="s3d-error">{{ $message }}</div>@enderror
    </fieldset>

    @foreach(SellerProfile::GROUPS as $group => $heading)
        <section class="s3d-group s3d-group--{{ $group }}" @if($group === 'business') data-only="business" @endif>
            <h3>{{ $heading }}</h3>
            <div class="row g-3">
                @foreach(SellerProfile::FIELDS as $key => $field)
                    @continue($field[0] !== $group || in_array($key, $skip, true))
                    @php
                        $name = $key === 'trade_license' ? $licenseName : $key;
                        $value = old($name, $regData[$key] ?? '');
                        $value = is_scalar($value) ? (string) $value : '';
                    @endphp
                    <div class="{{ $field[2] === 'textarea' ? 'col-12' : 'col-md-6' }}" @if($field[3]) data-only="{{ $field[3] }}" @endif>
                        <label class="form-label small fw-semibold" for="sf_{{ $key }}">{{ $field[1] }}</label>
                        @if($field[2] === 'select')
                            <select name="{{ $name }}" id="sf_{{ $key }}" class="form-select">
                                <option value="">বেছে নিন</option>
                                @foreach($field[4] as $choice)
                                    <option value="{{ $choice }}" @selected($value === $choice)>{{ $choice }}</option>
                                @endforeach
                            </select>
                        @elseif($field[2] === 'textarea')
                            <textarea name="{{ $name }}" id="sf_{{ $key }}" class="form-control" rows="2">{{ $value }}</textarea>
                        @else
                            <input type="{{ $field[2] }}" name="{{ $name }}" id="sf_{{ $key }}" class="form-control" value="{{ $value }}">
                        @endif
                        @error($name)<div class="s3d-error">{{ $message }}</div>@enderror
                    </div>
                @endforeach
                @foreach(SellerProfile::FILES as $key => [$fileLabel, $only])
                    @continue($group !== ($only === 'business' ? 'business' : 'emergency'))
                    <div class="col-md-6" data-only="{{ $only }}">
                        <label class="form-label small fw-semibold" for="sf_{{ $key }}">{{ $fileLabel }}</label>
                        <input type="file" name="{{ $key }}" id="sf_{{ $key }}" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <div class="small text-muted">{{ !empty($regData[$key]) ? 'একটি কপি জমা আছে; বদলাতে চাইলে নতুন ফাইল দিন।' : 'ছবি বা PDF, সর্বোচ্চ ১০ MB' }}</div>
                        @error($key)<div class="s3d-error">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
<script src="{{ asset('js/seller-fields.js') }}?v={{ @filemtime(public_path('js/seller-fields.js')) ?: 1 }}" defer></script>
