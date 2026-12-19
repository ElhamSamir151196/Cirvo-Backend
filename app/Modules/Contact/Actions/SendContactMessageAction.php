<?php

namespace App\Modules\Contact\Actions;

use App\Modules\Contact\DTOs\ContactMessageData;
use App\Modules\Contact\Mail\ContactMessageMail;
use App\Modules\Contact\Models\ContactMessage;
use Illuminate\Support\Facades\Mail;

/**
 * Stores a Contact page message and queues an email to the sales inbox (config contact.notify).
 * The message is saved first, so nothing is lost when mail is down.
 */
final class SendContactMessageAction
{
    public function execute(ContactMessageData $data): ContactMessage
    {
        $message = ContactMessage::query()->create([
            'name' => $data->name,
            'organization' => $data->organization,
            'email' => $data->email,
            'phone' => $data->phone,
            'team_size' => $data->teamSize,
            'message' => $data->message,
            'locale' => $data->locale,
            'ip' => $data->ip,
        ]);

        $recipients = config('contact.notify', []);

        if ($recipients !== []) {
            Mail::to($recipients)->queue(new ContactMessageMail($message));
        }

        return $message;
    }
}
