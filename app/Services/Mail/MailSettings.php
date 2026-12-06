<?php

namespace App\Services\Mail;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Configuración de correo SMTP de la tienda (tabla settings). Cada cliente envía con
 * su propia cuenta; GEME no usa una cuenta compartida. La contraseña se guarda cifrada
 * con la APP_KEY y nunca se devuelve a la vista.
 */
class MailSettings
{
    public const KEYS = [
        'mail_enabled', 'mail_host', 'mail_port', 'mail_encryption', 'mail_username',
        'mail_password', 'mail_from_address', 'mail_from_name', 'mail_reply_to',
    ];

    /** Puertos SMTP habituales. Limitarlos evita que el formulario sirva para sondear otros servicios. */
    public const PORTS = [25, 465, 587, 2525];

    public const ENCRYPTIONS = ['tls', 'ssl'];

    /**
     * Valores actuales (una sola consulta). La contraseña va descifrada: no debe pasarse a vistas.
     *
     * @return array{enabled: bool, host: ?string, port: ?int, encryption: string, username: ?string, password: ?string, from_address: ?string, from_name: ?string, reply_to: ?string}
     */
    public static function values(): array
    {
        $raw = Setting::whereIn('key', self::KEYS)->pluck('value', 'key')->all();

        return [
            'enabled' => filter_var($raw['mail_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'host' => $raw['mail_host'] ?? null,
            'port' => isset($raw['mail_port']) ? (int) $raw['mail_port'] : null,
            'encryption' => in_array($raw['mail_encryption'] ?? null, self::ENCRYPTIONS, true) ? $raw['mail_encryption'] : 'tls',
            'username' => $raw['mail_username'] ?? null,
            'password' => self::decrypt($raw['mail_password'] ?? null),
            'from_address' => $raw['mail_from_address'] ?? null,
            'from_name' => $raw['mail_from_name'] ?? null,
            'reply_to' => $raw['mail_reply_to'] ?? null,
        ];
    }

    /** El correo solo se envía si el cliente lo activó y completó todos los datos. */
    public static function isUsable(?array $v = null): bool
    {
        $v ??= self::values();

        return $v['enabled']
            && filled($v['host'])
            && in_array($v['port'], self::PORTS, true)
            && filled($v['username'])
            && filled($v['password'])
            && filled($v['from_address'])
            && filled($v['from_name']);
    }

    public static function hasPassword(): bool
    {
        return filled(Setting::get('mail_password'));
    }

    /** Últimos 4 caracteres de la contraseña, para que el admin la reconozca. */
    public static function passwordHint(): ?string
    {
        $password = self::decrypt(Setting::get('mail_password'));

        return $password ? '••••' . substr($password, -4) : null;
    }

    public static function storePassword(string $password): void
    {
        Setting::set('mail_password', Crypt::encryptString($password));
    }

    /** Desactiva el correo y borra todos los datos de la cuenta, incluida la contraseña. */
    public static function purge(): void
    {
        Setting::whereIn('key', self::KEYS)->delete();
    }

    protected static function decrypt(?string $encrypted): ?string
    {
        if (blank($encrypted)) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }
    }
}
