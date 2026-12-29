<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\SellerCollection;
use App\Support\Bn;
use App\Support\ContactInbox;
use App\Support\SellerReport;
use App\Support\SellerRules;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportController extends Controller
{
    use PicksSeller;

    public const TABS = ['day' => 'দিনের', 'book' => 'বইয়ের', 'area' => 'এলাকার', 'method' => 'পেমেন্ট মাধ্যম', 'age' => 'বাকি কত দিনের', 'year' => 'গত বছরের তুলনা'];
    public const MAILS = ['none' => 'পাঠাবেন না', 'weekly' => 'প্রতি শনিবার', 'monthly' => 'প্রতি মাসের ১ তারিখে'];

    public function index(Request $request)
    {
        $seller = $this->seller($request);
        $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d']);
        $tab = isset(self::TABS[(string) $request->query('r')]) ? $request->query('r') : 'day';
        $to = $request->query('to') ?: today()->toDateString();
        $from = $request->query('from') ?: Carbon::parse($to)->startOfMonth()->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        [$head, $rows] = $this->table($seller->id, $tab, $from, $to);
        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($head, $rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $head);
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($v) => is_string($v) ? ContactInbox::csvSafe($v) : $v, $row));
                }
                fclose($out);
            }, "report-{$tab}-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('seller.reports', ['seller' => $seller, 'tab' => $tab, 'from' => $from, 'to' => $to, 'head' => $head, 'rows' => $rows,
            'sums' => SellerReport::sums($seller->id, $from, $to), 'mail' => SellerRules::get($seller->id, 'mail_report')]);
    }

    /** [column names, rows]: words stay text, money and counts stay numbers. */
    private function table(int $id, string $tab, string $from, string $to): array
    {
        $flat = fn (array $rows, callable $line) => array_map($line, array_keys($rows), $rows);

        return match ($tab) {
            'book'   => [['বই', 'কপি', 'টাকা'], array_map(fn ($r) => [$r['title'], $r['qty'], round($r['money'], 2)], SellerReport::books($id, $from, $to))],
            'area'   => [['এলাকা', 'বিল', 'বিক্রি', 'বাকি'], $flat(SellerReport::areas($id, $from, $to), fn ($k, $r) => [(string) $k, $r['bills'], round($r['sales'], 2), round($r['due'], 2)])],
            'method' => [['মাধ্যম', 'কতবার', 'টাকা'], $flat(SellerReport::methods($id, $from, $to), fn ($k, $r) => [SellerCollection::WORDS[$k] ?? $k, $r['n'], $r['total']])],
            'age'    => [['বয়স', 'বিল', 'বাকি'], $flat(SellerReport::ages($id), fn ($k, $r) => [$k, $r['bills'], round($r['due'], 2)])],
            'year'   => [['মাস', 'এবার', 'গত বছর', 'তফাত'], $flat(SellerReport::years($id), fn ($k, $r) => [Carbon::createFromFormat('!Y-m', $k)->locale('bn')->translatedFormat('F') . ' ' . Bn::digits(substr($k, 0, 4)), $r['now'], $r['before'], round($r['now'] - $r['before'], 2)])],
            default  => [['দিন', 'বিল', 'বিক্রি', 'আদায়', 'বাকি'], $flat(SellerReport::days($id, $from, $to), fn ($k, $r) => [Bn::date($k), $r['bills'], $r['sales'], $r['collected'], $r['due']])],
        };
    }

    /** One month on paper: the browser's print window saves it as a PDF. */
    public function printMonth(Request $request)
    {
        $seller = $this->seller($request);
        $month = $this->month($request);
        [$from, $to] = [$month . '-01', Carbon::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString()];

        return view('seller.print.month', ['seller' => $seller, 'month' => $month, 'sums' => SellerReport::sums($seller->id, $from, $to), 'days' => SellerReport::days($seller->id, $from, $to),
            'books' => array_slice(SellerReport::books($seller->id, $from, $to), 0, 15), 'methods' => $this->table($seller->id, 'method', $from, $to)[1], 'ages' => SellerReport::ages($seller->id)]);
    }

    public function mail(Request $request)
    {
        $seller = $this->seller($request);
        $mail = $request->validate(['mail_report' => 'required|in:none,weekly,monthly'])['mail_report'];
        if ($mail !== 'none' && !filter_var($seller->email, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'প্রোফাইলে ইমেইল ঠিকানা নেই। আগে সেটি যোগ করুন।');
        }
        SellerRules::set($seller->id, ['mail_report' => $mail]);

        return back()->with('success', $mail === 'none' ? 'ইমেইলে আর রিপোর্ট যাবে না।' : 'রিপোর্ট ইমেইলে যাবে: ' . self::MAILS[$mail] . '।');
    }
}
