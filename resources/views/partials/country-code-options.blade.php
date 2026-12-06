@php($selectedCode = $selected ?? old('country_code', \App\Support\PhoneRules::DEFAULT_CODE))
@foreach(\App\Support\PhoneRules::COUNTRIES as $code => [$iso, $name, $flag])
    <option value="{{ $code }}" data-iso="{{ $iso }}" title="{{ $name }}" @selected($selectedCode === $code)>{{ $flag }} {{ $code }}</option>
@endforeach
