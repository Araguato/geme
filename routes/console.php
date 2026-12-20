<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\BcvSyncService;
use App\Services\LicenseService;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('license:issue {type : trial|permanent} {--hwid= : HWID hash to bind} {--days= : Trial days override}', function (LicenseService $license) {
    $type = (string) $this->argument('type');
    $hwid = $this->option('hwid');
    $days = $this->option('days');

    $daysInt = null;
    if ($days !== null && $days !== '') {
        $daysInt = (int) $days;
    }

    $result = $license->issueSerial($type, $hwid ?: null, $daysInt);
    if (!($result['ok'] ?? false)) {
        $this->error('Failed: '.($result['error'] ?? 'unknown'));
        return 1;
    }

    $this->line((string) $result['serial']);
    return 0;
})->purpose('Issue an offline license serial (trial/permanent)');

Artisan::command('license:hwid', function (LicenseService $license) {
    $this->line($license->hwidHash());
    return 0;
})->purpose('Show this PC HWID hash (for offline licensing)');

Artisan::command('license:activate {serial}', function (LicenseService $license) {
    $serial = (string) $this->argument('serial');
    $result = $license->activateFromSerial($serial);

    if (!($result['ok'] ?? false)) {
        $this->error('Activation failed: '.($result['error'] ?? 'unknown'));
        return 1;
    }

    $this->info('License activated successfully!');
    $this->line('Type: '.($result['type'] ?? 'unknown'));
    $this->line('Expires: '.($result['expires_at'] ?? 'never'));

    $status = $license->status();
    $this->line('Status OK: '.($status['ok'] ? 'yes' : 'no'));
    $this->line('State: '.($status['state'] ?? 'unknown'));

    return 0;
})->purpose('Activate a license from a serial string');

Artisan::command('license:status', function (LicenseService $license) {
    $status = $license->status();

    $this->line('OK: '.($status['ok'] ? 'yes' : 'no'));
    $this->line('State: '.($status['state'] ?? 'unknown'));
    $this->line('Type: '.($status['type'] ?? 'none'));
    $this->line('Expires: '.($status['expires_at'] ?? 'never'));
    $this->line('HWID: '.($status['hwid'] ?? 'unknown'));

    return $status['ok'] ? 0 : 1;
})->purpose('Show current license status');

Artisan::command('fiscal:process-pending', function () {
    $n = \App\Services\Fiscal\FiscalEmissionService::processDue();
    $this->info("Documentos fiscales procesados: {$n}");
})->purpose('Emite los documentos fiscales pendientes y reintenta los que fallaron');

Artisan::command('bcv:sync {--history=0 : Importar histórico de los últimos N días (ej. 365)} {--force : Sobrescribir también fechas editadas manualmente}', function () {
    $days = (int) $this->option('history');
    $force = (bool) $this->option('force');

    $result = $days > 0
        ? BcvSyncService::syncHistory($days, $force)
        : BcvSyncService::syncCurrent($force);

    if (!($result['ok'] ?? false)) {
        $this->error('Error al sincronizar tasa BCV: ' . ($result['error'] ?? 'desconocido'));

        return 1;
    }

    if ($days > 0) {
        $this->info(sprintf(
            'Histórico BCV sincronizado: %d nuevas, %d actualizadas, %d manuales conservadas (última: %s = %s Bs/USD).',
            $result['imported'] ?? 0,
            $result['updated'] ?? 0,
            $result['skipped_manual'] ?? 0,
            $result['latest_date'] ?? '—',
            isset($result['latest_rate']) ? number_format((float) $result['latest_rate'], 6, ',', '.') : '—'
        ));
    } else {
        $this->info(sprintf(
            'Tasa BCV sincronizada (%s): %s = %s Bs/USD%s.',
            $result['source'] ?? 'api',
            $result['date'] ?? '—',
            isset($result['rate']) ? number_format((float) $result['rate'], 6, ',', '.') : '—',
            !empty($result['skipped_manual']) ? ' (se conservó el valor manual de esa fecha)' : ''
        ));
    }

    return 0;
})->purpose('Sincroniza la tasa oficial del BCV (y opcionalmente el histórico diario)');

Schedule::command('bcv:sync')
    ->twiceDaily(8, 17)
    ->timezone('America/Caracas')
    ->withoutOverlapping();

Schedule::command('fiscal:process-pending')
    ->everyMinute()
    ->withoutOverlapping();
