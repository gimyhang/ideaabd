@extends('layouts.app')

@section('title', 'নিবন্ধন যাচাই')

@push('head')
<meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="p-4 text-center" style="background: linear-gradient(135deg, #7f1d1d 0%, #991b1b 100%); color: #fff;">
                    <div class="mb-2" style="font-size: 30px;"><i class="fa-solid fa-lock"></i></div>
                    <h5 class="fw-bold mb-1 text-white">নিবন্ধন #{{ $registration->registration_number }}</h5>
                    <p class="mb-0 text-white-50 small">ব্যক্তিগত তথ্য সুরক্ষায় কার্ডটি খুলতে নিবন্ধনের মোবাইল নম্বর দিন</p>
                </div>
                <div class="card-body p-4">
                    @if(session('error'))
                        <div class="alert alert-danger small py-2">{{ session('error') }}</div>
                    @endif
                    @if($errors->any())
                        <div class="alert alert-danger small py-2">{{ $errors->first() }}</div>
                    @endif
                    <form method="POST" action="{{ route('event.registration.unlock', $registration->registration_number) }}">
                        @csrf
                        <input type="hidden" name="return_to" value="{{ $returnTo }}">
                        <label class="form-label fw-semibold small" for="unlockPhone">নিবন্ধনের সময় দেওয়া মোবাইল নম্বর</label>
                        <input type="tel" name="phone" id="unlockPhone" class="form-control form-control-lg mb-3" inputmode="numeric" autocomplete="tel" placeholder="01XXXXXXXXX" value="{{ old('phone') }}" required>
                        <button type="submit" class="btn btn-danger w-100 fw-bold">কার্ড খুলুন</button>
                    </form>
                    <p class="text-muted small mt-3 mb-0">SMS-এ পাঠানো লিংক থেকে খুললে নম্বর লাগবে না।</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
