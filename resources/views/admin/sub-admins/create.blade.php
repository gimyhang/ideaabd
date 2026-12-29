@extends('layouts.admin')

@section('title', 'নতুন কর্মকর্তা')
@section('heading', 'নতুন কর্মকর্তা')
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.sub-admins.index') }}" class="text-decoration-none">কর্মকর্তা</a></li>
    <li class="breadcrumb-item active" aria-current="page">তৈরি করুন</li>
@endsection

@section('content')

<div class="row justify-content-center">
    <div class="col-xl-7 col-lg-9">
        <form method="POST" action="{{ route('admin.sub-admins.store') }}" class="adm-card bg-white rounded-4 shadow-sm border-0">
            @csrf

            <div class="adm-card__head p-3 border-bottom">
                <h6 class="mb-0 fw-bold text-dark">অ্যাকাউন্টের তথ্য</h6>
            </div>

            <div class="adm-card__body p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="name" class="form-label small fw-semibold">পুরো নাম <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" value="{{ old('name') }}" required
                               class="form-control rounded-3 @error('name') is-invalid @enderror" placeholder="পুরো নাম">
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="role" class="form-label small fw-semibold">ভূমিকা <span class="text-danger">*</span></label>
                        <select id="role" name="role" required class="form-select rounded-3 @error('role') is-invalid @enderror">
                            <option value="sub_admin" @selected(old('role') === 'sub_admin')>কর্মকর্তা</option>
                            <option value="seller" @selected(old('role') === 'seller')>বিক্রেতা</option>
                        </select>
                        @error('role') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="email" class="form-label small fw-semibold">ই-মেইল ঠিকানা <span class="text-danger">*</span></label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required
                               class="form-control rounded-3 @error('email') is-invalid @enderror" placeholder="name@example.com">
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="phone" class="form-label small fw-semibold">ফোন নম্বর</label>
                        <input type="text" id="phone" name="phone" value="{{ old('phone') }}"
                               class="form-control rounded-3 @error('phone') is-invalid @enderror" placeholder="01XXXXXXXXX">
                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="password" class="form-label small fw-semibold">পাসওয়ার্ড <span class="text-danger">*</span></label>
                        <input type="password" id="password" name="password" required minlength="8"
                               class="form-control rounded-3 @error('password') is-invalid @enderror" autocomplete="new-password">
                        @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text small">কমপক্ষে ৮টি অক্ষর</div>
                    </div>

                    <div class="col-md-6">
                        <label for="password_confirmation" class="form-label small fw-semibold">পাসওয়ার্ড আবার লিখুন <span class="text-danger">*</span></label>
                        <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8"
                               class="form-control rounded-3" autocomplete="new-password">
                    </div>
                </div>
            </div>

            <div class="adm-card__foot p-3 border-top bg-light rounded-bottom-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary rounded-pill px-4 fw-bold shadow-xs">অ্যাকাউন্ট খুলুন</button>
                <a href="{{ route('admin.sub-admins.index') }}" class="btn btn-outline-secondary rounded-pill px-3">বাতিল</a>
            </div>
        </form>
    </div>
</div>

@endsection
