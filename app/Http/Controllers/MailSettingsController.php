<?php

namespace App\Http\Controllers;

use App\Mail\MailTestMail;
use App\Models\AuditLog;
use App\Services\Mail\MailConfigurator;
use App\Services\Mail\MailHostGuard;
use App\Services\Mail\MailSettings;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Correo SMTP de la tienda (solo admin). Cada cliente envía con su propia cuenta; mientras
 * no esté configurado y activo, GEME no envía ningún correo.
 */
class MailSettingsController extends Controller
{
    public function edit()
    {
        $v = MailSettings::values();
        unset($v['password']);

        return view('settings.mail', [
            'v' => $v,
            'passwordHint' => MailSettings::passwordHint(),
            'usable' => MailSettings::isUsable(),
            'ports' => MailSettings::PORTS,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'host' => 'required|string|max:253',
            'port' => 'required|integer|in:' . implode(',', MailSettings::PORTS),
            'encryption' => 'required|in:' . implode(',', MailSettings::ENCRYPTIONS),
            'username' => 'required|string|max:255',
            'password' => 'nullable|string|max:255',
            'from_address' => 'required|email|max:255',
            'from_name' => 'required|string|max:120',
            'reply_to' => 'nullable|email|max:255',
        ], [
            'port.in' => 'Usa uno de los puertos habituales: ' . implode(', ', MailSettings::PORTS) . '.',
            'from_address.required' => 'Indica la dirección desde la que se enviarán los correos.',
            'from_name.required' => 'Indica el nombre que verá quien reciba el correo.',
        ]);

        try {
            MailHostGuard::check($data['host']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['host' => $e->getMessage()]);
        }

        $passwordGiven = filled($data['password'] ?? null);
        if (!$passwordGiven && !MailSettings::hasPassword()) {
            throw ValidationException::withMessages(['password' => 'Introduce la contraseña de la cuenta de correo.']);
        }

        $before = $this->summary(MailSettings::values());

        $clean = fn (string $s) => trim(preg_replace('/[\r\n\t]+/', ' ', $s));

        Setting::set('mail_enabled', $request->boolean('enabled') ? '1' : '0');
        Setting::set('mail_host', strtolower(trim($data['host'], " []")));
        Setting::set('mail_port', (string) $data['port']);
        Setting::set('mail_encryption', $data['encryption']);
        Setting::set('mail_username', $clean($data['username']));
        Setting::set('mail_from_address', trim($data['from_address']));
        Setting::set('mail_from_name', $clean($data['from_name']));
        Setting::set('mail_reply_to', filled($data['reply_to'] ?? null) ? trim($data['reply_to']) : '');
        if ($passwordGiven) {
            MailSettings::storePassword($data['password']);
        }

        $after = $this->summary(MailSettings::values()) + ['password_changed' => $passwordGiven];
        $this->audit($request, 'mail.settings.update', 'Configuró el correo SMTP', $before, $after);

        $message = 'Configuración de correo guardada.';
        if (!$request->boolean('enabled')) {
            $message .= ' El envío está desactivado: GEME no enviará correos hasta que lo actives.';
        }

        return redirect()->route('settings.mail.edit')->with('success', $message);
    }

    public function disable(Request $request)
    {
        $before = $this->summary(MailSettings::values());
        MailSettings::purge();
        $this->audit($request, 'mail.disable', 'Desactivó el correo y borró la cuenta SMTP y su contraseña', $before, ['enabled' => false]);

        return redirect()->route('settings.mail.edit')
            ->with('success', 'Correo desactivado. Se borraron los datos de la cuenta y la contraseña. GEME no enviará correos.');
    }

    public function test(Request $request)
    {
        $v = MailSettings::values();

        if (!MailSettings::isUsable($v)) {
            return redirect()->route('settings.mail.edit')
                ->with('error', 'Guarda la configuración completa y activa el envío antes de probar.');
        }

        // El destinatario es siempre el propio administrador: la prueba no sirve para enviar a terceros.
        $to = $request->user()->email;
        if (blank($to)) {
            return redirect()->route('settings.mail.edit')->with('error', 'Tu usuario no tiene correo registrado.');
        }

        try {
            MailHostGuard::check((string) $v['host']);
            MailConfigurator::apply();
            Mail::to($to)->send(new MailTestMail());
        } catch (\Throwable $e) {
            Log::warning('Prueba de correo fallida: ' . get_class($e) . ' ' . mb_strimwidth($e->getMessage(), 0, 300, '…'));
            $this->audit($request, 'mail.test', 'Prueba de correo fallida', [], ['ok' => false]);

            return redirect()->route('settings.mail.edit')
                ->with('error', 'No se pudo enviar: ' . mb_strimwidth($e->getMessage(), 0, 200, '…'));
        }

        $this->audit($request, 'mail.test', 'Envió un correo de prueba', [], ['ok' => true]);

        return redirect()->route('settings.mail.edit')->with('success', "Correo de prueba enviado a {$to}. Revisa también la carpeta de spam.");
    }

    /** Datos que se guardan en la auditoría: nunca la contraseña. */
    protected function summary(array $v): array
    {
        return [
            'enabled' => $v['enabled'],
            'host' => $v['host'],
            'port' => $v['port'],
            'encryption' => $v['encryption'],
            'username' => $v['username'],
            'from_address' => $v['from_address'],
            'reply_to' => $v['reply_to'],
        ];
    }

    protected function audit(Request $request, string $action, string $description, array $before, array $after): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'settings.mail',
            'description' => $description,
            'data_before' => $before,
            'data_after' => $after,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);
    }
}
