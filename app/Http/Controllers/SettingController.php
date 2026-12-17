<?php

namespace App\Http\Controllers;

use App\Models\ExchangeRate;
use App\Models\Setting;
use App\Services\BcvSyncService;
use App\Services\ExchangeRateService;
use App\Services\Fiscal\OperationMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    protected function authorizeAdmin(): void
    {
        $user = auth()->user();
        if (!$user || !method_exists($user, 'hasRole') || !$user->hasRole('admin')) {
            abort(403);
        }
    }

    /** La tasa BCV la mantiene también el contable. */
    protected function authorizeBcv(): void
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole(['admin', 'contable'])) {
            abort(403);
        }
    }

    public function editBcv()
    {
        $this->authorizeBcv();

        $bcvRate = Setting::get('bcv_rate');
        $today = now()->toDateString();
        $autoSyncEnabled = BcvSyncService::isAutoSyncEnabled();
        $lastSyncAt = Setting::get(BcvSyncService::LAST_SYNC_AT_SETTING, '');
        $lastSyncSource = Setting::get(BcvSyncService::LAST_SYNC_SOURCE_SETTING, '');
        $lastSyncError = Setting::get(BcvSyncService::LAST_SYNC_ERROR_SETTING, '');

        $rates = ExchangeRate::query()
            ->orderByDesc('rate_date')
            ->limit(90)
            ->get(['rate_date', 'bs_per_usd', 'source'])
            ->reverse()
            ->values();

        return view('settings.bcv', compact(
            'bcvRate',
            'rates',
            'today',
            'autoSyncEnabled',
            'lastSyncAt',
            'lastSyncSource',
            'lastSyncError'
        ));
    }

    public function updateBcv(Request $request)
    {
        $this->authorizeBcv();

        $data = $request->validate([
            'rate_date' => 'nullable|date',
            'bcv_rate' => 'required|numeric|min:0.000001',
        ]);

        $today = now()->toDateString();
        $rateDate = !empty($data['rate_date'])
            ? \Carbon\Carbon::parse($data['rate_date'])->toDateString()
            : $today;

        ExchangeRate::updateOrCreate(
            ['rate_date' => $rateDate],
            [
                'bs_per_usd' => $data['bcv_rate'],
                'source' => 'manual',
                'created_by' => auth()->id(),
            ]
        );

        // Sincronizar la tasa vigente del TPV (Setting::bcv_rate) con la más reciente <= hoy,
        // para que cargar o corregir fechas pasadas (o futuras) no sobrescriba la tasa activa de hoy.
        $updatedCurrent = ExchangeRateService::syncCurrentSetting($rateDate, $data['bcv_rate']);

        $formattedRate = number_format((float) $data['bcv_rate'], 6, ',', '.');
        $message = $updatedCurrent
            ? "Tasa BCV para {$rateDate} guardada ({$formattedRate} Bs/USD) y aplicada como tasa vigente."
            : "Tasa BCV para {$rateDate} guardada ({$formattedRate} Bs/USD). La tasa vigente del TPV se mantiene sin cambios.";

        return redirect()->route('settings.bcv.edit')->with('success', $message);
    }

    public function syncBcv(Request $request)
    {
        $this->authorizeBcv();

        $mode = $request->input('mode', 'current');
        $force = $request->boolean('force');

        $result = $mode === 'history'
            ? BcvSyncService::syncHistory(365, $force)
            : BcvSyncService::syncCurrent($force);

        Cache::forget('bcv_auto_sync_cooldown');

        if (!($result['ok'] ?? false)) {
            return redirect()->route('settings.bcv.edit')
                ->with('error', 'No se pudo sincronizar la tasa BCV: ' . ($result['error'] ?? 'error desconocido'));
        }

        if ($mode === 'history') {
            $imported = (int) ($result['imported'] ?? 0);
            $updated = (int) ($result['updated'] ?? 0);
            $skipped = (int) ($result['skipped_manual'] ?? 0);
            $msg = "Histórico BCV importado: {$imported} fechas nuevas, {$updated} actualizadas";
            if ($skipped > 0) {
                $msg .= " y {$skipped} ediciones manuales conservadas";
            }
            $msg .= '.';

            return redirect()->route('settings.bcv.edit')->with('success', $msg);
        }

        $formatted = number_format((float) ($result['rate'] ?? 0), 6, ',', '.');
        $date = $result['date'] ?? now()->toDateString();
        $source = $result['source'] ?? 'api';
        $msg = !empty($result['skipped_manual'])
            ? "Consulta BCV ({$source}) del {$date}: {$formatted} Bs/USD. Se conservó el valor editado manualmente para esa fecha."
            : "Tasa BCV sincronizada desde {$source}: {$date} = {$formatted} Bs/USD.";

        return redirect()->route('settings.bcv.edit')->with('success', $msg);
    }

    public function toggleBcvAutoSync(Request $request)
    {
        $this->authorizeBcv();

        $enabled = $request->boolean('bcv_auto_sync');
        Setting::set(BcvSyncService::AUTO_SYNC_SETTING, $enabled ? '1' : '0');
        Cache::forget('bcv_auto_sync_cooldown');

        return redirect()->route('settings.bcv.edit')->with(
            'success',
            $enabled
                ? 'Actualización automática de la tasa BCV activada.'
                : 'Actualización automática de la tasa BCV desactivada (solo carga manual).'
        );
    }

    public function editAppearance()
    {
        $this->authorizeAdmin();

        $themePrimaryColor = Setting::get('theme_primary_color', '#0f172a');
        $themeAccentColor = Setting::get('theme_accent_color', '#22c55e');
        $themeFontScale = Setting::get('theme_font_scale', '1.05');
        $themeBackgroundMode = Setting::get('theme_background_mode', 'gradient');
        $themeBackgroundImageUrl = Setting::get('theme_background_image_url', '');
        $themeLogoUrl = Setting::get('theme_logo_url', '');
        $businessName = Setting::get('business_name', 'geme');
        $themeVariant = Setting::get('theme_variant', 'classic');

        return view('settings.appearance', compact(
            'themePrimaryColor',
            'themeAccentColor',
            'themeFontScale',
            'themeBackgroundMode',
            'themeBackgroundImageUrl',
            'themeLogoUrl',
            'businessName',
            'themeVariant'
        ));
    }

    public function updateAppearance(Request $request)
    {
        $this->authorizeAdmin();

        $data = $request->validate([
            'theme_primary_color' => 'required|string|max:20',
            'theme_accent_color' => 'required|string|max:20',
            'theme_font_scale' => 'required|numeric|min:0.8|max:1.6',
            'theme_background_mode' => 'required|in:gradient,image',
            'theme_background_image_url' => 'nullable|string|max:255',
            'theme_logo_url' => 'nullable|string|max:255',
            'theme_background_image_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'theme_logo_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'business_name' => 'required|string|max:100',
            'theme_variant' => 'required|in:classic,light,dark,custom,vibrant',
        ]);

        // Aplicar presets según esquema de colores elegido.
        // En "Personalizado" se respetan los colores que el usuario escribió.
        switch ($data['theme_variant']) {
            case 'light':
                $primary = '#1f2937';
                $accent  = '#38bdf8';
                break;
            case 'dark':
                $primary = '#0b1220';
                $accent  = '#22c55e';
                break;
            case 'vibrant':
                // Esquema alegre tipo restaurante (rojo / dorado)
                $primary = '#b30000';
                $accent  = '#ffcc00';
                break;
            case 'classic':
                $primary = '#0f172a';
                $accent  = '#22c55e';
                break;
            case 'custom':
            default:
                $primary = $data['theme_primary_color'];
                $accent  = $data['theme_accent_color'];
                break;
        }

        // Si se sube un nuevo archivo de fondo, almacenarlo y usar su ruta como URL.
        if ($request->hasFile('theme_background_image_file')) {
            $path = $request->file('theme_background_image_file')->store('appearance', 'public');
            $data['theme_background_image_url'] = '/storage/' . $path;
        }

        // Si se sube un nuevo archivo de logo, almacenarlo y usar su ruta como URL.
        if ($request->hasFile('theme_logo_file')) {
            $path = $request->file('theme_logo_file')->store('appearance', 'public');
            $data['theme_logo_url'] = '/storage/' . $path;
        }

        Setting::set('theme_primary_color', $primary);
        Setting::set('theme_accent_color', $accent);
        Setting::set('theme_font_scale', (string) $data['theme_font_scale']);
        Setting::set('theme_background_mode', $data['theme_background_mode']);
        Setting::set('theme_background_image_url', $data['theme_background_image_url'] ?? '');
        Setting::set('theme_logo_url', $data['theme_logo_url'] ?? '');
        Setting::set('business_name', $data['business_name']);
        Setting::set('theme_variant', $data['theme_variant']);

        return redirect()->route('settings.appearance.edit');
    }

    public function editLocalization()
    {
        $this->authorizeAdmin();

        $locale = Setting::get('locale', config('app.locale', 'es'));
        $currencyDefault = Setting::get('currency_default', 'USD');
        $eurPerUsd = Setting::get('eur_per_usd', '');
        $clpPerUsd = Setting::get('clp_per_usd', '');
        $brlPerUsd = Setting::get('brl_per_usd', '');

        return view('settings.localization', compact('locale', 'currencyDefault', 'eurPerUsd', 'clpPerUsd', 'brlPerUsd'));
    }

    public function updateLocalization(Request $request)
    {
        $this->authorizeAdmin();

        $data = $request->validate([
            'locale' => 'required|in:es,en,pt,de',
            'currency_default' => 'required|in:USD,EUR,CLP,VES,BRL',
            'eur_per_usd' => 'nullable|numeric|min:0',
            'clp_per_usd' => 'nullable|numeric|min:0',
            'brl_per_usd' => 'nullable|numeric|min:0',
        ]);

        Setting::set('locale', $data['locale']);
        Setting::set('currency_default', $data['currency_default']);
        Setting::set('eur_per_usd', $data['eur_per_usd'] ?? '');
        Setting::set('clp_per_usd', $data['clp_per_usd'] ?? '');
        Setting::set('brl_per_usd', $data['brl_per_usd'] ?? '');

        return redirect()->route('settings.localization.edit');
    }

    public function editFinances()
    {
        $this->authorizeAdmin();

        $financesEnabled = (bool) Setting::get('finances_enabled', 0);

        return view('settings.finances', compact('financesEnabled'));
    }

    public function updateFinances(Request $request)
    {
        $this->authorizeAdmin();

        $data = $request->validate([
            'finances_enabled' => 'nullable|boolean',
        ]);

        $enabled = $request->boolean('finances_enabled');
        Setting::set('finances_enabled', $enabled ? 1 : 0);

        return redirect()->route('settings.finances.edit');
    }

    public function editCompany()
    {
        $this->authorizeAdmin();

        $operationMode = OperationMode::current();
        $operationModes = OperationMode::LABELS;
        $companyName = Setting::get('company_name', '');
        $companyTaxId = Setting::get('company_tax_id', '');
        $companyAddress = Setting::get('company_address', '');
        $companyPhone = Setting::get('company_phone', '');
        $companyEmail = Setting::get('company_email', '');
        $fiscalRegime = Setting::get('fiscal_regime', 'ORDINARIO');

        return view('settings.company', compact(
            'operationMode',
            'operationModes',
            'companyName',
            'companyTaxId',
            'companyAddress',
            'companyPhone',
            'companyEmail',
            'fiscalRegime'
        ));
    }

    public function updateCompany(Request $request)
    {
        $this->authorizeAdmin();

        $modeInput = (string) $request->input('operation_mode', OperationMode::current());
        $isPreFiscal = $modeInput === OperationMode::PRE_FISCAL;

        $data = $request->validate([
            'operation_mode' => 'nullable|in:fiscal,pre_fiscal',
            'company_name' => 'required|string|max:150',
            'company_tax_id' => $isPreFiscal ? 'nullable|string|max:20' : 'required|string|max:20',
            'company_address' => 'nullable|string|max:255',
            'company_phone' => 'nullable|string|max:50',
            'company_email' => 'nullable|email|max:100',
            'fiscal_regime' => $isPreFiscal ? 'nullable|in:ORDINARIO,SIMPLIFICADO,ESPECIAL' : 'required|in:ORDINARIO,SIMPLIFICADO,ESPECIAL',
        ], [
            'company_tax_id.required' => 'En modo Fiscal el RIF de la empresa es obligatorio (o cambia a Modo Pre-fiscal si aún estás formalizando).',
        ]);

        OperationMode::set($isPreFiscal ? OperationMode::PRE_FISCAL : OperationMode::FISCAL);

        Setting::set('company_name', $data['company_name']);
        Setting::set('company_tax_id', trim((string) ($data['company_tax_id'] ?? '')));
        Setting::set('company_address', $data['company_address'] ?? '');
        Setting::set('company_phone', $data['company_phone'] ?? '');
        Setting::set('company_email', $data['company_email'] ?? '');
        Setting::set('fiscal_regime', $data['fiscal_regime'] ?? 'ORDINARIO');

        $message = $isPreFiscal
            ? 'Datos de la empresa guardados en Modo Pre-fiscal (comprobantes internos sin validez fiscal).'
            : 'Datos fiscales actualizados (Modo Fiscal activo).';

        return redirect()->route('settings.company.edit')->with('success', $message);
    }
}
