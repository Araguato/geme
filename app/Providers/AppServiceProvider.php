<?php

namespace App\Providers;

use App\Listeners\LogFailedLogin;
use App\Listeners\LogSuccessfulLogin;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(
            \App\Services\InvoiceOcr\InvoiceExtractorInterface::class,
            \App\Services\InvoiceOcr\LocalOcrInvoiceExtractor::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Correo: si la tienda configuró su SMTP, todos los correos salen con su cuenta
        \App\Services\Mail\MailConfigurator::apply();

        Event::listen(Login::class, LogSuccessfulLogin::class);
        Event::listen(Failed::class, LogFailedLogin::class);

        // Pedidos web sin cuenta: frena envíos repetidos por teléfono y por conexión
        RateLimiter::for('public-orders', fn (Request $request) => [
            Limit::perMinutes(10, 5)->by('tel:' . preg_replace('/\D+/', '', (string) $request->input('customer_phone'))),
            Limit::perHour(30)->by('ip:' . $request->ip()),
        ]);

        // Portal público de reporte de Pago Móvil (/pagar): protege contra fuerza bruta por IP
        RateLimiter::for('public-payments', fn (Request $request) => [
            Limit::perMinutes(10, 20)->by('pm-ip:' . $request->ip()),
            Limit::perHour(60)->by('pm-ip-hr:' . $request->ip()),
        ]);

        // Chat público de Sala Webcast (/webcast): anti-spam por IP
        RateLimiter::for('webcast-chat', fn (Request $request) => [
            Limit::perMinute(12)->by('wc-ip:' . $request->ip()),
            Limit::perHour(120)->by('wc-ip-hr:' . $request->ip()),
        ]);

        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // En consola/CLI no invocar Artisan::call() durante boot(), porque resuelve ConsoleKernel
        // antes de que ApplicationBuilder registre routes/console.php y los comandos programados.
        if ($this->app->runningInConsole()) {
            return;
        }

        $publicStoragePath = public_path('storage');
        $expectedTarget = storage_path('app/public');

        // Sin la carpeta de destino, storage:link falla (en Windows "mklink" imprime
        // "El sistema no puede encontrar la ruta especificada") y se reintenta en cada petición.
        File::ensureDirectoryExists($expectedTarget);

        $expectedRealPath = realpath($expectedTarget) ?: $expectedTarget;

        $exists = File::exists($publicStoragePath);
        $isSymbolicLink = is_link($publicStoragePath);

        $needsLink = !$exists || !$isSymbolicLink;

        if (!$needsLink) {
            $currentTarget = realpath($publicStoragePath);
            $needsLink = $currentTarget === false || $currentTarget !== $expectedRealPath;
        }

        if ($needsLink) {
            try {
                if ($exists && !$isSymbolicLink) {
                    File::delete($publicStoragePath);
                }

                Artisan::call('storage:link');
                Log::info('Enlace storage recreado automáticamente.');
            } catch (\Throwable $exception) {
                Log::warning('No se pudo recrear el enlace storage automáticamente.', [
                    'message' => $exception->getMessage(),
                ]);
            }
        }
    }
}
