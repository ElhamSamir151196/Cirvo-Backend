<?php

namespace App\Modules\Contact\Mail;

use App\Modules\Contact\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the sales inbox about a new Contact page message. Replying goes straight to the sender. */
final class ContactMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly ContactMessage $contact) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contact->email, $this->contact->name)],
            subject: __('api.contact.mail_subject', ['name' => $this->contact->name]),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.contact-message');
    }
}
