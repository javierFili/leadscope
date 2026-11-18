<?php

namespace App\Modules\Outreach\Mail;

use App\Modules\Outreach\Application\EmailBranding;
use App\Modules\Outreach\Application\EmailHtmlSanitizer;
use App\Modules\Outreach\Domain\Models\EmailDelivery;
use App\Modules\Outreach\Domain\Models\EmailDraftVersion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** Sent synchronously by SendEmailJob (the job itself runs on the "emails" queue). */
class OutreachMail extends Mailable
{
    use Queueable;

    /** @param list<array{path: string, name: string}> $files */
    public function __construct(
        public readonly EmailDelivery $delivery,
        public readonly EmailDraftVersion $version,
        public readonly string $unsubscribeUrl,
        public readonly array $files = [],
    ) {}

    public function envelope(): Envelope
    {
        $replyTo = settings('email.reply_to');

        return new Envelope(
            from: new Address((string) config('mail.from.address'), (string) (settings('email.sender_name') ?: config('mail.from.name'))),
            replyTo: $replyTo ? [new Address($replyTo)] : [],
            subject: $this->version->subject,
        );
    }

    public function headers(): Headers
    {
        return new Headers(
            messageId: "{$this->delivery->uuid}@".(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'),
            text: [
                'List-Unsubscribe' => "<{$this->unsubscribeUrl}>",
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                'X-Delivery-Id' => $this->delivery->uuid,
            ],
        );
    }

    public function content(): Content
    {
        $sanitizer = app(EmailHtmlSanitizer::class);
        $brand = app(EmailBranding::class)->get();
        $body = $sanitizer->clean($this->version->body_html);

        return new Content(
            view: 'outreach::mail.outreach',
            text: 'outreach::mail.outreach_text',
            with: [
                'bodyHtml' => $body,
                'bodyText' => $sanitizer->toText($body),
                'unsubscribeUrl' => $this->unsubscribeUrl,
                'senderCompany' => $brand['company'],
                'brand' => $brand,
                'subject' => $this->version->subject,
            ],
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn ($f) => Attachment::fromStorageDisk('local', $f['path'])->as($f['name'])->withMime('application/pdf'), $this->files);
    }
}
