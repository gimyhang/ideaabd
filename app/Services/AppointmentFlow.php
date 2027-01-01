<?php

namespace App\Services;

use App\Models\AppointmentLetter;
use App\Models\SellerMonthClose;
use App\Models\SellerNotice;
use App\Models\SellerPayPlan;
use App\Models\User;
use App\Support\AccountRole;
use App\Support\Appointment;
use App\Support\Bn;
use App\Support\SellerLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * What happens to an appointment letter: opened to the candidate, told about, turned into a pay plan and an approved
 * account. Every page that can approve a representative asks blocks() first, so none of them is a way round the letter.
 */
class AppointmentFlow
{
    public const UPDATE_FIRST = 'আগে একবার ডেটাবেজ আপডেট দিন, তারপর নিয়োগপত্রের কাজ করা যাবে।';

    /** Why this representative cannot be approved yet; null when nothing is left. $pay: the pay plan has to be there already. */
    public function blocks(User $user, bool $pay = true): ?string
    {
        if (!AppointmentLetter::ready()) {
            return self::UPDATE_FIRST;
        }
        $letter = AppointmentLetter::where('user_id', $user->id)->first();

        return match (true) {
            !$letter                                 => 'আগে নিয়োগপত্র তৈরি করে প্রার্থীকে পাঠান।',
            !$letter->consented_at                   => 'প্রার্থী নিয়োগপত্রে এখনও স্বাক্ষর করেননি।',
            !$letter->issuer_signature               => 'নিয়োগপত্রে কর্তৃপক্ষের স্বাক্ষর এখনও বসেনি।',
            Appointment::past($letter->lastDay())    => 'নিয়োগপত্রের মেয়াদ শেষ হয়ে গেছে। মেয়াদ বাড়ান অথবা নতুন পত্র দিন।',
            $pay && !$user->payPlan()->exists()      => 'পত্রের সম্মানী ও কমিশন এখনও হিসাবে চালু হয়নি। নিয়োগপত্রের পাতা থেকে "নিয়োগ দিন" চাপুন।',
            default                                  => null,
        };
    }

    /** Why the office's kept signature cannot be put on this letter; null when it can. Only a letter the candidate has signed. */
    public function keptProblem(User $user): ?string
    {
        if (!AppointmentLetter::ready()) {
            return self::UPDATE_FIRST;
        }
        $letter = AppointmentLetter::where('user_id', $user->id)->first();
        $kept = AppointmentLetter::shared();

        return match (true) {
            !$letter?->consented_at                        => 'প্রার্থী নিয়োগপত্রে এখনও স্বাক্ষর করেননি।',
            (bool) $letter->issuer_signature               => 'পত্রে কর্তৃপক্ষের স্বাক্ষর আগেই বসেছে। পাতাটি আবার দেখুন।',
            $user->reg_status === User::STATUS_REJECTED    => 'আবেদনটি বাতিল করা আছে, এই পত্রে স্বাক্ষর বসানো যাবে না।',
            Appointment::past($letter->lastDay())          => 'পত্রের মেয়াদ শেষ, তাই আর স্বাক্ষর বসানো যাবে না।',
            Appointment::missing($letter->data) !== []     => 'স্বাক্ষরের আগে লাগবে: ' . implode(', ', Appointment::missing($letter->data)) . '।',
            !$kept?->issuer_signature                      => 'কোনো স্বাক্ষর রাখা নেই। নিয়োগপত্রের পাতায় স্বাক্ষর দিন।',
            self::nameKey($kept->kept_signatory) !== self::nameKey($letter->data['signatory'] ?? '') => 'রাখা স্বাক্ষরটি এই পত্রের স্বাক্ষরকারীর নয়। নিয়োগপত্রের পাতায় নতুন স্বাক্ষর দিন।',
            default                                        => null,
        };
    }

    public function placeKept(AppointmentLetter $letter): void
    {
        $letter->update(['issuer_signature' => AppointmentLetter::shared()->issuer_signature, 'issued_at' => now(), 'issued_by' => auth()->id()]);
        SecurityAuditService::log('APPOINTMENT_LETTER_ISSUED', ['staff_id' => auth()->id(), 'seller_id' => $letter->user_id, 'version' => $letter->version()]);
    }

    /** A name to compare: spaces, dots and the way a letter is composed make no difference. */
    public static function nameKey(?string $name): string
    {
        $name = class_exists(\Normalizer::class) ? (\Normalizer::normalize((string) $name, \Normalizer::FORM_C) ?: (string) $name) : (string) $name;
        $name = strtr($name, ["\u{09AF}\u{09BC}" => "\u{09DF}", "\u{09A1}\u{09BC}" => "\u{09DC}", "\u{09A2}\u{09BC}" => "\u{09DD}"]);

        return mb_strtolower(preg_replace('/[\s.।:\x{200B}-\x{200D}]+/u', '', $name));
    }

    /** Papers an employee has to hand in. @return string[] */
    public function papersLeft(User $user): array
    {
        $reg = is_array($user->reg_data) ? $user->reg_data : [];

        return array_values(array_filter([
            empty($reg['nid_file']) ? 'জাতীয় পরিচয়পত্র' : null,
            !$user->avatar && empty($reg['avatar']) ? 'ছবি' : null,
        ]));
    }

    /** Lets the candidate read the letter. A waiting (or refused) applicant is waiting again; someone at work keeps working. @return string|null why not */
    public function open(User $user): ?string
    {
        if (!AppointmentLetter::ready()) {
            return self::UPDATE_FIRST;
        }
        $letter = AppointmentLetter::where('user_id', $user->id)->first();
        if (!$letter) {
            return 'আগে নিয়োগপত্রের পাতায় তথ্য পূরণ করে সংরক্ষণ করুন।';
        }
        if (!$letter->consented_at && ($missing = Appointment::missing($letter->data))) {
            return 'প্রার্থীকে পাঠানোর আগে লাগবে: ' . implode(', ', $missing) . '।';
        }
        if (Appointment::past($letter->lastDay())) {
            return 'পত্রের মেয়াদ শেষ হয়ে গেছে। আগে তারিখ বদলান।';
        }
        if ($user->reg_status !== User::STATUS_APPROVED) {
            app(AccountApproval::class)->putBack($user, 'seller');
        }
        if (!$letter->released_at) {
            $letter->update(['released_at' => now(), 'viewed_at' => null]);
        }
        $user->unsetRelation('appointmentLetter');
        SecurityAuditService::log('APPOINTMENT_LETTER_RELEASED', ['staff_id' => auth()->id(), 'seller_id' => $user->id]);

        return null;
    }

    /** The candidate no longer sees the unsigned letter. */
    public function shut(User $user): void
    {
        AppointmentLetter::where('user_id', $user->id)->update(['released_at' => null] + (AppointmentLetter::ready() ? ['viewed_at' => null] : []));
        $user->unsetRelation('appointmentLetter');
    }

    /** Tells the candidate that a letter waits. @return string what was sent, for the administrator */
    public function tell(User $user, bool $email, bool $sms): string
    {
        if ($user->reg_status === User::STATUS_APPROVED) {
            SellerNotice::tell($user->id, 'আপনার নিয়োগপত্র প্রস্তুত। পড়ে ডিজিটাল স্বাক্ষর দিন।', '/seller-appointment');
        }
        $sent = $failed = [];
        if ($email) {
            if (!AccountRole::realEmail($user->email)) {
                $failed[] = 'ইমেইল (ঠিকানা নেই)';
            } else {
                try {
                    Mail::to($user->email)->send(new \App\Mail\AppointmentLetterMail($user));
                    $sent[] = 'ইমেইল';
                } catch (\Throwable $e) {
                    Log::warning('Appointment letter e-mail failed: ' . $e->getMessage());
                    $failed[] = 'ইমেইল';
                }
            }
        }
        if ($sms) {
            $phone = self::mobiles($user->appointmentLetter?->data['phone'] ?? '')[0] ?? self::mobiles($user->phone)[0] ?? null;
            try {
                $ok = $phone && SmsService::send($phone, 'আপনার নিয়োগপত্র প্রস্তুত। লগইন করে পড়ুন ও স্বাক্ষর দিন: ' . route('appointment.mine'), ['purpose' => 'notification']);
            } catch (\Throwable $e) {
                Log::warning('Appointment letter SMS failed: ' . $e->getMessage());
                $ok = false;
            }
            $ok = is_array($ok) ? (bool) ($ok['success'] ?? false) : (bool) $ok;
            $ok ? $sent[] = 'এসএমএস' : $failed[] = 'এসএমএস';
        }

        return ($sent ? ' জানানো হয়েছে: ' . implode(' ও ', $sent) . '।' : '')
            . ($failed ? ' পাঠানো যায়নি: ' . implode(' ও ', $failed) . '। "প্রার্থীকে জানান" থেকে নিজে জানান।' : '');
    }

    /**
     * Appoints: the pay of the signed letter goes into the accounts and the account is approved, both or neither.
     * For someone already approved only the pay is started. $given: figures an earlier form of the letter did not carry.
     *
     * @return string|null why not
     */
    public function appoint(User $user, bool $papersLater, bool $keepRoles, array $given = []): ?string
    {
        if ($user->reg_status === User::STATUS_REJECTED) {
            return 'আবেদনটি বাতিল করা আছে। আগে নিবন্ধন পাতা থেকে অবস্থা বদলান।';
        }
        if ($why = $this->blocks($user, false)) {
            return $why;
        }
        if (!$papersLater && ($left = $this->papersLeft($user))) {
            return 'প্রার্থী এখনও জমা দেননি: ' . implode(' ও ', $left) . '। জমা নিন, অথবা "কাগজ পরে নেব" ঘরে টিক দিন।';
        }

        return DB::transaction(function () use ($user, $keepRoles, $given) {
            // a letter being changed at this moment is not appointed from
            $letter = AppointmentLetter::where('user_id', $user->id)->whereNotNull('consented_at')->lockForUpdate()->first();
            if (!$letter) {
                return 'পত্রটি এর মধ্যে বদলেছে। পাতাটি আবার দেখুন।';
            }
            if ($why = $this->startPay($user, $letter, $given)) {
                return $why;
            }
            if ($user->reg_status !== User::STATUS_APPROVED) {
                app(AccountApproval::class)->approve($user, null, $keepRoles);
            }
            SecurityAuditService::log('SELLER_APPOINTED', ['staff_id' => auth()->id(), 'seller_id' => $user->id, 'version' => $letter->version()]);

            return null;
        });
    }

    /** The figures of the letter as the seller's pay plan. @return string|null why not */
    public function startPay(User $user, AppointmentLetter $letter, array $given = []): ?string
    {
        $plan = Appointment::plan($letter->data, $letter->lastDay(), (float) $letter->extended_pay, $given);
        $first = substr($plan['start_date'], 0, 7);
        $last = substr($plan['end_date'], 0, 7);
        $newest = SellerPayPlan::where('user_id', $user->id)->orderByDesc('effective_month')->first();
        $latest = $newest?->effective_month;
        // pay for this very term is put right where it stands, as long as none of its months has been closed
        if ($latest && $latest < $first && !SellerMonthClose::whereBetween('month', [$first, $last])->exists() && $newest->start_date && $newest->start_date->format('Y-m-d') >= $plan['start_date']) {
            $first = $latest;
        }
        // someone with no plan at all gets it now, although the first day may still be ahead; an earlier plan runs on until then
        $month = $latest ? max($first, $latest) : min($first, now()->format('Y-m'));
        while (SellerLedger::closed($month)) {
            if (!$latest && $plan['salary_mode'] === 'monthly' && $month >= $first) {
                return Bn::digits($month) . ' মাসের হিসাব বন্ধ, তাই ওই মাসের সম্মানী বসানো যাচ্ছে না। মাসটি খুলুন অথবা পত্রের শুরুর তারিখ বদলান।';
            }
            $month = Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');
        }
        if ($month > max($last, $first)) {
            return 'পত্রের মেয়াদের সব মাসের হিসাব বন্ধ হয়ে গেছে, তাই সম্মানী বসানো যাচ্ছে না।';
        }
        // one sum for the whole term, but the first months are already counted: the rest of it is for the months from here on
        if ($month > $first && $plan['salary_mode'] === 'term' && $plan['monthly_salary'] > 0) {
            $counted = 0.0;
            foreach ($latest ? SellerPayPlan::history($user->id) : [] as $m => $row) {
                $counted += $m >= $first && $m < $month ? $row['salary'] : 0.0;
            }
            $plan['monthly_salary'] = max(0.0, round($plan['monthly_salary'] - $counted, 2));
            $plan['start_date'] = $month . '-01';
        }

        $before = SellerPayPlan::forMonth($user->id, $month);
        $commission = $plan['pay_type'] !== 'salary';
        SellerPayPlan::updateOrCreate(['user_id' => $user->id, 'effective_month' => $month], $plan + [
            'rates'       => $commission ? SellerPayPlan::keepingOldRate($user->id, $month, $before?->rates, (float) $plan['commission_percent'], max($month . '-01', min((string) $plan['start_date'], $month . '-31'))) : null,      // special rates of books and categories are not in the letter
            'note'        => $before?->note,
            'letter_code' => $letter->fingerprint(),
            'updated_by'  => auth()->id(),
        ]);
        $user->unsetRelation('payPlan');
        SellerNotice::tell($user->id, 'নিয়োগপত্র অনুযায়ী আপনার সম্মানী/কমিশন হিসাবে চালু হয়েছে।', '/seller/pay');

        return null;
    }

    /** The plan now in the accounts is not what the letter in force says. @return string[] */
    public function payDiffers(User $user): array
    {
        if (!AppointmentLetter::ready() || !($plan = $user->payPlan)) {
            return [];
        }
        $letter = AppointmentLetter::where('user_id', $user->id)->first();
        $data = $letter?->consented_at ? $letter->data : $letter?->inForce()?->data;

        return $data ? Appointment::differences($data, $plan) : [];
    }

    /** @return list<string> every mobile number written in the box, by its last eleven digits: +880 and Bangla digits compare equal */
    public static function mobiles(mixed $text): array
    {
        $found = [];
        foreach (preg_split('/[,;\/|]/', Bn::latin(is_string($text) ? $text : '')) as $part) {
            $digits = preg_replace('/\D/', '', $part);
            // two numbers with only a space between them
            preg_match_all('/01\d{9}/', $digits, $mobile);
            $found = array_merge($found, $mobile[0] ?: (strlen($digits) >= 11 ? [substr($digits, -11)] : []));
        }

        return array_values(array_unique($found));
    }
}
