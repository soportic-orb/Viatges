<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Mailer;

/**
 * Envia un correu des de la cua (avisos que no han de fer esperar la petició web).
 * Payload: to, subject, template (dins de resources/views/emails/), data.
 */
final class SendMailJob implements Job
{
    private const TEMPLATES = ['weekly-getaways', 'share-received', 'comment-received'];

    public function handle(int $jobId, array $payload): ?array
    {
        $template = (string) ($payload['template'] ?? '');
        if (!in_array($template, self::TEMPLATES, true)) {
            throw new \InvalidArgumentException("Plantilla de correu no permesa: {$template}");
        }
        $subject = (string) ($payload['subject'] ?? 'Viatges');
        $ok = Mailer::send((string) $payload['to'], $subject, $template, (array) ($payload['data'] ?? []) + ['subject' => $subject]);
        if (!$ok) {
            throw new \RuntimeException('No s\'ha pogut enviar el correu.');
        }
        return ['sent' => true];
    }

    public function stopsWorker(): bool
    {
        return false;
    }
}
