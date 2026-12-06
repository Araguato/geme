<?php

namespace App\Http\Controllers;

use App\Mail\ErrorReportMail;
use Illuminate\Http\Request;
use App\Services\Mail\MailSettings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ErrorReportController extends Controller
{
    public function create(Request $request)
    {
        $currentUrl = $request->fullUrl();

        return view('admin.error_report.form', [
            'currentUrl' => $currentUrl,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:255',
            'description' => 'required|string',
        ]);

        $user = $request->user();

        // El reporte sale con el correo de la propia tienda y va a la dirección de soporte
        // configurada en el servidor (SUPPORT_REPORT_EMAIL), no a una dirección fija.
        $to = config('mail.support_address');
        if (blank($to) || !MailSettings::isUsable()) {
            return redirect()->route('error-report.create')->withInput()->with(
                'error',
                'El reporte no se pudo enviar porque el correo de la tienda no está configurado. '
                . 'Avisa al administrador (Administración → Correo) o contacta a soporte por otro medio.'
            );
        }

        // Extraer un extracto de los últimos logs para ayudar al diagnóstico
        $logExcerpt = null;
        try {
            $logPath = storage_path('logs/laravel.log');
            if (is_readable($logPath)) {
                $contents = file($logPath, FILE_IGNORE_NEW_LINES);
                if ($contents !== false) {
                    $maxLines = 150;
                    $lines = array_slice($contents, -$maxLines);
                    $logExcerpt = implode("\n", $lines);
                }
            }
        } catch (\Throwable $e) {
            // Si hay algún problema leyendo el log, simplemente no adjuntamos nada
            $logExcerpt = null;
        }

        $payload = [
            'subject' => $data['subject'],
            'description' => $data['description'],
            'url' => $request->input('url') ?: $request->fullUrl(),
            'user_name' => $user?->name,
            'user_email' => $user?->email,
            'ip' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'log_excerpt' => $logExcerpt,
        ];

        try {
            Mail::to($to)->send(new ErrorReportMail($payload));
        } catch (\Throwable $e) {
            Log::warning('Reporte de problema no enviado: ' . get_class($e));

            return redirect()->route('error-report.create')->withInput()
                ->with('error', 'No se pudo enviar el reporte. Revisa la configuración de correo e inténtalo de nuevo.');
        }

        return redirect()->route('error-report.create')
            ->with('status', 'Tu reporte fue enviado. ¡Gracias por avisar!');
    }
}
