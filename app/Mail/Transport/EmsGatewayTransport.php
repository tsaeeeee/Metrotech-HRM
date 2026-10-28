<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;

final class EmsGatewayTransport extends AbstractTransport
{
    public function __construct(private string $url, #[\SensitiveParameter] private string $secret)
    {
        parent::__construct();
    }

    public function assertConfigured(): void
    {
        $parts = parse_url($this->url);
        if (!$this->secret || !$parts || !$this->secureHost($parts, 'script.google.com')
            || isset($parts['query']) || isset($parts['fragment'])
            || !preg_match('~^/macros/s/[A-Za-z0-9_-]+/exec$~D', $parts['path'] ?? '')) {
            throw new TransportException('Configure MAIL_GATEWAY_URL with the full HTTPS Apps Script /exec URL and MAIL_GATEWAY_SECRET.');
        }
    }

    private function secureHost(array $parts, string $host): bool
    {
        return ($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') === $host
            && ($parts['port'] ?? 443) === 443 && !isset($parts['user']) && !isset($parts['pass']);
    }

    protected function doSend(SentMessage $message): void
    {
        $this->assertConfigured();
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $recipients = $message->getEnvelope()->getRecipients();
        // Each HRM message belongs to one employee/reviewer. Never expose recipients through CC/BCC.
        if (count($email->getTo()) !== 1 || count($recipients) !== 1 || $email->getCc() || $email->getBcc()
            || $email->getTo()[0]->getAddress() !== $recipients[0]->getAddress()) {
            throw new TransportException('HRM gateway requires exactly one recipient and no CC/BCC.');
        }
        $attachments = [];
        $total = 0;
        foreach ($email->getAttachments() as $part) {
            $bytes = $part->getBody();
            if (is_resource($bytes)) {
                rewind($bytes);
                $bytes = stream_get_contents($bytes);
            }
            if (!is_string($bytes) || ($total += strlen($bytes)) > 10 * 1024 * 1024) {
                throw new TransportException('Gateway attachment is unreadable or exceeds the HRM 10 MiB limit.');
            }
            $attachments[] = ['filename' => $part->getFilename() ?: 'attachment.pdf',
                'mimeType' => $part->getMediaType().'/'.$part->getMediaSubtype(), 'base64' => base64_encode($bytes)];
        }
        // Match EMS src/mailer.js exactly. Sender identity is owned by the gateway deployment.
        $html = $email->getHtmlBody() ?? '';
        $payload = ['secret' => $this->secret, 'to' => $recipients[0]->getAddress(), 'cc' => '',
            'subject' => $email->getSubject() ?? '',
            'text' => $email->getTextBody() ?? html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'html' => $html, 'attachments' => $attachments];
        try {
            // No retries: the gateway may have delivered before a connection/response failure.
            $response = Http::asJson()->acceptJson()->connectTimeout(8)->timeout(25)
                ->withoutRedirecting()->post($this->url, $payload);
            if (in_array($response->status(), [302, 303], true)) {
                $location = $response->header('Location');
                $parts = parse_url($location);
                if (!$parts || !$this->secureHost($parts, 'script.googleusercontent.com')
                    || ($parts['path'] ?? '') !== '/macros/echo' || isset($parts['fragment'])) {
                    throw new TransportException('Unexpected gateway redirect.');
                }
                // Apps Script ContentService returns its result via a GET redirect.
                // Never forward the POST body, secret or PDF to a redirect target.
                $response = Http::acceptJson()->connectTimeout(8)->timeout(15)
                    ->withoutRedirecting()->get($location);
            }
            if (!$response->successful() || $response->json('ok') !== true) {
                throw new TransportException('Gateway did not acknowledge delivery.');
            }
        } catch (\Throwable) {
            // Do not attach the original exception or provider body: either may contain sensitive data.
            throw new TransportException('Mail gateway did not confirm delivery. Check delivery before retrying; the email may already have been sent.');
        }
    }

    public function __toString(): string { return 'ems_gateway'; }
}
