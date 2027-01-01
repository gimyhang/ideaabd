<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppointmentLetter;
use App\Models\AppointmentLetterVersion;
use App\Models\User;
use App\Services\AppointmentFlow;
use App\Services\SecurityAuditService;
use App\Support\Appointment;
use App\Support\Bn;
use App\Support\SignatureImage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Appointment letters of sales representatives. It sets out pay, so only the administrator may open it. */
class AppointmentLetterController extends Controller
{
    public function __construct(private AppointmentFlow $flow) {}

    public function edit(User $user)
    {
        $this->authorizeFor($user);
        $letter = AppointmentLetter::where('user_id', $user->id)->first();
        $ready = AppointmentLetter::ready();
        $shared = $ready ? AppointmentLetter::shared() : null;

        return view('admin.registrations.appointment', ['user' => $user, 'data' => Appointment::dataFor($user),
            'letter' => $letter, 'ready' => $ready, 'versions' => $ready && $letter ? $letter->versions()->with('editor')->get() : collect(),
            'keptSignature' => $shared?->issuer_signature, 'keptName' => $shared?->kept_signatory,
            'papersLeft' => $this->flow->papersLeft($user), 'payDiffers' => $this->flow->payDiffers($user)]);
    }

    public function save(Request $request, User $user)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 409, AppointmentFlow::UPDATE_FIRST);
        $data = $this->letterData($request, $user);
        $then = (string) $request->input('then');
        $release = $then === 'release';
        $draft = $then === 'draft';
        $missing = Appointment::missing($data);
        if ($release && $user->reg_status === User::STATUS_REJECTED) {
            return back()->withInput()->withErrors(['release' => 'আবেদনটি বাতিল করা আছে। আগে নিবন্ধন পাতা থেকে অবস্থা বদলান।']);
        }
        if ($release && Appointment::expired($data)) {
            return back()->withInput()->withErrors(['end_date' => 'মেয়াদ শেষ হয়ে গেছে এমন পত্র পাঠানো যায় না। তারিখ বদলান।']);
        }
        if ($release && $missing) {
            return back()->withInput()->withErrors(['release' => 'প্রার্থীকে পাঠানোর আগে লাগবে: ' . implode(', ', $missing) . '।']);
        }
        // the paper is for the person whose account signs it
        if ($release && self::name($data['name']) !== self::name($user->name) && !$request->boolean('name_ok')) {
            return back()->withInput()->withErrors(['name_ok' => "পত্রে নাম \"{$data['name']}\", অ্যাকাউন্টে \"{$user->name}\"। একই ব্যক্তি হলে নিচের ঘরে টিক দিয়ে আবার পাঠান।"]);
        }

        $result = DB::transaction(function () use ($request, $user, $data, $draft, $missing) {
            // locked, so a candidate signing at this moment and the administrator saving cannot cross
            $letter = AppointmentLetter::where('user_id', $user->id)->lockForUpdate()->first() ?? new AppointmentLetter(['user_id' => $user->id]);
            $base = (string) $request->input('base_version');
            if ($base !== '' && $base !== ($letter->exists ? $letter->version() : 'new')) {
                return ['base_version' => 'এই পাতা খোলার পর পত্রটি অন্য জায়গা থেকে বদলেছে। নিচের লেখা আপনার; আগেরটি দেখতে পাতাটি নতুন ট্যাবে খুলুন। আবার "সংরক্ষণ" দিলে আপনার লেখা থাকবে।'];
            }
            // what the form showed is the stored letter with the empty boxes filled in, so that is what a change is measured against
            $before = $letter->exists ? self::normalized(Appointment::whole($letter->data, $user)) : [];
            $after = self::normalized($data);
            $changes = array_keys(array_filter(Appointment::FIELDS, fn ($_, $key) => ($before[$key] ?? '') !== ($after[$key] ?? ''), ARRAY_FILTER_USE_BOTH));
            // an unsigned letter of an earlier form moves to the present one when it is saved
            $changed = !$letter->exists || $changes || (!$letter->consented_at && Appointment::form($letter->data) < 3);
            // a letter for the time after the signed one ended (or will end) does not touch that one
            $season = $letter->exists && $letter->consented_at && $data['start_date'] > (string) $letter->lastDay();
            $wiped = $changed && $letter->consented_at;
            if ($wiped && !$season && !$request->boolean('confirm_resign')) {
                return ['confirm_resign' => 'প্রার্থী এই পত্রে স্বাক্ষর করেছেন। বদল সংরক্ষণ করলে আবার স্বাক্ষর লাগবে — নিচের ঘরে টিক দিয়ে সংরক্ষণ করুন।'];
            }
            $open = $letter->released_at && !$season && !$draft;
            if ($changed && $open && $missing) {
                return ['release' => 'পত্রটি প্রার্থীর সামনে খোলা, তাই অসম্পূর্ণ রাখা যাবে না। বাকি: ' . implode(', ', $missing) . '। পূরণ করুন, অথবা "খসড়া রাখুন" চাপুন।'];
            }
            // consent belongs to the text that was read: only a really changed letter has to be accepted again.
            // An unchanged one keeps its stored data, so the version the candidate signed stays the same.
            if ($changed) {
                $this->replaceText($letter, $data, $changes, $season ? 'season' : 'changed');
                $letter->fill(['updated_by' => auth()->id(), 'edited_at' => now()]);
            }
            if ($draft && !$letter->consented_at) {
                $letter->fill(['released_at' => null, 'viewed_at' => null]);
            }
            $letter->save();

            return ['done' => match (true) { $season && $wiped => 'season', (bool) $wiped => 'wiped', default => 'saved' }, 'changes' => $changes];
        });
        if (!isset($result['done'])) {
            return back()->withInput($request->except('base_version'))->withErrors($result);
        }

        $request->boolean('make_default') && $this->keepAsDefault($data);
        SecurityAuditService::log('APPOINTMENT_LETTER_SAVED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'result' => $result['done'], 'changed' => $result['changes']]);

        $told = '';
        if ($release) {
            if ($why = $this->flow->open($user)) {
                return redirect()->route('admin.registrations.appointment', $user)->with('error', $why);
            }
            $told = $this->flow->tell($user->fresh(), $request->boolean('tell_email'), $request->boolean('tell_sms'));
        }
        if ($then === 'print') {
            return redirect()->route('admin.registrations.appointment-print', $user);
        }
        $message = match (true) {
            $release                    => 'সংরক্ষণ হয়েছে। প্রার্থী এখন নিজের অ্যাকাউন্টে পত্রটি দেখে স্বাক্ষর করতে পারবেন।' . ($told ?: ' সাইট থেকে কোনো বার্তা যায়নি; "প্রার্থীকে জানান" থেকে জানাতে পারেন।'),
            $result['done'] === 'season' => 'নতুন মেয়াদের পত্র তৈরি হয়েছে। আগের স্বাক্ষরিত পত্র নিজের মেয়াদ পর্যন্ত কার্যকর, "আগের সংস্করণ"-এ আছে।',
            $result['done'] === 'wiped' => 'সংরক্ষণ হয়েছে। পত্র বদলেছে, তাই প্রার্থীকে আবার স্বাক্ষর করতে হবে। নতুন স্বাক্ষর না হওয়া পর্যন্ত আগেরটিই কার্যকর; সেটি "আগের সংস্করণ"-এ আছে।',
            $draft                      => 'খসড়া হিসেবে রাখা হয়েছে। প্রার্থী এখন পত্রটি দেখতে পাচ্ছেন না।',
            default                     => 'নিয়োগপত্র সংরক্ষণ করা হয়েছে।' . ($user->reg_status === User::STATUS_APPROVED ? ' দুই পক্ষের স্বাক্ষরের পর "পত্রের বেতন চালু করুন" চাপলে অঙ্কগুলো সেলারের হিসাবে বসবে।' : ''),
        };

        return redirect()->route('admin.registrations.appointment', $user)->with('success', $message);
    }

    /** The wording of this letter becomes what the next letters of its kind start with. The kept signature stays where it is. */
    private function keepAsDefault(array $data): void
    {
        DB::transaction(function () use ($data) {
            $shared = AppointmentLetter::shared(true) ?? new AppointmentLetter(['user_id' => null, 'data' => []]);
            $text = array_intersect_key($data, Appointment::WORDING);
            $kept = (array) $shared->data;
            $shared->fill(['data' => Appointment::isFair($data) ? $text + $kept : ['regular' => $text] + $kept, 'updated_by' => auth()->id(), 'edited_at' => now()])->save();
        });
        SecurityAuditService::log('APPOINTMENT_DEFAULT_SAVED', ['staff_id' => auth()->id(), 'kind' => $data['kind']]);
    }

    /** New text: what was given to the old one (signatures, QR, being read) is put away with the old text. */
    private function replaceText(AppointmentLetter $letter, array $data, array $changes, string $reason): void
    {
        // only a text somebody has signed or could have read is worth keeping
        if ($letter->exists && ($letter->consented_at || $letter->issued_at || $letter->released_at)) {
            $this->archive($letter, $reason, $changes);
            $letter->revision = $reason === 'season' ? 1 : $letter->revision + 1;
        }
        if ($reason === 'season') {
            $letter->fill(['released_at' => null, 'requests' => null]);
        }
        $this->clearSignatures($letter);
        $letter->data = $data;
    }

    private function archive(AppointmentLetter $letter, string $reason, array $changes = []): void
    {
        $letter->versions()->create(['replaced_by' => auth()->id(), 'reason' => $reason, 'changes' => $changes ?: null]
            + $letter->only(['revision', 'data', 'signature', 'issuer_signature', 'issued_at', 'issued_by', 'consented_at', 'consent_ip', 'consent_agent', 'verify_token', 'extended_to', 'extended_pay']));
    }

    private function clearSignatures(AppointmentLetter $letter): void
    {
        // without the token the old paper's QR leads to the old text, not to this one
        $letter->fill(array_fill_keys(['issuer_signature', 'issued_at', 'issued_by', 'viewed_at', 'consent_agent', 'request_note', 'request_at', 'verify_token',
            'consented_at', 'consent_ip', 'signature', 'extended_to', 'extended_pay'], null));
    }

    /** Takes a signed letter back before anyone has been appointed on it. */
    public function withdraw(User $user)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 409, AppointmentFlow::UPDATE_FIRST);
        $page = redirect()->route('admin.registrations.appointment', $user);
        if ($user->reg_status === User::STATUS_APPROVED) {
            return $page->with('error', 'নিয়োগ চালু আছে। পত্র প্রত্যাহার করতে আগে অবস্থা "অপেক্ষমাণ" করুন, তাহলে ড্যাশবোর্ডও বন্ধ হবে।');
        }
        $done = DB::transaction(function () use ($user) {
            $letter = AppointmentLetter::where('user_id', $user->id)->whereNotNull('consented_at')->lockForUpdate()->first();
            if (!$letter) {
                return false;
            }
            $this->archive($letter, 'withdrawn');
            $this->clearSignatures($letter);
            $letter->fill(['released_at' => null, 'revision' => $letter->revision + 1])->save();

            return true;
        });
        if (!$done) {
            return $page->with('error', 'স্বাক্ষরিত কোনো পত্র নেই।');
        }
        SecurityAuditService::log('APPOINTMENT_LETTER_WITHDRAWN', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

        return $page->with('success', 'পত্রটি প্রত্যাহার করা হয়েছে। ওই কাগজের QR এখন "প্রত্যাহার করা" দেখাবে।');
    }

    /** The fair was lengthened, or the appointment runs on: a later last day, and pay for the added days when the pay is one sum. */
    public function extend(Request $request, User $user)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 409, AppointmentFlow::UPDATE_FIRST);
        $page = redirect()->to(route('admin.registrations.appointment', $user) . '#ap-extend');
        $request->merge(['extended_pay' => str_replace([',', '৳', ' '], '', Bn::latin((string) $request->input('extended_pay')))]);
        $data = $request->validate(['extended_to' => 'required|date_format:Y-m-d', 'extended_pay' => 'nullable|numeric|min:0|max:99999999|decimal:0,2'],
            ['extended_to.*' => 'নতুন শেষ তারিখ দিন।', 'extended_pay.*' => 'বাড়তি সম্মানী টাকায় লিখুন।']);

        $no = fn (string $why) => ValidationException::withMessages(['extended_to' => $why])->redirectTo($page->getTargetUrl());
        DB::transaction(function () use ($user, $data, $no) {
            $letter = AppointmentLetter::where('user_id', $user->id)->whereNotNull('consented_at')->lockForUpdate()->first();
            if (!$letter || $user->reg_status === User::STATUS_REJECTED) {
                throw $no('কেবল স্বাক্ষরিত ও চালু পত্রের মেয়াদ বাড়ানো যায়।');
            }
            if ($data['extended_to'] <= $letter->lastDay()) {
                throw $no('নতুন তারিখ এখনকার শেষ তারিখের (' . Bn::date($letter->lastDay()) . ') পরে হতে হবে।');
            }
            $kind = Appointment::isFair($letter->data) ? 'fair' : 'regular';
            if (Carbon::parse($letter->data['start_date'])->diffInDays(Carbon::parse($data['extended_to'])) + 1 > Appointment::LONGEST[$kind]) {
                throw $no('সব মিলিয়ে মেয়াদ ' . Bn::digits(Appointment::LONGEST[$kind]) . ' দিনের বেশি হতে পারে না। নতুন পত্র দিন।');
            }
            $letter->fill(['extended_to' => $data['extended_to'], 'extended_pay' => (float) ($data['extended_pay'] ?? 0)])->save();
            // a pay plan taken from this letter runs on with it
            if ($user->reg_status === User::STATUS_APPROVED && $user->payPlan?->letter_code === $letter->fingerprint() && $why = $this->flow->startPay($user, $letter)) {
                throw $no($why);     // the new date is not kept without its pay
            }
        });
        \App\Models\SellerNotice::tell($user->id, 'আপনার নিয়োগের মেয়াদ ' . Bn::date($data['extended_to']) . ' পর্যন্ত বাড়ানো হয়েছে।', '/seller-appointment');
        SecurityAuditService::log('APPOINTMENT_EXTENDED', ['staff_id' => auth()->id(), 'seller_id' => $user->id] + $data);

        return $page->with('success', 'মেয়াদ ' . Bn::date($data['extended_to']) . ' পর্যন্ত বাড়ানো হয়েছে।');
    }

    /** The authority's own digital signature: drawn, uploaded, or the one kept from before. */
    public function issue(Request $request, User $user)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 409, AppointmentFlow::UPDATE_FIRST);
        $letter = AppointmentLetter::where('user_id', $user->id)->firstOrFail();
        $back = redirect()->to(route('admin.registrations.appointment', $user) . '#ap-issue');

        if ($request->input('source') === 'remove') {
            if ($letter->consented_at) {
                return $back->with('error', 'দুই পক্ষের স্বাক্ষর হওয়া পত্র থেকে শুধু কর্তৃপক্ষের স্বাক্ষর সরানো যায় না। দরকার হলে পত্রটি প্রত্যাহার করুন।');
            }
            $letter->update(['issuer_signature' => null, 'issued_at' => null, 'issued_by' => null]);
            SecurityAuditService::log('APPOINTMENT_LETTER_ISSUE_REMOVED', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

            return $back->with('success', 'কর্তৃপক্ষের স্বাক্ষর সরানো হয়েছে।');
        }

        $request->validate(['signature' => 'nullable|string|max:400000', 'signature_file' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:5120',
            'version' => 'required|string'], ['signature_file.*' => 'স্বাক্ষরের ছবি PNG, JPG বা WebP হতে হবে, সর্বোচ্চ ৫ এমবি।', 'signature.max' => 'স্বাক্ষরটি আবার দিন।']);
        if (!hash_equals($letter->version(), (string) $request->input('version'))) {
            return $back->withErrors(['signature' => 'পত্রটি এর মধ্যে বদলেছে। আবার দেখে স্বাক্ষর দিন।']);
        }
        if ($user->reg_status === User::STATUS_REJECTED) {
            return $back->withErrors(['signature' => 'আবেদনটি বাতিল করা আছে, এই পত্রে স্বাক্ষর বসানো যাবে না।']);
        }
        if (Appointment::past($letter->lastDay())) {
            return $back->withErrors(['signature' => 'পত্রের মেয়াদ শেষ, তাই আর স্বাক্ষর বসানো যাবে না।']);
        }
        if ($missing = Appointment::missing($letter->data)) {
            return $back->withErrors(['signature' => 'স্বাক্ষরের আগে লাগবে: ' . implode(', ', $missing) . '।']);
        }
        $shared = AppointmentLetter::shared();
        $kept = $request->input('source') === 'kept';
        if ($kept && self::name($shared?->kept_signatory) !== self::name($letter->data['signatory'])) {
            return $back->withErrors(['signature' => 'রাখা স্বাক্ষরটি "' . ($shared?->kept_signatory ?: 'নাম জানা নেই') . "\"-এর, আর এই পত্রে স্বাক্ষরকারী \"{$letter->data['signatory']}\"। নতুন করে স্বাক্ষর দিন।"]);
        }
        $signature = match (true) {
            $kept                               => $shared->issuer_signature,
            $request->hasFile('signature_file') => SignatureImage::fromFile($request->file('signature_file')->getRealPath()),
            default                             => SignatureImage::fromDataUri((string) $request->input('signature')),
        };
        if (!$signature) {
            return $back->withErrors(['signature' => 'স্বাক্ষর পাওয়া যায়নি। ঘরে স্বাক্ষর আঁকুন, অথবা সাদা কাগজে করা স্বাক্ষরের পরিষ্কার ছবি দিন।']);
        }

        $letter->update(['issuer_signature' => $signature, 'issued_at' => now(), 'issued_by' => auth()->id()]);
        if ($request->boolean('keep')) {
            $this->keepSignature($signature, $letter->data['signatory']);
        }
        SecurityAuditService::log('APPOINTMENT_LETTER_ISSUED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'version' => $letter->version()]);

        if ($letter->consented_at && $user->reg_status !== User::STATUS_APPROVED) {
            return redirect()->to(route('admin.registrations.appointment', $user) . '#ap-appoint')->with('success', 'স্বাক্ষর বসেছে। এখন নিচের "নিয়োগ দিন" চাপুন।');
        }

        return $back->with('success', 'পত্রে কর্তৃপক্ষের ডিজিটাল স্বাক্ষর বসেছে।');
    }

    private function keepSignature(?string $signature, ?string $name): void
    {
        DB::transaction(function () use ($signature, $name) {
            $shared = AppointmentLetter::shared(true) ?? new AppointmentLetter(['user_id' => null, 'data' => []]);
            $shared->fill(['data' => $shared->data ?? [], 'issuer_signature' => $signature, 'kept_signatory' => $name, 'updated_by' => auth()->id()])->save();
        });
        SecurityAuditService::log($signature ? 'APPOINTMENT_SIGNATURE_KEPT' : 'APPOINTMENT_SIGNATURE_FORGOTTEN', ['staff_id' => auth()->id(), 'signatory' => $name]);
    }

    /** The signature kept for later letters is thrown away; letters that carry it already are not touched. */
    public function forgetSignature(User $user)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 409, AppointmentFlow::UPDATE_FIRST);
        $this->keepSignature(null, null);

        return redirect()->to(route('admin.registrations.appointment', $user) . '#ap-issue')->with('success', 'রাখা স্বাক্ষরটি মুছে ফেলা হয়েছে। আগে যেসব পত্রে বসেছে, সেগুলো আগের মতোই আছে।');
    }

    /** The candidate's question has been dealt with, with an answer they can read or without one. */
    public function requestDone(Request $request, User $user)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 409, AppointmentFlow::UPDATE_FIRST);
        $reply = trim((string) ($request->validate(['reply' => 'nullable|string|max:1000'], ['reply.*' => 'উত্তর ১০০০ অক্ষরের মধ্যে লিখুন।'])['reply'] ?? ''));
        DB::transaction(function () use ($user, $reply) {
            $letter = AppointmentLetter::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $talk = $letter->conversation();
            if (!$talk && $letter->request_note) {
                $talk[] = ['at' => (string) $letter->request_at, 'note' => $letter->request_note];     // asked before the history was kept
            }
            if ($talk) {
                $talk[array_key_last($talk)] += ['reply' => $reply, 'reply_at' => now()->toDateTimeString(), 'by' => auth()->user()->name];
            }
            $letter->fill(['requests' => $talk ?: null, 'request_note' => null, 'request_at' => null])->save();
        });

        return redirect()->route('admin.registrations.appointment', $user)->with('success', $reply !== '' ? 'উত্তর দেওয়া হয়েছে। প্রার্থী পত্রের পাতায় দেখতে পাবেন।' : 'প্রশ্নটি দেখা হয়েছে হিসেবে রাখা হলো।');
    }

    /** An earlier text of the letter with the signatures it carried. */
    public function oldVersion(User $user, int $version)
    {
        $this->authorizeFor($user);
        abort_unless(AppointmentLetter::ready(), 404);
        $old = AppointmentLetter::where('user_id', $user->id)->firstOrFail()->versions()->whereKey($version)->firstOrFail();

        return $this->strict('admin.registrations.appointment-print', [
            'user' => $user, 'data' => Appointment::whole($old->data, $user), 'own' => false, 'letter' => $old, 'old' => true,
        ], "'none'");
    }

    /** What the letter would look like with what is in the form now, shown in a window of the form page. Nothing is saved. */
    public function preview(Request $request, User $user)
    {
        $this->authorizeFor($user);
        try {
            $data = $this->letterData($request, $user);
        } catch (ValidationException $e) {
            // a redirect would load the whole form inside the preview window
            return $this->strict('admin.registrations.appointment-preview-errors', ['messages' => $e->validator->errors()->all()], "'none'", "'self'");
        }
        $letter = AppointmentLetter::where('user_id', $user->id)->first();
        // the number the paper would carry once this is saved
        $next = $letter && ($letter->released_at || $letter->consented_at || $letter->issued_at)
            && self::normalized(Appointment::whole($letter->data, $user)) !== self::normalized($data) ? $letter->revision + 1 : $letter?->revision;
        if ($letter?->consented_at && $data['start_date'] > (string) $letter->lastDay()) {
            $next = 1;
        }

        return $this->strict('admin.registrations.appointment-print', [
            'user' => $user, 'data' => $data, 'own' => false, 'letter' => null, 'preview' => true, 'revision' => $next,
        ], "'none'", "'self'");
    }

    /** The checked form, with emptied wording back at the default. */
    private function letterData(Request $request, User $user): array
    {
        $numbers = ['year', 'salary', 'commission_percent', 'arrive_minutes', 'pay1_amount', 'monthly_target', 'target_bonus', 'team_target', 'allowance_daily'];
        if (is_string($share = $request->input('target_bonus')) && str_contains($share, '%')) {
            // read as money it would become ৳2
            throw ValidationException::withMessages(['target_bonus' => 'টার্গেট বোনাসের ঘরে টাকার অঙ্ক লিখুন। শতাংশ হলে কমিশনের ঘরে লিখে নিয়মে "' . \App\Models\SellerPayPlan::TARGET_RULES['required'] . '" বাছুন।']);
        }
        foreach ($numbers as $key) {
            if (is_string($value = $request->input($key))) {
                $request->merge([$key => str_replace([',', '৳', '%', ' ', '/-'], '', Bn::latin($value))]);
            }
        }
        if (is_string($request->input('phone'))) {
            $request->merge(['phone' => trim(Bn::latin($request->input('phone')))]);
        }
        $request->merge(['kind' => $request->input('kind') ?: 'fair', 'target_rule' => $request->input('target_rule') ?: 'bonus', 'commission_base' => $request->input('commission_base') ?: 'collected']);
        $fair = $request->input('kind') === 'fair';
        if (!$fair) {
            $request->merge(['year' => substr((string) $request->input('start_date'), 0, 4)]);
        }
        $hired = $user->reg_status === User::STATUS_APPROVED;
        // a sign with a typing mistake would be printed as it is
        $placeholders = function (string $attribute, mixed $value, \Closure $fail) {
            preg_match_all('/\{[^{}\n]*\}/u', (string) $value, $found);
            $name = Appointment::WORDING[$attribute];
            if ($unknown = array_diff(array_unique($found[0]), Appointment::PLACEHOLDERS)) {
                $fail("\"{$name}\" অংশে অচেনা চিহ্ন আছে: " . implode(' ', $unknown) . '। তালিকা থেকে চিহ্ন বাছুন।');
            } elseif (strpbrk(str_replace($found[0], '', (string) $value), '{}') !== false) {
                $fail("\"{$name}\" অংশে একটি চিহ্নের বন্ধনী { } অসম্পূর্ণ আছে।");
            }
        };
        $has = fn (string $key) => (float) $request->input($key) > 0;
        $taka = ['nullable', 'numeric', 'regex:/^\d+(\.0+)?$/', 'min:0', 'max:99999999'];

        $data = $request->validate([
            'kind'               => ['required', 'in:' . implode(',', array_keys(Appointment::KINDS))],
            'event'              => ['nullable', 'string', 'max:120'],
            'year'               => ['required', 'digits:4', 'integer', 'between:2020,2100'],
            'publisher'          => ['required', 'string', 'max:150'],
            'letter_date'        => ['required', 'date_format:Y-m-d', 'before_or_equal:end_date',
                // someone already at work may get the paper afterwards
                fn ($a, $v, $fail) => !$hired && $v > (string) $request->input('start_date') ? $fail('পত্রের তারিখ কাজ শুরুর তারিখের পরে হতে পারে না।') : null],
            'name'               => ['required', 'string', 'max:150'],
            'father'             => ['nullable', 'string', 'max:120'],
            'mother'             => ['nullable', 'string', 'max:120'],
            'address'            => ['nullable', 'string', 'max:500'],
            'phone'              => ['nullable', 'string', 'max:40', fn ($a, $v, $fail) => preg_match('/^[\d+\-\s,\/()]+$/', $v) && strlen(preg_replace('/\D/', '', $v)) >= 11 ?: $fail('সঠিক মোবাইল নম্বর দিন (অন্তত ১১ সংখ্যা)।')],
            'salutation'         => ['required', 'in:' . implode(',', Appointment::SALUTATIONS)],
            'start_date'         => ['required', 'date_format:Y-m-d', fn ($a, $v, $fail) => !$fair || str_starts_with($v, (string) $request->input('year')) ?: $fail('শুরুর তারিখ মেলার সালের সঙ্গে মেলে না।')],
            'end_date'           => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', function ($a, $v, $fail) use ($request, $fair) {
                $start = (string) $request->input('start_date');
                $most = Appointment::LONGEST[$fair ? 'fair' : 'regular'];
                if (preg_match('/^\d{4}-\d\d-\d\d$/', $start) && preg_match('/^\d{4}-\d\d-\d\d$/', $v) && Carbon::parse($start)->diffInDays(Carbon::parse($v)) + 1 > $most) {
                    $fail(($fair ? 'মেলার নিয়োগ' : 'এক পত্রের মেয়াদ') . ' সর্বোচ্চ ' . Bn::digits($most) . ' দিনের হতে পারে।');
                }
            }],
            'salary'             => $taka,
            'timing'             => ['required', 'in:' . implode(',', array_keys(Appointment::TIMINGS))],
            'pay1_date'          => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'pay1_amount'        => [...$taka, fn ($a, $v, $fail) => $request->input('timing') !== 'two' || (float) $v < (float) $request->input('salary') ?: $fail('প্রথম কিস্তি মোট সম্মানীর চেয়ে কম হতে হবে।')],
            'pay2_date'          => ['nullable', 'date_format:Y-m-d', 'after_or_equal:' . ($request->input('timing') === 'two' && $request->filled('pay1_date') ? 'pay1_date' : 'start_date')],
            'commission_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'commission_base'    => ['required', 'in:' . implode(',', array_keys(\App\Models\SellerPayPlan::BASES))],
            'monthly_target'     => [...$taka, fn ($a, $v, $fail) => (float) $v <= 0 || $has('commission_percent') || $has('target_bonus') ?: $fail('টার্গেট দিলে কমিশনের হার অথবা বোনাসও দিন।')],
            'target_rule'        => ['required', 'in:' . implode(',', array_keys(\App\Models\SellerPayPlan::TARGET_RULES))],
            'target_bonus'       => [...$taka, fn ($a, $v, $fail) => (float) $v <= 0 || $has('monthly_target') ?: $fail('বোনাস দিতে হলে মাসিক টার্গেট লাগবে।')],
            'team_target'        => [...$taka, fn ($a, $v, $fail) => (float) $v <= 0 || $has('monthly_target') ?: $fail('সবার মিলে টার্গেট দিলে মাসিক টার্গেটও দিন।')],
            'target'             => ['nullable', 'string', 'max:250'],
            'allowance_daily'    => $taka,
            'allowance'          => ['nullable', 'string', 'max:300'],
            'arrive_minutes'     => ['nullable', 'integer', 'min:1', 'max:600'],
            'signatory'          => ['nullable', 'string', 'max:150'],
            'signatory_title'    => ['nullable', 'string', 'max:150'],
            'clauses'            => ['nullable', 'string', 'max:6000', $placeholders],
            'duties'             => ['nullable', 'string', 'max:6000', $placeholders],
            'terms'              => ['nullable', 'string', 'max:6000', $placeholders],
        ], [
            'required'                => ':attribute দিন।',
            'end_date.after_or_equal' => 'শেষের তারিখ শুরুর তারিখের আগে হতে পারে না।',
            'after_or_equal'          => ':attribute আগের তারিখের পরে হতে হবে।',
            'letter_date.before_or_equal' => 'পত্রের তারিখ মেয়াদ শেষের পরে হতে পারে না।',
            'numeric'                 => ':attribute সংখ্যায় লিখুন।',
            'integer'                 => ':attribute পূর্ণ সংখ্যায় লিখুন।',
            'regex'                   => ':attribute পূর্ণ টাকায় লিখুন, পয়সা ছাড়া।',
            'decimal'                 => ':attribute দশমিকের পর দুই ঘর পর্যন্ত লিখুন।',
            'date_format'             => ':attribute সঠিক নয়।',
            'digits'                  => ':attribute চার অঙ্কে লিখুন।',
            'between'                 => ':attribute :min থেকে :max-এর মধ্যে দিন।',
            'in'                      => ':attribute তালিকা থেকে বাছুন।',
            'string'                  => ':attribute লেখায় দিন।',
            'max.string'              => ':attribute সর্বোচ্চ :max অক্ষর।',
            'max.numeric'             => ':attribute সর্বোচ্চ :max হতে পারে।',
            'min.numeric'             => ':attribute :min-এর কম হতে পারে না।',
        ], Appointment::FIELDS);

        // emptied wording goes back to the default
        $default = Appointment::defaultWording($data['kind']);
        foreach (array_keys(Appointment::WORDING) as $key) {
            $data[$key] = filled($data[$key] ?? null) ? $data[$key] : $default[$key];
        }
        if ($fair && blank($data['event'] ?? null)) {
            $data['event'] = 'অমর একুশে বইমেলা';
        }
        // boxes that do not belong to this way of paying are not on the form, and must not be left in the letter either
        if ($data['timing'] !== 'two') {
            $data['pay1_date'] = $data['pay1_amount'] = '';
        }
        if ($data['timing'] === 'monthly') {
            $data['pay2_date'] = '';
        }
        if (!$fair) {
            $data['team_target'] = '';
        }
        // a field the request did not carry is an empty one
        $data += array_fill_keys(array_keys(Appointment::FIELDS), '');
        foreach (['salary', 'pay1_amount', 'monthly_target', 'target_bonus', 'team_target', 'allowance_daily', 'commission_percent'] as $key) {
            $data[$key] = Appointment::plain($data[$key]);
        }

        return array_map(fn ($value) => str_replace("\r\n", "\n", (string) ($value ?? '')), $data + ['form' => Appointment::FORM]);
    }

    /** What the administrator wrote, in one spelling. Notes the site itself keeps with the letter are not a change of the text. */
    private static function normalized(array $data): array
    {
        $data = array_intersect_key($data, Appointment::FIELDS);
        $data['phone'] = preg_replace('/\D/', '', Bn::latin((string) ($data['phone'] ?? '')));
        foreach (['salary', 'pay1_amount', 'monthly_target', 'target_bonus', 'team_target', 'allowance_daily', 'commission_percent'] as $key) {
            $plain = Appointment::plain($data[$key] ?? '');
            $data[$key] = (float) $plain > 0 ? $plain : '';
        }
        $data = array_map(fn ($value) => trim(str_replace("\r\n", "\n", (string) $value)), $data);
        ksort($data);

        return $data;
    }

    /** A name to compare: spaces, dots and the way a letter is composed make no difference. */
    private static function name(?string $name): string
    {
        return AppointmentFlow::nameKey($name);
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
        // the text being changed is not theirs to see yet: the one they signed is what counts until then
        if (!$letter->visibleTo($request->user())) {
            $signed = $letter->inForce();

            return $this->strict('admin.registrations.appointment-print', ['user' => $request->user(), 'data' => Appointment::whole($signed->data, $request->user()),
                'own' => true, 'letter' => $signed, 'inForce' => true], "'none'");
        }
        if (AppointmentLetter::ready() && !$letter->viewed_at) {
            AppointmentLetter::whereKey($letter->id)->update(['viewed_at' => now()]);
        }

        return $this->sheet($request->user(), true);
    }

    public function accept(Request $request)
    {
        $user = $request->user();
        abort_unless($this->ownLetter($user)->visibleTo($user), 404);
        abort_unless(AppointmentLetter::ready(), 503, 'সাইটের হালনাগাদ চলছে। কিছুক্ষণ পরে আবার স্বাক্ষর দিন।');
        $request->validate(['agree' => 'accepted', 'version' => 'required|string', 'signature' => 'required|string|max:400000', 'typed_name' => 'nullable|string|max:60'],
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
            if (Appointment::missing($letter->data)) {
                return 'পত্রটি এখনও অসম্পূর্ণ। পূরণ হলে স্বাক্ষর করতে পারবেন।';
            }
            if (Appointment::expired($letter->data)) {
                return 'এই পত্রের মেয়াদ শেষ হয়ে গেছে। নতুন পত্রের জন্য অ্যাডমিনের সঙ্গে যোগাযোগ করুন।';
            }
            if ($request->filled('typed_name') && !in_array(self::name($request->input('typed_name')), [self::name($letter->data['name']), self::name($user->name)], true)) {
                return "নাম লিখে স্বাক্ষর করলে পত্রের নামটিই লিখতে হবে: {$letter->data['name']}। নামে ভুল থাকলে স্বাক্ষর না করে নিচ থেকে জানান।";
            }
            $letter->fill(['consented_at' => now(), 'consent_ip' => $request->ip(), 'signature' => $signature,
                'verify_token' => $letter->verify_token ?: Str::random(40),
                'consent_agent' => Str::limit((string) $request->userAgent(), 250, ''), 'request_note' => null, 'request_at' => null,
                // the letterhead as it was read: a later change of the site's address or logo must not alter a signed letter
                'data' => $letter->data + ['form' => '2', 'org_logo' => (string) Appointment::logo(true), 'papers' => $this->flow->papersLeft($user) ? '0' : '1'] + Appointment::letterhead()]);
            $letter->save();
            SecurityAuditService::log('APPOINTMENT_LETTER_ACCEPTED', ['seller_id' => $user->id, 'version' => $letter->version()]);

            return null;
        });

        if (!$error && ($letter = AppointmentLetter::where('user_id', $user->id)->first())) {
            \App\Models\AdminNotice::tell('letter', $user->name . ' নিয়োগপত্রে স্বাক্ষর করেছেন। অফিসের কাজ বাকি।', '/seller/dashboard?seller_id=' . $user->id, 'letter:' . $letter->id . ':' . $letter->consented_at?->timestamp);
        }

        return $error ? $back->withErrors(['agree' => $error]) : redirect()->route('appointment.mine');
    }

    /** Instead of signing, the candidate asks for something to be corrected or explained. */
    public function ask(Request $request)
    {
        $user = $request->user();
        $letter = $this->ownLetter($user);
        abort_unless(AppointmentLetter::ready() && $letter->visibleTo($user), 404);
        abort_if((bool) $letter->consented_at, 409);
        $note = trim($request->validateWithBag('ask', ['note' => 'required|string|min:5|max:1000'],
            ['note.*' => 'কী বদলাতে হবে বা কী জানতে চান, লিখুন (৫ থেকে ১০০০ অক্ষর)।'])['note']);
        DB::transaction(function () use ($letter, $note) {
            $letter = AppointmentLetter::whereKey($letter->id)->lockForUpdate()->first();
            $talk = $letter->conversation();
            // a question nobody has answered yet is written over, an answered one stays above the new one
            if ($talk && !isset($talk[array_key_last($talk)]['reply_at'])) {
                array_pop($talk);
            }
            $talk[] = ['at' => now()->toDateTimeString(), 'note' => $note];
            $letter->update(['request_note' => $note, 'request_at' => now(), 'requests' => array_slice($talk, -20)]);
        });
        SecurityAuditService::log('APPOINTMENT_LETTER_QUESTION', ['seller_id' => $user->id]);

        return redirect()->to(route('appointment.mine') . '#ask');
    }

    /** Where the QR leads. The letter is shown only to someone who also knows the candidate's mobile number. */
    public function verify(Request $request, string $token)
    {
        $letter = AppointmentLetter::whereNotNull('user_id')->where('verify_token', $token)->first();
        $version = null;
        if (!$letter) {
            // the paper of a letter that has been changed since
            $version = AppointmentLetter::ready() ? AppointmentLetterVersion::with('letter')->where('verify_token', $token)->first() : null;
            abort_unless($version?->letter, 404);
        }
        $user = User::withTrashed()->findOrFail(($letter ?? $version->letter)->user_id);
        // still good: the text in force while a new one waits for a signature, or a signed term that has its own dates
        $holds = !$version || $version->is($version->letter->inForce()) || ($version->reason === 'season' && $version->consented_at);
        if (!$holds) {
            return $this->strict('admin.registrations.appointment-verify', ['replaced' => $version->reason], "'none'");
        }
        $letter ??= $version;
        $shown = false;
        $error = null;

        if ($request->isMethod('post')) {
            $key = 'appointment-verify:' . sha1($token);
            $known = array_merge(AppointmentFlow::mobiles($user->phone), AppointmentFlow::mobiles($letter->data['phone'] ?? ''));
            if (RateLimiter::tooManyAttempts($key, 10)) {
                $error = 'অনেকবার চেষ্টা হয়েছে। এক ঘণ্টা পরে আবার চেষ্টা করুন।';
            } elseif (count($given = AppointmentFlow::mobiles($request->input('phone'))) === 1 && in_array($given[0], $known, true)) {
                $shown = true;
                RateLimiter::clear($key);
            } else {
                RateLimiter::hit($key, 3600);
                $error = 'মোবাইল নম্বরটি মেলেনি।';
            }
        }

        return $this->strict('admin.registrations.appointment-verify', compact('token', 'letter', 'user', 'shown', 'error') + ['waiting' => (bool) $version && $version->reason === 'changed'], "'self'");
    }

    /** "Appoint": the pay of the signed letter is started and the account approved in one step. For someone at work it starts the newly signed pay. */
    public function appoint(Request $request, User $user)
    {
        $this->authorizeFor($user);
        // the kept signature and the appointment in one step: both, or neither
        $sign = $request->input('sign') === 'kept';
        if ($why = $sign ? $this->flow->keptProblem($user) : $this->flow->blocks($user, false)) {
            return back()->withInput()->with('error', $why);
        }
        $letter = AppointmentLetter::where('user_id', $user->id)->first();
        if ($sign && !hash_equals($letter->version(), (string) $request->input('version'))) {
            return back()->with('error', 'পত্রটি এর মধ্যে বদলেছে। আবার দেখে স্বাক্ষর দিন।');
        }
        $given = [];
        $rules = ['monthly_salary' => 'salary', 'commission_percent' => 'commission_percent', 'monthly_target' => 'monthly_target', 'target_bonus' => 'target_bonus'];
        $request->validate(array_fill_keys(array_keys($rules), 'nullable|numeric|min:0|max:99999999')
            + ['commission_base' => 'nullable|in:collected,sales', 'target_rule' => 'nullable|in:bonus,required'], ['*' => 'বেতন, কমিশন ও টার্গেট সংখ্যায় লিখুন।']);
        $earlier = Appointment::form($letter->data) < 3;
        foreach ($rules as $posted => $key) {
            if (!$request->filled($posted)) {
                continue;
            }
            $value = (float) $request->input($posted);
            // the earlier letters gave no target or bonus in figures: those are set here
            if ($earlier && in_array($key, ['monthly_target', 'target_bonus'], true)) {
                $given[$key] = $value;
            } elseif (abs($value - (float) ($letter->data[$key] ?? 0)) > 0.001) {
                // the pay that starts must be the pay that was signed
                return back()->withInput()->with('error', 'স্বাক্ষরিত পত্রে ' . Appointment::FIELDS[$key] . ' ' . Bn::digits(Appointment::plain($letter->data[$key] ?: 0)) . ', এখানে ' . Bn::digits(Appointment::plain($value))
                    . '। আগে নিয়োগপত্র বদলে প্রার্থীর নতুন স্বাক্ষর নিন, অথবা পত্রের অঙ্কই রাখুন।');
            }
        }
        if ($earlier) {
            $given += array_filter($request->only(['commission_base', 'target_rule']));
        }

        $already = $user->reg_status === User::STATUS_APPROVED;
        try {
            DB::transaction(function () use ($request, $user, $letter, $sign, $already, $given) {
                if ($sign) {
                    $this->flow->placeKept($letter);
                }
                if ($why = $this->flow->appoint($user, $already || $request->boolean('papers_later'), $request->boolean('keep_roles'), $given)) {
                    throw new \DomainException($why);      // takes the signature off again
                }
            });
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $already ? "{$user->name} — নতুন পত্রের সম্মানী ও কমিশন হিসাবে চালু হলো।" : "{$user->name} — নিয়োগ দেওয়া হলো। সেলার ড্যাশবোর্ড চালু হয়েছে।");
    }

    private function sheet(User $user, bool $own)
    {
        $letter = AppointmentLetter::where('user_id', $user->id)->first();

        return $this->strict('admin.registrations.appointment-print', [
            'user' => $user, 'data' => Appointment::dataFor($user), 'own' => $own, 'letter' => $letter,
        ], $own ? "'self'" : "'none'");
    }

    /** data: images are the signature, the QR and the logo a signed letter carries, all made or checked by us. */
    private function strict(string $view, array $data, string $formAction, string $frame = "'none'")
    {
        return response()->view($view, $data, 200, [
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'self'; script-src 'self'; frame-ancestors {$frame}; base-uri 'none'; form-action {$formAction}",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function ownLetter(User $user): AppointmentLetter
    {
        $letter = AppointmentLetter::where('user_id', $user->id)->firstOrFail();
        // a signed paper stays readable for its owner, whatever the account has become since
        abort_unless(Appointment::appliesTo($user) || $letter->consented_at, 404);
        abort_unless($letter->visibleTo($user) || ($user->reg_status !== User::STATUS_REJECTED && $letter->inForce()), 404);

        return $letter;
    }

    private function authorizeFor(User $user): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(Appointment::appliesTo($user) || AppointmentLetter::where('user_id', $user->id)->whereNotNull('consented_at')->exists(), 404);
    }
}
