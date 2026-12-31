<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A letter waits to be read and signed. The letter itself is not in the mail: it is behind the login. */
class AppointmentLetterMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        $from = new Address(config('mail.from.address') ?: 'ad@ideaabd.com', config('mail.from.name') ?: 'Idea Prokashon');

        return new Envelope(from: $from, replyTo: [$from], subject: \App\Support\SiteSetting::name() . ' — আপনার নিয়োগপত্র প্রস্তুত');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.appointment-letter');
    }
}
