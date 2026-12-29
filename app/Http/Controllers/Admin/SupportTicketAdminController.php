<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\TicketMessage;
use App\Services\EmailService;
use App\Services\SmsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupportTicketAdminController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        $tickets = SupportTicket::with(['user', 'messages'])
            ->when($status, fn($q) => $q->where('status', $status))
            ->latest()
            ->paginate(15);

        $openTicketsCount = SupportTicket::where('status', 'open')->count();
        $inProgressCount = SupportTicket::where('status', 'in_progress')->count();
        $resolvedCount = SupportTicket::where('status', 'resolved')->count();

        return view('admin.tickets.index', compact(
            'tickets',
            'openTicketsCount',
            'inProgressCount',
            'resolvedCount',
            'status'
        ));
    }

    public function show(SupportTicket $ticket): View
    {
        $ticket->load(['user', 'messages.user']);
        return view('admin.tickets.show', compact('ticket'));
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'message' => 'required|string',
            'status'  => 'nullable|in:open,in_progress,resolved,closed',
        ]);

        TicketMessage::create([
            'ticket_id'      => $ticket->id,
            'user_id'        => auth()->id(),
            'message'        => $validated['message'],
            'is_admin_reply' => true,
        ]);

        if (!empty($validated['status'])) {
            $ticket->update(['status' => $validated['status']]);
        }

        $how = $this->tellCustomer($ticket, $validated['message']);

        return redirect()->route('admin.tickets.show', $ticket->id)->with('success', 'উত্তর রাখা হয়েছে। ' . $how);
    }

    /** The answer goes out by e-mail; without one, a short SMS says it is waiting in the account. */
    private function tellCustomer(SupportTicket $ticket, string $message): string
    {
        $real = filter_var($ticket->customer_email, FILTER_VALIDATE_EMAIL) && ! preg_match('/@(buyer|customer)\.ideaabd\.com$/i', $ticket->customer_email);
        if ($real) {
            $sent = rescue(fn () => EmailService::sendSingle($ticket->customer_email, 'উত্তর: ' . $ticket->subject, $message, 'আমার অ্যাকাউন্ট',
                route('my-account', ['tab' => 'customerService']), $ticket->customer_name)['success'] ?? false, false);
            if ($sent) {
                return 'গ্রাহককে ই-মেইলে পাঠানো হয়েছে।';
            }
        }
        if ($ticket->customer_phone) {
            $sent = rescue(fn () => SmsService::send($ticket->customer_phone, 'আইডিয়া প্রকাশন: আপনার প্রশ্নের উত্তর দিয়েছি। দেখুন: ' . route('my-account', ['tab' => 'customerService']), ['purpose' => 'support'])['success'] ?? false, false);
            if ($sent) {
                return 'গ্রাহককে এসএমএসে জানানো হয়েছে।';
            }
        }

        return 'গ্রাহককে ই-মেইল বা এসএমএস পাঠানো যায়নি; উত্তরটি তার অ্যাকাউন্টে দেখা যাবে।';
    }

    public function updateStatus(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed',
        ]);

        $ticket->update(['status' => $validated['status']]);

        return redirect()->back()->with('success', 'টিকিট স্ট্যাটাস পরিবর্তন করা হয়েছে।');
    }
}
