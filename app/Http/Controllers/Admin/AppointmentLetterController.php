<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppointmentLetter;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\Appointment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Appointment letters of sales representatives. It sets out pay, so only the administrator may open it. */
class AppointmentLetterController extends Controller
{
    public function edit(User $user)
    {
        $this->authorizeFor($user);

        return view('admin.registrations.appointment', ['user' => $user, 'data' => Appointment::dataFor($user),
            'letter' => AppointmentLetter::where('user_id', $user->id)->first()]);
    }

    public function save(Request $request, User $user)
    {
        $this->authorizeFor($user);
        $data = $this->letterData($request);

        $letter = AppointmentLetter::firstOrNew(['user_id' => $user->id]);
        $changed = !$letter->exists || self::normalized($letter->data) !== self::normalized($data);
        $wiped = false;
        // consent belongs to the text that was read: only a really changed letter has to be accepted again.
        // An unchanged one keeps its stored data, so the version the candidate signed stays the same.
        if ($changed) {
            $wiped = (bool) $letter->consented_at;
            $letter->consented_at = $letter->consent_ip = $letter->signature = null;
            $letter->data = $data;
        }
        $letter->fill(['updated_by' => auth()->id()])->save();
        if ($request->boolean('make_default')) {
            AppointmentLetter::updateOrCreate(['user_id' => null], [
                'data' => array_intersect_key($data, Appointment::WORDING), 'updated_by' => auth()->id(),
            ]);
        }
        SecurityAuditService::log('APPOINTMENT_LETTER_SAVED', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

        return $request->input('then') === 'print'
            ? redirect()->route('admin.registrations.appointment-print', $user)
            : redirect()->route('admin.registrations.appointment', $user)->with('success', $wiped
                ? 'সংরক্ষণ হয়েছে। পত্র বদলেছে, তাই প্রার্থীকে আবার স্বাক্ষর করতে হবে।'
                : 'নিয়োগপত্র সংরক্ষণ করা হয়েছে।');
    }

    /** What the letter would look like with what is in the form now. Nothing is saved. */
    public function preview(Request $request, User $user)
    {
        $this->authorizeFor($user);

        return $this->strict('admin.registrations.appointment-print', [
            'user' => $user, 'data' => $this->letterData($request), 'own' => false, 'letter' => null, 'preview' => true,
        ], "'none'");
    }

    /** The checked form, with emptied wording back at the default. */
    private function letterData(Request $request): array
    {
        $bangla = array_combine(preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), range(0, 9));
        foreach (['year', 'salary', 'commission_percent', 'arrive_minutes'] as $key) {
            if (is_string($value = $request->input($key))) {
                $request->merge([$key => str_replace([',', '৳', '%', ' '], '', strtr($value, $bangla))]);
            }
        }

        $data = $request->validate([
            'year'               => ['required', 'digits:4'],
            'publisher'          => ['required', 'string', 'max:150'],
            'letter_date'        => ['required', 'date'],
            'name'               => ['required', 'string', 'max:150'],
            'guardian'           => ['nullable', 'string', 'max:250'],
            'address'            => ['nullable', 'string', 'max:500'],
            'phone'              => ['nullable', 'string', 'max:25'],
            'salutation'         => ['required', 'in:জনাব,জনাবা'],
            'start_date'         => ['required', 'date'],
            'end_date'           => ['required', 'date', 'after_or_equal:start_date'],
            'salary'             => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'timing'             => ['required', 'in:' . implode(',', array_keys(Appointment::TIMINGS))],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'target'             => ['nullable', 'string', 'max:250'],
            'allowance'          => ['nullable', 'string', 'max:300'],
            'arrive_minutes'     => ['nullable', 'integer', 'min:0', 'max:600'],
            'signatory'          => ['nullable', 'string', 'max:150'],
            'signatory_title'    => ['nullable', 'string', 'max:150'],
            'clauses'            => ['nullable', 'string', 'max:6000'],
            'duties'             => ['nullable', 'string', 'max:6000'],
            'terms'              => ['nullable', 'string', 'max:6000'],
        ], [
            'required'                => ':attribute দিন।',
            'end_date.after_or_equal' => 'শেষের তারিখ শুরুর তারিখের আগে হতে পারে না।',
            'numeric'                 => ':attribute সংখ্যায় লিখুন।',
        ], [
            'year' => 'সাল', 'publisher' => 'প্রকাশনীর নাম', 'letter_date' => 'পত্রের তারিখ', 'name' => 'প্রার্থীর নাম',
            'start_date' => 'শুরুর তারিখ', 'end_date' => 'শেষের তারিখ', 'salary' => 'সম্মানী', 'commission_percent' => 'কমিশনের হার',
            'salutation' => 'সম্বোধন', 'timing' => 'সম্মানী দেওয়ার সময়',
        ]);

        // emptied wording goes back to the default
        $default = Appointment::defaultWording();
        foreach (array_keys(Appointment::WORDING) as $key) {
            $data[$key] = filled($data[$key] ?? null) ? $data[$key] : $default[$key];
        }
        // a field the request did not carry is an empty one
        $data += array_fill_keys(['guardian', 'address', 'phone', 'salary', 'commission_percent', 'target', 'allowance',
            'arrive_minutes', 'signatory', 'signatory_title'], '');

        return array_map(fn ($value) => str_replace("\r\n", "\n", (string) ($value ?? '')), $data);
    }

    private static function normalized(array $data): array
    {
        $data = array_map(fn ($value) => trim(str_replace("\r\n", "\n", (string) $value)), $data);
        ksort($data);

        return $data;
    }

    public function print(User $user)
    {
        $this->authorizeFor($user);

        return $this->sheet($user, false);
    }

    /** The candidate reads their own letter here and accepts it. Accepting opens nothing: only the administrator appoints. */
    public function mine(Request $request)
    {
        $this->ownLetter($request->user());

        return $this->sheet($request->user(), true);
    }

    public function accept(Request $request)
    {
        $user = $request->user();
        $letter = $this->ownLetter($user);
        $request->validate(['agree' => 'accepted', 'version' => 'required|string', 'signature' => 'required|string|max:300000'],
            ['agree.accepted' => 'সম্মতি জানাতে টিক দিন।', 'signature.required' => 'ঘরের ভেতরে আপনার স্বাক্ষর দিন।', 'signature.max' => 'স্বাক্ষরটি আবার দিন।']);
        $signature = (string) $request->input('signature');
        if (!$this->isPng($signature)) {
            return redirect()->route('appointment.mine')->withErrors(['signature' => 'ঘরের ভেতরে আপনার স্বাক্ষর দিন।']);
        }
        if (!hash_equals($letter->version(), (string) $request->input('version'))) {
            return redirect()->route('appointment.mine')->withErrors(['agree' => 'পত্রটি এর মধ্যে বদলেছে। আবার পড়ে সম্মতি দিন।']);
        }
        if (!$letter->consented_at && Appointment::missing(Appointment::dataFor($user))) {
            return redirect()->route('appointment.mine')->withErrors(['agree' => 'পত্রটি এখনও অসম্পূর্ণ। পূরণ হলে স্বাক্ষর করতে পারবেন।']);
        }
        if (!$letter->consented_at) {
            $letter->update(['consented_at' => now(), 'consent_ip' => $request->ip(), 'signature' => $signature,
                'verify_token' => $letter->verify_token ?: Str::random(40)]);
            SecurityAuditService::log('APPOINTMENT_LETTER_ACCEPTED', ['seller_id' => $user->id, 'version' => $letter->version()]);
        }

        return redirect()->route('appointment.mine');
    }

    /** Where the QR leads. The letter is shown only to someone who also knows the candidate's mobile number. */
    public function verify(Request $request, string $token)
    {
        $letter = AppointmentLetter::whereNotNull('user_id')->where('verify_token', $token)->firstOrFail();
        $user = User::findOrFail($letter->user_id);
        $shown = false;
        $error = null;

        if ($request->isMethod('post')) {
            $key = 'appointment-verify:' . $letter->id;
            if (RateLimiter::tooManyAttempts($key, 10)) {
                $error = 'অনেকবার চেষ্টা হয়েছে। এক ঘণ্টা পরে আবার চেষ্টা করুন।';
            } elseif (self::mobile($request->input('phone')) !== '' && self::mobile($request->input('phone')) === self::mobile($user->phone)) {
                $shown = true;
            } else {
                RateLimiter::hit($key, 3600);
                $error = 'মোবাইল নম্বরটি মেলেনি।';
            }
        }

        return $this->strict('admin.registrations.appointment-verify', compact('token', 'letter', 'user', 'shown', 'error'), "'self'");
    }

    /** "Appoint": the pay is fixed and the account approved in one step, after the candidate has accepted. */
    public function appoint(Request $request, User $user)
    {
        $this->authorizeFor($user);
        abort_if($user->reg_status === User::STATUS_APPROVED, 409, 'আগেই অনুমোদিত।');
        if (!AppointmentLetter::where('user_id', $user->id)->whereNotNull('consented_at')->exists()) {
            return back()->with('error', 'প্রার্থী নিয়োগপত্রে এখনও সম্মতি দেননি।');
        }

        $salary = (float) $request->input('monthly_salary');
        $percent = (float) $request->input('commission_percent');
        if ($salary <= 0 && $percent <= 0) {
            return back()->withInput()->with('error', 'বেতন অথবা কমিশনের হার দিন।');
        }
        $request->merge(['pay_type' => $salary > 0 && $percent > 0 ? 'both' : ($salary > 0 ? 'salary' : 'commission')]);

        $approval = app(RegistrationApprovalController::class);
        $approval->payPlan($request, $user);
        $approval->approve($request, $user);

        return back()->with('success', "{$user->name} — নিয়োগ দেওয়া হলো। সেলার ড্যাশবোর্ড চালু হয়েছে।");
    }

    private function sheet(User $user, bool $own)
    {
        return $this->strict('admin.registrations.appointment-print', [
            'user' => $user, 'data' => Appointment::dataFor($user), 'own' => $own,
            'letter' => AppointmentLetter::where('user_id', $user->id)->first(),
        ], $own ? "'self'" : "'none'");
    }

    /** data: images are the signature and the QR, both made or checked by us. */
    private function strict(string $view, array $data, string $formAction)
    {
        return response()->view($view, $data, 200, [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'self'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action {$formAction}",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function isPng(string $uri): bool
    {
        if (!str_starts_with($uri, 'data:image/png;base64,')) {
            return false;
        }
        $bytes = base64_decode(substr($uri, 22), true);
        $size = $bytes ? @getimagesizefromstring($bytes) : false;

        return $size !== false && $size[2] === IMAGETYPE_PNG && $size[0] <= 1200 && $size[1] <= 600;
    }

    /** The last eleven digits, so +880 and Bangla digits compare equal. */
    private static function mobile(mixed $value): string
    {
        $digits = preg_replace('/\D/', '', strtr(is_string($value) ? $value : '', array_combine(preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), range(0, 9))));

        return strlen($digits) >= 11 ? substr($digits, -11) : '';
    }

    private function ownLetter(User $user): AppointmentLetter
    {
        abort_unless(Appointment::appliesTo($user), 404);

        $letter = AppointmentLetter::where('user_id', $user->id)->firstOrFail();
        abort_unless($letter->visibleTo($user), 404);

        return $letter;
    }

    private function authorizeFor(User $user): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(Appointment::appliesTo($user), 404);
    }
}
