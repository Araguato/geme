<?php

namespace App\Services\Mail;

/**
 * Aplica la configuración SMTP de la tienda al mailer por defecto de Laravel. Así todos
 * los correos (reportes, verificación de cuenta, recuperación de contraseña) salen con la
 * cuenta del cliente. Si no está configurada y activa, no se toca nada: el mailer sigue
 * siendo el de MAIL_MAILER (por defecto «log») y no se envía ningún correo.
 */
class MailConfigurator
{
    public const MAILER = 'tienda_smtp';

    public static function apply(): bool
    {
        try {
            $v = MailSettings::values();
        } catch (\Throwable) {
            // Sin base de datos o sin tabla (instalación, migraciones): no hay nada que aplicar.
            return false;
        }

        if (!MailSettings::isUsable($v)) {
            return false;
        }

        config([
            'mail.mailers.' . self::MAILER => [
                'transport' => 'smtp',
                'scheme' => $v['encryption'] === 'ssl' ? 'smtps' : null,
                'url' => null,
                'host' => (string) $v['host'],
                'port' => (int) $v['port'],
                'username' => (string) $v['username'],
                'password' => (string) $v['password'],
                'timeout' => 15,
                'local_domain' => config('mail.mailers.smtp.local_domain'),
            ],
            'mail.default' => self::MAILER,
            'mail.from' => [
                'address' => (string) $v['from_address'],
                'name' => (string) $v['from_name'],
            ],
            'mail.reply_to' => filled($v['reply_to'])
                ? ['address' => (string) $v['reply_to'], 'name' => (string) $v['from_name']]
                : null,
        ]);

        // Si el mailer ya se había resuelto con otra configuración, que se vuelva a crear.
        app('mail.manager')->purge(self::MAILER);

        return true;
    }
}
