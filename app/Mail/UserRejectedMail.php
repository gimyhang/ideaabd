<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UserRejectedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        $from = new Address(config('mail.from.address') ?: 'ad@ideaabd.com', config('mail.from.name') ?: 'Idea Prokashon');

        return new Envelope(from: $from, replyTo: [$from], subject: 'আইডিয়া প্রকাশন — আপনার আবেদনটি অনুমোদিত হয়নি');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.user-rejected');
    }
}
