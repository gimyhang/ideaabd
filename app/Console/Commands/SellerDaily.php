<?php

namespace App\Console\Commands;

use App\Models\SellerCustomer;
use App\Models\SellerDocument;
use App\Models\SellerNotice;
use App\Models\User;
use App\Support\Bn;
use App\Support\SellerCustomers;
use App\Support\SellerLedger;
use App\Support\SellerReport;
use App\Support\SellerRules;
use App\Support\SellerScore;
use App\Support\SellerSms;
use App\Support\SiteSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/** Once a day for the sellers: honours, papers running out, reminders to customers, and the report by e-mail. */
class SellerDaily extends Command
{
    protected $signature = 'sellers:daily';
    protected $description = 'Seller contests, expiring papers, payment reminders by SMS and e-mailed reports';

    /** Days between two reminders to one customer. */
    private const AGAIN = 7;

    public function handle(): int
    {
        if (!SellerRules::ready() || !SellerLedger::ready()) {
            return self::SUCCESS;
        }
        SellerScore::honours();

        foreach (SellerDocument::whereNull('warned_at')->where('expires_on', '<=', today()->addDays(30)->toDateString() . ' 23:59:59')->get() as $doc) {
            SellerNotice::tell($doc->user_id, "“{$doc->name}”-এর মেয়াদ " . Bn::date($doc->expires_on) . ' পর্যন্ত। নতুন করে নিন।', '/seller/office');
            $doc->update(['warned_at' => now()]);
        }

        foreach (User::where('role', User::ROLE_SELLER)->where('is_active', true)->where('reg_status', User::STATUS_APPROVED)->get() as $seller) {
            $this->remind($seller);
            $this->report($seller);
        }

        return self::SUCCESS;
    }

    /** Only customers the seller has ticked, only when they owe, and only while the administrator allows SMS. */
    private function remind(User $seller): void
    {
        if (SellerSms::refusal($seller)) {
            return;
        }
        $rows = SellerCustomer::where('seller_id', $seller->id)->where('auto_remind', true)->where('phone', 'like', '01%')
            ->where(fn ($q) => $q->whereNull('promise_on')->orWhere('promise_on', '<=', today()->toDateString() . ' 23:59:59'))
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDays(self::AGAIN)))->orderBy('reminded_at')->limit(200)->get();
        foreach ($rows as $c) {
            $due = SellerCustomers::due($seller->id, $c->ckey);
            if ($due < 1) {
                continue;
            }
            if (SellerSms::left($seller) < 1) {
                break;
            }
            $c->update(['reminded_at' => now()]);   // first: a second run must not send it again
            SellerSms::send($seller, [[$c->phone, SiteSetting::siteName() . ': ' . $c->name . ', বইয়ের ৳' . Bn::num($due) . ' বাকি আছে। সুবিধামতো পরিশোধ করুন। ' . ($seller->phone ?: '')]]);
        }
    }

    private function report(User $seller): void
    {
        $kind = SellerRules::get($seller->id, 'mail_report');
        $due = ($kind === 'weekly' && now()->isSaturday()) || ($kind === 'monthly' && now()->day === 1);
        if (!$due || !filter_var($seller->email, FILTER_VALIDATE_EMAIL) || !Cache::add('seller_mail_' . $seller->id . '_' . now()->format('Ymd'), 1, now()->addDays(2))) {
            return;
        }
        [$from, $to] = $kind === 'weekly' ? [today()->subDays(7), today()->subDay()] : [today()->subMonthNoOverflow()->startOfMonth(), today()->subDay()];
        try {
            Mail::send('emails.seller-report', ['seller' => $seller, 'from' => $from, 'to' => $to, 'sums' => SellerReport::sums($seller->id, $from->toDateString(), $to->toDateString()),
                'books' => array_slice(SellerReport::books($seller->id, $from->toDateString(), $to->toDateString()), 0, 5), 'ages' => SellerReport::ages($seller->id)],
                fn ($m) => $m->to($seller->email, $seller->name)->subject('বিক্রির রিপোর্ট: ' . Bn::date($from) . ' – ' . Bn::date($to)));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
