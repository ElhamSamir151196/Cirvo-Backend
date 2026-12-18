<?php

namespace App\Modules\Reports\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The scheduled attendance summary, with the per-member CSV attached. */
final class AttendanceReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(
        public readonly string $organizationName,
        public readonly array $report,
        public readonly string $csv,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('api.reports.mail_subject', [
            'organization' => $this->organizationName,
            'from' => $this->report['from'],
            'to' => $this->report['to'],
        ]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.attendance-report');
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->csv, "attendance-{$this->report['from']}-{$this->report['to']}.csv")->withMime('text/csv')];
    }
}
