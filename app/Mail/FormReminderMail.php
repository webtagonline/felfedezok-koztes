<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Adatlap-emlékeztető: az irodában szerkesztett szöveg egyszerű levélként (HTML és sima szöveg). */
class FormReminderMail extends Mailable
{
    public function __construct(public string $mailSubject, public string $body, public ?string $replyAddress = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailSubject,
            replyTo: filled($this->replyAddress) ? [new Address($this->replyAddress)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.form-reminder',
            text: 'emails.form-reminder-text',
            with: ['body' => $this->body],
        );
    }
}
