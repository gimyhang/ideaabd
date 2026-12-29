<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** People who asked for our e-mails. Not mapped for staff: the list is addresses, so only the main admin sees it. */
class SubscriberController extends Controller
{
    public function index(Request $request): View
    {
        $list = in_array($request->query('list'), ['newsletter', 'webzine'], true) ? $request->query('list') : '';
        $rows = Subscriber::when($list, fn ($q) => $q->where('lists', 'like', "%{$list}%"))
            ->when($request->filled('q'), fn ($q) => $q->where('email', 'like', '%' . $request->query('q') . '%'))
            ->latest('id')->paginate(50)->withQueryString();

        return view('admin.subscribers.index', [
            'rows' => $rows, 'list' => $list,
            'active' => Subscriber::whereNull('unsubscribed_at')->count(), 'left' => Subscriber::whereNotNull('unsubscribed_at')->count(),
        ]);
    }

    /** Only the people who still want the mails, each with the link that takes them off the list. */
    public function export()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['email', 'name', 'lists', 'since', 'unsubscribe']);
            Subscriber::whereNull('unsubscribed_at')->orderBy('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $s) {
                    $name = preg_match('/^[=+@-]/', (string) $s->name) ? "'" . $s->name : $s->name;
                    fputcsv($out, [$s->email, $name, $s->lists, $s->created_at?->toDateString(), route('newsletter.stop', $s->token)]);
                }
            });
            fclose($out);
        }, 'subscribers-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function destroy(Subscriber $subscriber): RedirectResponse
    {
        $subscriber->delete();

        return back()->with('success', 'ঠিকানাটি তালিকা থেকে মুছে ফেলা হয়েছে।');
    }
}
