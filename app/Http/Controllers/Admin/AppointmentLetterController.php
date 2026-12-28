<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppointmentLetter;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Support\Appointment;
use App\Support\SignatureImage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Appointment letters of sales representatives. It sets out pay, so only the administrator may open it. */
class AppointmentLetterController extends Controller
{
    public function edit(User $user)
    {
        $this->authorizeFor($user);
        $letter = AppointmentLetter::where('user_id', $user->id)->first();
        $ready = AppointmentLetter::ready();

        return view('admin.registrations.appointment', ['user' => $user, 'data' => Appointment::dataFor($user),
            'letter' => $letter, 'ready' => $ready, 'versions' => $ready && $letter ? $letter->versions()->limit(20)->get() : collect(),
            'keptSignature' => $ready ? AppointmentLetter::whereNull('user_id')->value('issuer_signature') : null]);
    }

    public function save(Request $request, User $user)
    {
        $this->authorizeFor($user);
        $data = $this->letterData($request);
        $release = $request->input('then') === 'release';
        if ($release && $user->reg_status === User::STATUS_REJECTED) {
            return back()->withInput()->withErrors(['release' => 'আবেদনটি বাতিল করা আছে। আগে নিবন্ধন পাতা থেকে অবস্থা বদলান।']);
        }
        if ($release && ($missing = Appointment::missing($data))) {
            return back()->withInput()->withErrors(['release' => 'প্রার্থীকে পাঠানোর আগে লাগবে: ' . implode(', ', $missing) . '।']);
        }

        $result = DB::transaction(function () use ($request, $user, $data) {
            // locked, so a candidate signing at this moment and the administrator saving cannot cross
            $letter = AppointmentLetter::where('user_id', $user->id)->lockForUpdate()->first() ?? new AppointmentLetter(['user_id' => $user->id]);
            $base = (string) $request->input('base_version');
            if ($base !== '' && $base !== ($letter->exists ? $letter->version() : 'new')) {
                return ['base_version' => 'এই পাতা খোলার পর পত্রটি অন্য জায়গা থেকে বদলেছে। নিচের লেখা আপনার; আগেরটি দেখতে পাতাটি নতুন ট্যাবে খুলুন। আবার "সংরক্ষণ" দিলে আপনার লেখা থাকবে।'];
            }
            $changed = !$letter->exists || self::normalized($letter->data) !== self::normalized($data);
            $wiped = $changed && $letter->consented_at;
            if ($wiped && !$request->boolean('confirm_resign')) {
                return ['confirm_resign' => 'প্রার্থী এই পত্রে স্বাক্ষর করেছেন। বদল সংরক্ষণ করলে আবার স্বাক্ষর লাগবে — নিচের ঘরে টিক দিয়ে সংরক্ষণ করুন।'];
            }
            // consent belongs to the text that was read: only a really changed letter has to be accepted again.
            // An unchanged one keeps its stored data, so the version the candidate signed stays the same.
            if ($changed) {
                $this->replaceText($letter, $data);
            }
            $letter->fill(['updated_by' => auth()->id()])->save();

            return $wiped;
        });
        if (is_array($result)) {
            return back()->withInput($request->except('base_version'))->withErrors($result);
        }

        if ($request->boolean('make_default')) {
            AppointmentLetter::updateOrCreate(['user_id' => null], [
                'data' => array_intersect_key($data, Appointment::WORDING), 'updated_by' => auth()->id(),
            ]);
        }
        SecurityAuditService::log('APPOINTMENT_LETTER_SAVED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'signature_removed' => (bool) $result]);

        if ($release) {
            $this->release($request, $user);
        }
        if ($request->input('then') === 'print') {
            return redirect()->route('admin.registrations.appointment-print', $user);
        }

        return redirect()->route('admin.registrations.appointment', $user)->with('success', match (true) {
            $release       => 'সংরক্ষণ হয়েছে। প্রার্থী এখন নিজের অ্যাকাউন্টে পত্রটি দেখে স্বাক্ষর করতে পারবেন।',
            (bool) $result => 'সংরক্ষণ হয়েছে। পত্র বদলেছে, তাই প্রার্থীকে আবার স্বাক্ষর করতে হবে। আগের স্বাক্ষরিত কপি "আগের সংস্করণ"-এ আছে।',
            default        => 'নিয়োগপত্র সংরক্ষণ করা হয়েছে।',
        });
    }

    /** New text: what was given to the old one (signatures, QR, being read) is put away with the old text. */
    private function replaceText(AppointmentLetter $letter, array $data): void
    {
        if (AppointmentLetter::ready()) {
            // only a text somebody has signed or could have read is worth keeping
            if ($letter->exists && ($letter->consented_at || $letter->issued_at || $letter->released_at)) {
                $letter->versions()->create(['replaced_by' => auth()->id()]
                    + $letter->only(['revision', 'data', 'signature', 'issuer_signature', 'issued_at', 'consented_at', 'consent_ip', 'consent_agent', 'verify_token']));
                $letter->revision = $letter->revision + 1;
                $letter->verify_token = null;       // the old paper's QR must not vouch for the new text
            }
            $letter->fill(array_fill_keys(['issuer_signature', 'issued_at', 'issued_by', 'viewed_at', 'consent_agent', 'request_note', 'request_at'], null));
        }
        $letter->consented_at = $letter->consent_ip = $letter->signature = null;
        $letter->data = $data;
    }

    /** Opens the letter to the candidate. A waiting applicant gets the preliminary status; someone already working only gets the letter. */
    private function release(Request $request, User $user): void
    {
        if ($user->reg_status === User::STATUS_APPROVED) {
            AppointmentLetter::where('user_id', $user->id)->whereNull('released_at')->update(['released_at' => now()]);
            SecurityAuditService::log('APPOINTMENT_LETTER_RELEASED', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

            return;
        }
        app(RegistrationApprovalController::class)->changeStatus($request->merge(['status' => 'preliminary']), $user);
    }

    /** The authority's own digital signature: drawn, uploaded, or the one kept from before. */
    public function issue(Request $request, User $user)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 409, 'আগে ডেটাবেজ আপডেট দিন।');
        $letter = AppointmentLetter::where('user_id', $user->id)->firstOrFail();
        $back = redirect()->to(route('admin.registrations.appointment', $user) . '#ap-issue');

        if ($request->input('source') === 'remove') {
            $letter->update(['issuer_signature' => null, 'issued_at' => null, 'issued_by' => null]);
            SecurityAuditService::log('APPOINTMENT_LETTER_ISSUE_REMOVED', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

            return $back->with('success', 'কর্তৃপক্ষের স্বাক্ষর সরানো হয়েছে।');
        }

        $request->validate(['signature' => 'nullable|string|max:400000', 'signature_file' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:5120',
            'version' => 'required|string'], ['signature_file.*' => 'স্বাক্ষরের ছবি PNG, JPG বা WebP হতে হবে, সর্বোচ্চ ৫ এমবি।', 'signature.max' => 'স্বাক্ষরটি আবার দিন।']);
        if (!hash_equals($letter->version(), (string) $request->input('version'))) {
            return $back->withErrors(['signature' => 'পত্রটি এর মধ্যে বদলেছে। আবার দেখে স্বাক্ষর দিন।']);
        }
        if ($missing = Appointment::missing($letter->data)) {
            return $back->withErrors(['signature' => 'স্বাক্ষরের আগে লাগবে: ' . implode(', ', $missing) . '।']);
        }
        $signature = match (true) {
            $request->input('source') === 'kept' => AppointmentLetter::whereNull('user_id')->value('issuer_signature'),
            $request->hasFile('signature_file')  => SignatureImage::fromFile($request->file('signature_file')->getRealPath()),
            default                              => SignatureImage::fromDataUri((string) $request->input('signature')),
        };
        if (!$signature) {
            return $back->withErrors(['signature' => 'স্বাক্ষর পাওয়া যায়নি। ঘরে স্বাক্ষর আঁকুন, অথবা সাদা কাগজে করা স্বাক্ষরের পরিষ্কার ছবি দিন।']);
        }

        $letter->update(['issuer_signature' => $signature, 'issued_at' => now(), 'issued_by' => auth()->id()]);
        if ($request->boolean('keep')) {
            $shared = AppointmentLetter::firstOrNew(['user_id' => null]);
            $shared->fill(['data' => $shared->data ?? [], 'issuer_signature' => $signature, 'updated_by' => auth()->id()])->save();
        }
        SecurityAuditService::log('APPOINTMENT_LETTER_ISSUED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'version' => $letter->version()]);

        return $back->with('success', 'পত্রে কর্তৃপক্ষের ডিজিটাল স্বাক্ষর বসেছে।');
    }

    /** The candidate's question has been dealt with. */
    public function requestDone(User $user)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 409);
        AppointmentLetter::where('user_id', $user->id)->update(['request_note' => null, 'request_at' => null]);

        return redirect()->route('admin.registrations.appointment', $user)->with('success', 'প্রশ্নটি দেখা হয়েছে হিসেবে রাখা হলো।');
    }

    /** An earlier text of the letter with the signatures it carried. */
    public function oldVersion(User $user, int $revision)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 404);
        $old = AppointmentLetter::where('user_id', $user->id)->firstOrFail()->versions()->where('revision', $revision)->firstOrFail();

        return $this->strict('admin.registrations.appointment-print', [
            'user' => $user, 'data' => $old->data + Appointment::dataFor($user), 'own' => false, 'letter' => $old, 'old' => true,
        ], "'none'");
    }

    /** What the letter would look like with what is in the form now, shown in a window of the form page. Nothing is saved. */
    public function preview(Request $request, User $user)
    {
        $this->authorizeFor($user);
        try {
            $data = $this->letterData($request);
        } catch (ValidationException $e) {
            // a redirect would load the whole form inside the preview window
            return $this->strict('admin.registrations.appointment-preview-errors', ['messages' => $e->validator->errors()->all()], "'none'", "'self'");
        }

        return $this->strict('admin.registrations.appointment-print', [
            'user' => $user, 'data' => $data, 'own' => false, 'letter' => null, 'preview' => true,
        ], "'none'", "'self'");
    }

    /** The checked form, with emptied wording back at the default. */
    private function letterData(Request $request): array
    {
        foreach (['year', 'salary', 'commission_percent', 'arrive_minutes'] as $key) {
            if (is_string($value = $request->input($key))) {
                $request->merge([$key => str_replace([',', '৳', '%', ' ', '/-'], '', self::ascii($value))]);
            }
        }
        if (is_string($request->input('phone'))) {
            $request->merge(['phone' => trim(self::ascii($request->input('phone')))]);
        }
        // a sign with a typing mistake would be printed as it is
        $placeholders = function (string $attribute, mixed $value, \Closure $fail) {
            preg_match_all('/\{[^{}
]*\}/u', (string) $value, $found);
            if ($unknown = array_diff(array_unique($found[0]), Appointment::PLACEHOLDERS)) {
                $fail("\"" . Appointment::WORDING[$attribute] . '" অংশে অচেনা চিহ্ন আছে: ' . implode(' ', $unknown) . '। তালিকা থেকে চিহ্ন বাছুন।');
            }
        };

        $data = $request->validate([
            'year'               => ['required', 'digits:4', 'integer', 'between:2020,2100'],
            'publisher'          => ['required', 'string', 'max:150'],
            'letter_date'        => ['required', 'date_format:Y-m-d', 'before_or_equal:end_date'],
            'name'               => ['required', 'string', 'max:150'],
            'guardian'           => ['nullable', 'string', 'max:250'],
            'address'            => ['nullable', 'string', 'max:500'],
            'phone'              => ['nullable', 'string', 'max:40', fn ($a, $v, $fail) => preg_match('/^[\d+\-\s,\/()]+$/', $v) && strlen(preg_replace('/\D/', '', $v)) >= 11 ?: $fail('সঠিক মোবাইল নম্বর দিন (অন্তত ১১ সংখ্যা)।')],
            'salutation'         => ['required', 'in:জনাব,জনাবা'],
            'start_date'         => ['required', 'date_format:Y-m-d', fn ($a, $v, $fail) => str_starts_with($v, (string) $request->input('year')) ?: $fail('শুরুর তারিখ বইমেলার সালের সঙ্গে মেলে না।')],
            'end_date'           => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'salary'             => ['nullable', 'numeric', 'regex:/^\d+(\.0+)?$/', 'min:0', 'max:99999999'],
            'timing'             => ['required', 'in:' . implode(',', array_keys(Appointment::TIMINGS))],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'target'             => ['nullable', 'string', 'max:250'],
            'allowance'          => ['nullable', 'string', 'max:300'],
            'arrive_minutes'     => ['nullable', 'integer', 'min:0', 'max:600'],
            'signatory'          => ['nullable', 'string', 'max:150'],
            'signatory_title'    => ['nullable', 'string', 'max:150'],
            'clauses'            => ['nullable', 'string', 'max:6000', $placeholders],
            'duties'             => ['nullable', 'string', 'max:6000', $placeholders],
            'terms'              => ['nullable', 'string', 'max:6000', $placeholders],
        ], [
            'required'                => ':attribute দিন।',
            'end_date.after_or_equal' => 'শেষের তারিখ শুরুর তারিখের আগে হতে পারে না।',
            'letter_date.before_or_equal' => 'পত্রের তারিখ মেয়াদ শেষের পরে হতে পারে না।',
            'numeric'                 => ':attribute সংখ্যায় লিখুন।',
            'integer'                 => ':attribute পূর্ণ সংখ্যায় লিখুন।',
            'salary.regex'            => 'সম্মানী পূর্ণ টাকায় লিখুন, পয়সা ছাড়া।',
            'date_format'             => ':attribute সঠিক নয়।',
            'digits'                  => ':attribute চার অঙ্কে লিখুন।',
            'between'                 => ':attribute :min থেকে :max-এর মধ্যে দিন।',
            'in'                      => ':attribute তালিকা থেকে বাছুন।',
            'string'                  => ':attribute লেখায় দিন।',
            'max.string'              => ':attribute সর্বোচ্চ :max অক্ষর।',
            'max.numeric'             => ':attribute সর্বোচ্চ :max হতে পারে।',
            'min.numeric'             => ':attribute :min-এর কম হতে পারে না।',
        ], [
            'year' => 'সাল', 'publisher' => 'প্রকাশনীর নাম', 'letter_date' => 'পত্রের তারিখ', 'name' => 'প্রার্থীর নাম',
            'start_date' => 'শুরুর তারিখ', 'end_date' => 'শেষের তারিখ', 'salary' => 'সম্মানী', 'commission_percent' => 'কমিশনের হার',
            'salutation' => 'সম্বোধন', 'timing' => 'সম্মানী দেওয়ার সময়', 'guardian' => 'পিতা / মাতা', 'address' => 'ঠিকানা', 'phone' => 'মোবাইল',
            'target' => 'কমিশনের শর্ত', 'allowance' => 'ভাতা', 'arrive_minutes' => 'উপস্থিতির সময় (মিনিট)', 'signatory' => 'স্বাক্ষরকারীর নাম',
            'signatory_title' => 'পদবি', 'clauses' => Appointment::WORDING['clauses'], 'duties' => Appointment::WORDING['duties'], 'terms' => Appointment::WORDING['terms'],
        ]);

        // emptied wording goes back to the default
        $default = Appointment::defaultWording();
        foreach (array_keys(Appointment::WORDING) as $key) {
            $data[$key] = filled($data[$key] ?? null) ? $data[$key] : $default[$key];
        }
        // a field the request did not carry is an empty one
        $data += array_fill_keys(['guardian', 'address', 'phone', 'salary', 'commission_percent', 'target', 'allowance',
            'arrive_minutes', 'signatory', 'signatory_title'], '');

        $data['salary'] = preg_replace('/\.0+$/', '', (string) $data['salary']);

        return array_map(fn ($value) => str_replace("\r\n", "\n", (string) ($value ?? '')), $data + ['form' => Appointment::FORM]);
    }

    /** What the administrator wrote, in one spelling. Notes the site itself keeps with the letter are not a change of the text. */
    private static function normalized(array $data): array
    {
        $data = array_diff_key($data, array_flip(Appointment::OWN_NOTES));
        $data['phone'] = preg_replace('/\D/', '', self::ascii((string) ($data['phone'] ?? '')));
        $data['salary'] = preg_replace('/\.0+$/', '', (string) ($data['salary'] ?? ''));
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
        $letter = $this->ownLetter($request->user());
        if (AppointmentLetter::ready() && !$letter->viewed_at) {
            AppointmentLetter::whereKey($letter->id)->update(['viewed_at' => now()]);
        }

        return $this->sheet($request->user(), true);
    }

    public function accept(Request $request)
    {
        $user = $request->user();
        $this->ownLetter($user);
        $request->validate(['agree' => 'accepted', 'version' => 'required|string', 'signature' => 'required|string|max:400000'],
            ['agree.accepted' => 'সম্মতি জানাতে টিক দিন।', 'signature.required' => 'ঘরের ভেতরে আপনার স্বাক্ষর দিন।', 'signature.max' => 'স্বাক্ষরটি আবার দিন।']);
        $back = redirect()->to(route('appointment.mine') . '#sign');
        if (!$signature = SignatureImage::fromDataUri((string) $request->input('signature'))) {
            return $back->withErrors(['signature' => 'ঘরের ভেতরে আপনার স্বাক্ষর দিন।']);
        }

        $error = DB::transaction(function () use ($request, $user, $signature) {
            $letter = AppointmentLetter::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            if (!hash_equals($letter->version(), (string) $request->input('version'))) {
                return 'পত্রটি এর মধ্যে বদলেছে। আবার পড়ে সম্মতি দিন।';
            }
            if ($letter->consented_at) {
                return null;
            }
            $data = Appointment::dataFor($user);
            if (Appointment::missing($data)) {
                return 'পত্রটি এখনও অসম্পূর্ণ। পূরণ হলে স্বাক্ষর করতে পারবেন।';
            }
            if (Appointment::expired($data)) {
                return 'এই পত্রের মেয়াদ শেষ হয়ে গেছে। নতুন পত্রের জন্য অ্যাডমিনের সঙ্গে যোগাযোগ করুন।';
            }
            $letter->fill(['consented_at' => now(), 'consent_ip' => $request->ip(), 'signature' => $signature,
                'verify_token' => $letter->verify_token ?: Str::random(40),
                // the letterhead as it was read: a later change of the site's address must not alter a signed letter
                'data' => $letter->data + ['form' => Appointment::FORM] + Appointment::letterhead()]);
            if (AppointmentLetter::ready()) {
                $letter->fill(['consent_agent' => Str::limit((string) $request->userAgent(), 250, ''), 'request_note' => null, 'request_at' => null]);
            }
            $letter->save();
            SecurityAuditService::log('APPOINTMENT_LETTER_ACCEPTED', ['seller_id' => $user->id, 'version' => $letter->version()]);

            return null;
        });

        return $error ? $back->withErrors(['agree' => $error]) : redirect()->route('appointment.mine');
    }

    /** Instead of signing, the candidate asks for something to be corrected or explained. */
    public function ask(Request $request)
    {
        $user = $request->user();
        $letter = $this->ownLetter($user);
        abort_unless(AppointmentLetter::ready(), 404);
        abort_if((bool) $letter->consented_at, 409);
        $note = trim($request->validateWithBag('ask', ['note' => 'required|string|min:5|max:1000'],
            ['note.*' => 'কী বদলাতে হবে বা কী জানতে চান, লিখুন (৫ থেকে ১০০০ অক্ষর)।'])['note']);
        $letter->update(['request_note' => $note, 'request_at' => now()]);
        SecurityAuditService::log('APPOINTMENT_LETTER_QUESTION', ['seller_id' => $user->id]);

        return redirect()->to(route('appointment.mine') . '#ask');
    }
    /** Where the QR leads. The letter is shown only to someone who also knows the candidate's mobile number. */
    public function verify(Request $request, string $token)
    {
        $letter = AppointmentLetter::whereNotNull('user_id')->where('verify_token', $token)->first();
        if (!$letter) {
            // the paper of a letter that has been changed since: say so, and nothing about anybody
            abort_unless(AppointmentLetter::ready() && \App\Models\AppointmentLetterVersion::where('verify_token', $token)->exists(), 404);

            return $this->strict('admin.registrations.appointment-verify', ['replaced' => true], "'none'");
        }
        $user = User::findOrFail($letter->user_id);
        $shown = false;
        $error = null;

        if ($request->isMethod('post')) {
            $key = 'appointment-verify:' . $letter->id;
            if (RateLimiter::tooManyAttempts($key, 10)) {
                $error = 'অনেকবার চেষ্টা হয়েছে। এক ঘণ্টা পরে আবার চেষ্টা করুন।';
            } elseif (($given = self::mobile($request->input('phone'))) !== '' && in_array($given, [self::mobile($user->phone), self::mobile($letter->data['phone'] ?? '')], true)) {
                $shown = true;
                RateLimiter::clear($key);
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
        $letter = AppointmentLetter::where('user_id', $user->id)->whereNotNull('consented_at')->first();
        if (!$letter) {
            return back()->with('error', 'প্রার্থী নিয়োগপত্রে এখনও সম্মতি দেননি।');
        }

        $salary = (float) $request->input('monthly_salary');
        $percent = (float) $request->input('commission_percent');
        if ($salary <= 0 && $percent <= 0) {
            return back()->withInput()->with('error', 'বেতন অথবা কমিশনের হার দিন।');
        }
        // the pay that starts must be the pay that was signed
        if ($different = Appointment::payDifference($letter->data, $salary, $percent)) {
            return back()->withInput()->with('error', $different . ' আগে নিয়োগপত্র বদলে প্রার্থীর নতুন স্বাক্ষর নিন, অথবা পত্রের অঙ্কই রাখুন।');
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
    private function strict(string $view, array $data, string $formAction, string $frame = "'none'")
    {
        return response()->view($view, $data, 200, [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'self'; script-src 'self'; frame-ancestors {$frame}; base-uri 'none'; form-action {$formAction}",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private static function ascii(string $value): string
    {
        return strtr($value, array_combine(preg_split('//u', '০১২৩৪৫৬৭৮৯', -1, PREG_SPLIT_NO_EMPTY), range(0, 9)));
    }

    /** The last eleven digits, so +880 and Bangla digits compare equal. */
    private static function mobile(mixed $value): string
    {
        $digits = preg_replace('/\D/', '', self::ascii(is_string($value) ? $value : ''));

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
