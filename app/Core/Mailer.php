<?php

declare(strict_types=1);

namespace App\Core;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Enviament de correus. Si no hi ha SMTP configurat (desenvolupament), els correus
 * s'escriuen a storage/logs/mail-*.log. Als tests es poden capturar amb fake().
 */
final class Mailer
{
    /** @var list<array{to: string, subject: string, html: string, text: string}>|null */
    private static ?array $fake = null;
    private static ?string $lastError = null;

    /** Error de l'últim enviament SMTP fallit (per a la prova del panell). Mai conté la contrasenya. */
    public static function lastError(): ?string
    {
        return self::$lastError;
    }

    public static function fake(): void
    {
        self::$fake = [];
    }

    /** @return list<array{to: string, subject: string, html: string, text: string}> */
    public static function sent(): array
    {
        return self::$fake ?? [];
    }

    /**
     * Envia un correu a partir d'una plantilla de resources/views/emails/.
     *
     * L'assumpte és el text en català (amb :paràmetres) i es tradueix, igual que la plantilla, a l'idioma
     * del destinatari ($locale; si és null, l'idioma actiu).
     *
     * @param array<string, mixed> $data
     * @param array<string, scalar|null> $subjectParams
     */
    public static function send(string $to, string $subject, string $template, array $data = [], ?string $locale = null, array $subjectParams = []): bool
    {
        return (bool) Lang::with($locale, static fn (): bool => self::deliver($to, Lang::get($subject, $subjectParams), $template, $data));
    }

    /** @param array<string, mixed> $data */
    private static function deliver(string $to, string $subject, string $template, array $data): bool
    {
        $html = View::make()->render('emails.' . $template, $data + ['subject' => $subject]);
        $text = trim(html_entity_decode(strip_tags((string) preg_replace('/<(br|\/p|\/h1|\/li)>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
        $text = (string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $text));

        if (self::$fake !== null) {
            self::$fake[] = ['to' => $to, 'subject' => $subject, 'html' => $html, 'text' => $text];
            return true;
        }

        if ((string) Config::get('mail.host') === '') {
            Logger::log('info', "Correu (sense SMTP) a {$to}: {$subject}\n{$text}", [], 'mail');
            return true;
        }

        self::$lastError = null;
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = (string) Config::get('mail.host');
            $mail->Port = (int) Config::get('mail.port');
            $mail->SMTPAuth = (string) Config::get('mail.username') !== '';
            $mail->Username = (string) Config::get('mail.username');
            $mail->Password = (string) Config::get('mail.password');
            $encryption = (string) Config::get('mail.encryption');
            $mail->SMTPSecure = $encryption === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : ($encryption === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : '');
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->setFrom((string) Config::get('mail.from_address'), (string) Config::get('mail.from_name'));
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $text;
            $mail->send();
            return true;
        } catch (\Throwable $e) {
            self::$lastError = (string) ($mail->ErrorInfo ?: $e->getMessage());
            Logger::error('Error en enviar un correu', ['to' => $to, 'error' => self::$lastError]);
            return false;
        }
    }
}
