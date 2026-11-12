<?php

namespace App\Modules\Integrations\Infrastructure\Smtp;

use App\Modules\Integrations\Application\SensitiveDataMasker;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;

/** Opens and closes an SMTP session (EHLO/STARTTLS/AUTH) without sending anything. */
class SmtpConnectionTester
{
    public function __construct(private readonly SensitiveDataMasker $masker) {}

    public function isConfigured(): bool
    {
        return config('mail.default') === 'smtp' && filled(config('mail.mailers.smtp.host')) && filled(config('mail.from.address'));
    }

    /** @return array{ok: bool, message: string} */
    public function test(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'SMTP is not configured (MAIL_MAILER=smtp, MAIL_HOST and MAIL_FROM_ADDRESS are required).'];
        }
        $c = config('mail.mailers.smtp');
        try {
            $transport = new EsmtpTransport((string) $c['host'], (int) $c['port'], ($c['scheme'] ?? null) === 'smtps');
            if (! empty($c['username'])) {
                $transport->setUsername((string) $c['username']);
                $transport->setPassword((string) $c['password']);
            }
            $transport->getStream()->setTimeout(10);
            $transport->start();
            $transport->stop();

            return ['ok' => true, 'message' => "Connected to {$c['host']}:{$c['port']} and authenticated successfully."];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => (string) $this->masker->text($e->getMessage(), 300)];
        }
    }
}
