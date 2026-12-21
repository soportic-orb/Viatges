<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Mailer;

/**
 * Envia un correu des de la cua (avisos que no han de fer esperar la petició web).
 * Payload: to, subject (text en català amb :paràmetres), subject_params, template (dins de resources/views/emails/),
 * data i locale (idioma del destinatari).
 */
final class SendMailJob implements Job
{
    private const TEMPLATES = ['weekly-getaways', 'share-received', 'comment-received', 'spend-alert'];

    public function handle(int $jobId, array $payload): ?array
    {
        $template = (string) ($payload['template'] ?? '');
        if (!in_array($template, self::TEMPLATES, true)) {
            throw new \InvalidArgumentException("Plantilla de correu no permesa: {$template}");
        }
        $subject = (string) ($payload['subject'] ?? 'Viatges');
        $ok = Mailer::send((string) $payload['to'], $subject, $template, (array) ($payload['data'] ?? []),
            isset($payload['locale']) ? (string) $payload['locale'] : null, (array) ($payload['subject_params'] ?? []));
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
