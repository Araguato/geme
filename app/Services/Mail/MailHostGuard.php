<?php

namespace App\Services\Mail;

use InvalidArgumentException;

/**
 * Valida el servidor SMTP que escribe el cliente. Sin esta comprobación, el formulario
 * serviría para que el servidor conecte con servicios internos (SSRF): la base de datos,
 * otras apps de CapRover o los metadatos del proveedor cloud.
 */
class MailHostGuard
{
    /** @var callable|null Resolución DNS reemplazable en tests: fn(string $host): array<string> */
    public static $resolver = null;

    public static function check(string $host): void
    {
        $host = trim($host, " \t\n\r\0\x0B[]");

        if ($host === '' || strlen($host) > 253 || !preg_match('/^[A-Za-z0-9.\-:]+$/', $host)) {
            throw new InvalidArgumentException('El servidor SMTP no es válido. Escribe solo el nombre, por ejemplo smtp.tudominio.com.');
        }

        if (config('mail.allow_private_hosts')) {
            return;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if (!$ips) {
            throw new InvalidArgumentException('No se pudo resolver el nombre del servidor SMTP.');
        }

        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new InvalidArgumentException('El servidor SMTP apunta a una red interna o reservada; no está permitido.');
            }
        }
    }

    protected static function resolve(string $host): array
    {
        if (self::$resolver) {
            return (self::$resolver)($host);
        }

        $v4 = @gethostbynamel($host) ?: [];
        $v6 = [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (!empty($record['ipv6'])) {
                $v6[] = $record['ipv6'];
            }
        }

        return array_merge($v4, $v6);
    }
}
