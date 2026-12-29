@extends('layouts.app')
@section('title', 'প্রকাশক নিবন্ধন — আইডিয়া প্রকাশন')

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-md-9">
            <div class="card border-0 shadow-sm rounded-4 overflow-hidden bg-white">
                <div class="card-header border-0 py-4 px-4 text-white" style="background: linear-gradient(135deg, #0f172a 0%, #be185d 50%, #db2777 100%);">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle bg-white d-flex align-items-center justify-content-center shadow-xs flex-shrink-0" style="width:52px;height:52px; color: #be185d;">
                            <i class="fas fa-print fs-4"></i>
                        </div>
                        <div>
                            <h4 class="fw-bold mb-0 text-white fs-4">প্রকাশক নিবন্ধন</h4>
                            <small class="text-white-50">আইডিয়ায় আপনার প্রকাশনীর বই দেখান ও বিক্রি করুন</small>
                        </div>
                    </div>
                </div>
                
                <div class="card-body p-4 p-md-4.5">
                    @if($errors->any())
                        <div class="alert alert-danger rounded-3"><ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
                    @endif

                    <form method="POST" action="{{ route('register.submit', 'publisher') }}" id="publisherRegisterForm" onsubmit="document.getElementById('publisherSubmitBtn').disabled = true; document.getElementById('publisherSubmitSpinner').classList.remove('d-none'); document.getElementById('publisherSubmitText').textContent = 'Submitting...';">
                        @csrf <x-bot-trap />
                        
                        {{-- Publisher / Company Information --}}
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                            
                            <span>প্রকাশনীর তথ্য</span>
                        </h6>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">প্রকাশকের নাম <span class="text-danger">*</span></label>
                            <input type="text" name="publisher_name" class="form-control rounded-3 @error('publisher_name') is-invalid @enderror"
                                   value="{{ old('publisher_name') }}" placeholder="প্রকাশনীর নাম" required>
                            @error('publisher_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">অফিসের ঠিকানা <span class="text-danger">*</span></label>
                            <textarea name="address" rows="2" class="form-control rounded-3 @error('address') is-invalid @enderror" placeholder="অফিস বা বিক্রয়কেন্দ্রের পুরো ঠিকানা" required>{{ old('address') }}</textarea>
                            @error('address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label small fw-bold text-dark">প্রতিষ্ঠার বছর <span class="text-muted small">(Optional)</span></label>
                                <input type="number" name="established" class="form-control rounded-3" value="{{ old('established') }}" min="1800" max="{{ date('Y') }}" placeholder="e.g. 2005">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-bold text-dark">ট্রেড লাইসেন্স <span class="text-muted small">(Optional)</span></label>
                                <input type="text" name="trade_license" class="form-control rounded-3" value="{{ old('trade_license') }}" placeholder="ট্রেড লাইসেন্স নম্বর">
                            </div>
                        </div>

                        <hr class="my-3.5">

                        {{-- Contact Person & Login Credentials --}}
                        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                            
                            <span>অ্যাকাউন্টের তথ্য</span>
                        </h6>

                        <div class="mb-3">
                            <label class="form-label small fw-bold text-dark">যোগাযোগের ব্যক্তি <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control rounded-3 @error('name') is-invalid @enderror"
                                   value="{{ old('name') }}" required placeholder="যোগাযোগের ব্যক্তির পুরো নাম">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label small fw-bold text-dark">ই-মেইল <span class="text-danger">*</span></label>
                                <input type="email" name="email" class="form-control rounded-3 @error('email') is-invalid @enderror"
                                       value="{{ old('email') }}" required placeholder="publisher@example.com">
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-bold text-dark">মোবাইল নম্বর <span class="text-danger">*</span></label>
                                <input type="tel" name="phone" class="form-control rounded-3 @error('phone') is-invalid @enderror"
                                       value="{{ old('phone') }}" required placeholder="01XXXXXXXXX">
                                @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label small fw-bold text-dark">পাসওয়ার্ড <span class="text-danger">*</span></label>
                                <input type="password" name="password" class="form-control rounded-3 @error('password') is-invalid @enderror" required minlength="8" maxlength="25" placeholder="8-25 characters & symbol">
                                @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-bold text-dark">পাসওয়ার্ড আবার লিখুন <span class="text-danger">*</span></label>
                                <input type="password" name="password_confirmation" class="form-control rounded-3" required minlength="8" maxlength="25" placeholder="আবার লিখুন">
                            </div>
                        </div>

                        <div class="alert alert-info bg-info-subtle border-info-subtle text-info-emphasis small py-2.5 px-3 rounded-3 d-flex align-items-center gap-2 mb-3">
                            <i class="fas fa-circle-info fs-5 text-info"></i>
                            <span class="fw-semibold">
                                ২৪ ঘণ্টার মধ্যে যাচাই করে অ্যাকাউন্ট চালু করা হবে।
                            </span>
                        </div>

                        <button type="submit" class="btn w-100 py-3 fw-bold rounded-pill shadow-xs d-flex align-items-center justify-content-center gap-2 text-white" id="publisherSubmitBtn" style="background: #be185d; font-size: 15px;">
                            <span class="spinner-border spinner-border-sm d-none" id="publisherSubmitSpinner" role="status"></span>
                            <i class="fas fa-paper-plane" id="publisherSubmitIcon"></i>
                            <span id="publisherSubmitText">নিবন্ধন জমা দিন</span>
                        </button>
                        
                        <p class="text-center mt-3.5 mb-0">
                            <a href="{{ route('register.choose') }}" class="text-muted small text-decoration-none">
                                <i class="fas fa-arrow-left me-1"></i> অন্য অ্যাকাউন্ট (ক্রেতা / লেখক / বিক্রেতা)
                            </a>
                        </p>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
