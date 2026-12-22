<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $document ? 'এনআইডি প্রিভিউ' : 'নিবন্ধনের আবেদন' }} #{{ $user->id }}</title>
    <link rel="stylesheet" href="{{ url('css/registration-print.css') }}">
    <script src="{{ url('js/registration-print.js') }}" defer></script>
</head>
<body data-mode="{{ $document ? 'document' : 'application' }}">
    <nav class="toolbar" aria-label="প্রিন্ট নিয়ন্ত্রণ">
        <a href="{{ route('admin.registrations.show', $user) }}">আবেদনের বিস্তারিত</a>
        <button type="button" id="print-copy" @disabled($document)>{{ $document ? 'এনআইডি প্রিন্ট' : 'আবেদন প্রিন্ট' }}</button>
    </nav>
    <main>
        <header>
            <p>{{ config('brand.name') }} · আবেদন #{{ \App\Support\Bn::digits($user->id) }}</p>
            <h1>{{ $document ? 'পরিচয়পত্রের কপি' : 'নিবন্ধনের আবেদন' }}</h1>
        </header>
        @if ($document)
            <h2>{{ $user->name }}</h2>
            <img id="identity-image" src="{{ route('admin.registrations.document', $user) }}" alt="আবেদনকারীর দাখিলকৃত পরিচয়পত্র">
            <p role="alert" id="image-error" hidden>নথি লোড হয়নি। আবার চেষ্টা করতে পৃষ্ঠাটি রিফ্রেশ করুন।</p>
        @else
            @php
                $reg = is_array($user->reg_data) ? $user->reg_data : [];
                $author = method_exists($user, 'getAuthorRecord') ? $user->getAuthorRecord() : null;
                $rawPhoto = $user->avatar ?: ($author?->avatar ?: ($reg['avatar'] ?? ($reg['logo'] ?? null)));
                // the page's CSP only allows images from this site, so outside photo links are left out
                $photoUrl = null;
                if (is_string($rawPhoto) && $rawPhoto !== '' && !preg_match('#^((https?:)?//|private:|data:)#i', $rawPhoto)) {
                    $photoUrl = preg_match('#^/?storage/#', $rawPhoto) ? url(ltrim($rawPhoto, '/'))
                        : (str_starts_with($rawPhoto, '/') ? url($rawPhoto) : url('storage/' . $rawPhoto));
                }
                $nidFile = is_string($reg['nid_file'] ?? null) && $reg['nid_file'] !== '' ? $reg['nid_file'] : null;
                $canSeeNid = $nidFile && auth()->user()?->hasPermission('users.manage');
                $nidIsPdf = $nidFile && str_ends_with(strtolower($nidFile), '.pdf');
            @endphp
            <section class="applicant">
                @if ($photoUrl)
                    <img class="applicant-photo" src="{{ $photoUrl }}" alt="{{ $user->name }}-এর ছবি">
                @else
                    <div class="applicant-photo applicant-photo--empty">ছবি নেই</div>
                @endif
                <div>
                    <h2>{{ $user->name }}</h2>
                    <p>{{ $user->phone }}@if($user->email) · {{ $user->email }}@endif</p>
                </div>
            </section>
            @include('admin.registrations.summary')
            @if ($canSeeNid)
                <section class="identity-copy">
                    <h2>জাতীয় পরিচয়পত্রের কপি</h2>
                    @if ($nidIsPdf)
                        <p>পরিচয়পত্রটি PDF ফাইল। <a href="{{ route('admin.registrations.document-preview', $user) }}" target="_blank" rel="noopener">আলাদা খুলে প্রিন্ট করুন</a>।</p>
                    @else
                        <img id="identity-image" src="{{ route('admin.registrations.document', $user) }}" alt="আবেদনকারীর দাখিলকৃত পরিচয়পত্র">
                        <p role="alert" id="image-error" hidden>পরিচয়পত্রের ছবি লোড হয়নি। পৃষ্ঠাটি রিফ্রেশ করুন।</p>
                    @endif
                </section>
            @elseif ($nidFile)
                <p class="identity-note">পরিচয়পত্রের কপি দেখার অনুমতি আপনার নেই।</p>
            @else
                <p class="identity-note">আবেদনকারী পরিচয়পত্রের কপি জমা দেননি।</p>
            @endif
        @endif
        <footer>গোপনীয় · অভ্যন্তরীণ ব্যবহার · কর্মী #{{ auth()->id() }} · {{ now()->format('d-m-Y H:i T') }}</footer>
    </main>
</body>
</html>
