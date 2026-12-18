<?php

namespace App\Services\Marketing;

use App\Models\CustomerGroup;
use App\Models\Party;
use App\Services\CustomerInsightsService;
use Illuminate\Support\Facades\DB;

/**
 * Importa contactos de clientes desde vCard (.vcf de teléfono / Google Contacts),
 * CSV/TXT (Excel / listas de WhatsApp) o pegado rápido línea por línea.
 *
 * Deduplica por número de WhatsApp normalizado (o correo si no hay teléfono)
 * para no duplicar clientes existentes.
 */
class ContactImporter
{
    public const MAX_CONTACTS = 2000;

    /**
     * @param  array<int>  $defaultGroupIds
     * @return array{creados:int,actualizados:int,omitidos:int,grupos_creados:int,avisos:array<int,string>}
     */
    public function importFromFile(string $path, string $originalName, array $defaultGroupIds = [], bool $optIn = false): array
    {
        $content = (string) file_get_contents($path);
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        $entries = ($ext === 'vcf' || stripos($content, 'BEGIN:VCARD') !== false)
            ? $this->parseVcard($content)
            : $this->parseDelimited($content);

        return $this->persist($entries, $defaultGroupIds, $optIn);
    }

    /**
     * @param  array<int>  $defaultGroupIds
     * @return array{creados:int,actualizados:int,omitidos:int,grupos_creados:int,avisos:array<int,string>}
     */
    public function importFromText(string $text, array $defaultGroupIds = [], bool $optIn = false): array
    {
        $entries = stripos($text, 'BEGIN:VCARD') !== false
            ? $this->parseVcard($text)
            : $this->parseDelimited($text);

        return $this->persist($entries, $defaultGroupIds, $optIn);
    }

    /**
     * Parsea vCard 2.1 / 3.0 / 4.0 (Google Contacts, Android, iPhone).
     *
     * @return array<int, array{name:string,phone:string,email:string,groups:array<int,string>,document:string}>
     */
    public function parseVcard(string $content): array
    {
        // Quitar BOM y normalizar saltos de línea
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        // Desplegar líneas continuadas RFC 2425 / 6350 (espacio o tab al inicio) y soft-breaks QP (= al final)
        $content = preg_replace("/=\n/", '', $content);
        $content = preg_replace("/\n[ \t]/", '', $content);

        $blocks = preg_split('/BEGIN:VCARD/i', $content);
        $entries = [];

        foreach ($blocks as $block) {
            if (stripos($block, 'END:VCARD') === false) {
                continue;
            }
            $block = substr($block, 0, stripos($block, 'END:VCARD'));
            $name = '';
            $fallbackN = '';
            $phone = '';
            $email = '';
            $groups = [];

            foreach (explode("\n", $block) as $line) {
                $line = trim($line);
                if ($line === '' || !str_contains($line, ':')) {
                    continue;
                }
                [$left, $value] = explode(':', $line, 2);
                $leftUpper = strtoupper($left);
                $prop = explode(';', $leftUpper)[0];
                // Quitar prefijo de grupo de iCloud (ej. item1.TEL)
                if (str_contains($prop, '.')) {
                    $prop = substr($prop, strrpos($prop, '.') + 1);
                }

                if (str_contains($leftUpper, 'QUOTED-PRINTABLE')) {
                    $value = quoted_printable_decode($value);
                }
                $value = trim(str_replace(['\\,', '\\;', '\\n', '\\N'], [',', ';', ' ', ' '], $value));
                if ($value === '') {
                    continue;
                }

                if ($prop === 'FN' && $name === '') {
                    $name = $value;
                } elseif ($prop === 'N' && $fallbackN === '') {
                    $parts = array_values(array_filter(array_map('trim', explode(';', $value))));
                    if ($parts !== []) {
                        $fallbackN = count($parts) >= 2 ? trim($parts[1] . ' ' . $parts[0]) : $parts[0];
                    }
                } elseif ($prop === 'TEL' && $phone === '') {
                    $phone = $value;
                } elseif ($prop === 'EMAIL' && $email === '') {
                    $email = $value;
                } elseif ($prop === 'CATEGORIES') {
                    foreach (explode(',', $value) as $g) {
                        $g = trim($g);
                        if ($g !== '') {
                            $groups[] = $g;
                        }
                    }
                }
            }

            $finalName = $name !== '' ? $name : $fallbackN;
            if ($finalName === '' && $phone !== '') {
                $finalName = 'Contacto ' . $phone;
            }
            if ($finalName === '' || ($phone === '' && $email === '')) {
                continue;
            }

            $entries[] = [
                'name' => mb_substr($finalName, 0, 255),
                'phone' => mb_substr($phone, 0, 50),
                'email' => mb_substr($email, 0, 255),
                'groups' => array_values(array_unique($groups)),
                'document' => '',
            ];
        }

        return $entries;
    }

    /**
     * Parsea CSV/TXT con o sin cabecera, o pegado rápido ("Nombre, 04141234567").
     *
     * @return array<int, array{name:string,phone:string,email:string,groups:array<int,string>,document:string}>
     */
    public function parseDelimited(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $content = str_replace(["\r\n", "\r"], "\n", trim($content));
        if ($content === '') {
            return [];
        }

        $lines = array_values(array_filter(explode("\n", $content), fn ($l) => trim($l) !== ''));
        if ($lines === []) {
            return [];
        }

        $firstLine = $lines[0];
        $delimiter = $this->detectDelimiter($firstLine);
        $firstCells = str_getcsv($firstLine, $delimiter);
        $headerMap = $this->matchHeaderRow($firstCells);

        $startIdx = $headerMap !== null ? 1 : 0;
        $entries = [];

        for ($i = $startIdx; $i < count($lines); $i++) {
            $cells = array_map('trim', str_getcsv($lines[$i], $delimiter));
            if (array_filter($cells, fn ($c) => $c !== '') === []) {
                continue;
            }

            if ($headerMap !== null) {
                $name = $headerMap['name'] !== null ? ($cells[$headerMap['name']] ?? '') : '';
                $phone = $headerMap['phone'] !== null ? ($cells[$headerMap['phone']] ?? '') : '';
                $email = $headerMap['email'] !== null ? ($cells[$headerMap['email']] ?? '') : '';
                $doc = $headerMap['document'] !== null ? ($cells[$headerMap['document']] ?? '') : '';
                $rawGroups = $headerMap['groups'] !== null ? ($cells[$headerMap['groups']] ?? '') : '';
            } else {
                // Sin cabecera: detectar inteligentemente qué celda es teléfono, correo, nombre y grupo
                $name = '';
                $phone = '';
                $email = '';
                $doc = '';
                $rawGroups = '';
                foreach ($cells as $idx => $cell) {
                    if ($cell === '') {
                        continue;
                    }
                    if ($email === '' && filter_var($cell, FILTER_VALIDATE_EMAIL)) {
                        $email = $cell;
                    } elseif ($phone === '' && $this->looksLikePhone($cell)) {
                        $phone = $cell;
                    } elseif ($name === '') {
                        $name = $cell;
                    } elseif ($rawGroups === '' && $idx >= 2) {
                        $rawGroups = $cell;
                    }
                }
            }

            if ($name === '' && $phone !== '') {
                $name = 'Contacto ' . $phone;
            }
            if ($name === '' || ($phone === '' && $email === '')) {
                continue;
            }

            $groups = [];
            if ($rawGroups !== '') {
                foreach (preg_split('/[,|]/', $rawGroups) as $g) {
                    $g = trim($g);
                    if ($g !== '') {
                        $groups[] = $g;
                    }
                }
            }

            $entries[] = [
                'name' => mb_substr($name, 0, 255),
                'phone' => mb_substr($phone, 0, 50),
                'email' => mb_substr($email, 0, 255),
                'groups' => array_values(array_unique($groups)),
                'document' => mb_substr($doc, 0, 50),
            ];
        }

        return $entries;
    }

    /**
     * @param  array<int, array{name:string,phone:string,email:string,groups:array<int,string>,document:string}>  $entries
     * @param  array<int>  $defaultGroupIds
     */
    protected function persist(array $entries, array $defaultGroupIds, bool $optIn): array
    {
        $report = [
            'creados' => 0,
            'actualizados' => 0,
            'omitidos' => 0,
            'grupos_creados' => 0,
            'avisos' => [],
        ];

        if ($entries === []) {
            $report['avisos'][] = 'No se encontraron contactos válidos con teléfono o correo.';

            return $report;
        }

        if (count($entries) > self::MAX_CONTACTS) {
            $report['avisos'][] = 'Se procesaron solo los primeros ' . self::MAX_CONTACTS . ' contactos.';
            $entries = array_slice($entries, 0, self::MAX_CONTACTS);
        }

        DB::transaction(function () use ($entries, $defaultGroupIds, $optIn, &$report) {
            // Índices en memoria para deduplicar rápido
            $existingByWa = [];
            $existingByEmail = [];
            foreach (Party::customers()->get() as $existing) {
                $wa = CustomerInsightsService::whatsappNumber($existing->phone);
                if ($wa) {
                    $existingByWa[$wa] = $existing;
                }
                if ($existing->email) {
                    $existingByEmail[mb_strtolower(trim($existing->email))] = $existing;
                }
            }

            $groupCache = [];
            foreach (CustomerGroup::all() as $g) {
                $groupCache[mb_strtolower(trim($g->name))] = $g->id;
            }

            $validDefaultGroupIds = array_values(array_intersect(
                array_map('intval', $defaultGroupIds),
                array_values($groupCache)
            ));

            foreach ($entries as $entry) {
                $wa = CustomerInsightsService::whatsappNumber($entry['phone']);
                $emailKey = $entry['email'] !== '' ? mb_strtolower(trim($entry['email'])) : '';

                if ($wa === null && $emailKey === '') {
                    $report['omitidos']++;
                    continue;
                }

                $party = ($wa !== null && isset($existingByWa[$wa]))
                    ? $existingByWa[$wa]
                    : ($emailKey !== '' && isset($existingByEmail[$emailKey]) ? $existingByEmail[$emailKey] : null);

                if ($party) {
                    $dirty = false;
                    if (($party->phone === null || trim($party->phone) === '') && $entry['phone'] !== '') {
                        $party->phone = $entry['phone'];
                        $dirty = true;
                    }
                    if (($party->email === null || trim($party->email) === '') && $entry['email'] !== '') {
                        $party->email = $entry['email'];
                        $dirty = true;
                    }
                    if ($dirty) {
                        $party->save();
                    }
                    if ($optIn && !$party->marketing_opt_in) {
                        $party->setMarketingConsent(true, 'importacion');
                    }
                    $report['actualizados']++;
                } else {
                    $party = Party::create([
                        'type' => 'customer',
                        'name' => $entry['name'],
                        'document_number' => $entry['document'] !== '' ? $entry['document'] : null,
                        'phone' => $entry['phone'] !== '' ? $entry['phone'] : null,
                        'email' => $entry['email'] !== '' ? $entry['email'] : null,
                        'is_active' => true,
                    ]);
                    if ($optIn) {
                        $party->setMarketingConsent(true, 'importacion');
                    }
                    if ($wa !== null) {
                        $existingByWa[$wa] = $party;
                    }
                    if ($emailKey !== '') {
                        $existingByEmail[$emailKey] = $party;
                    }
                    $report['creados']++;
                }

                // Adjuntar grupos por defecto + grupos declarados en el archivo
                $attachIds = $validDefaultGroupIds;
                foreach ($entry['groups'] as $gName) {
                    $gName = mb_substr(trim($gName), 0, 80);
                    if ($gName === '') {
                        continue;
                    }
                    $key = mb_strtolower($gName);
                    if (!isset($groupCache[$key])) {
                        $createdGroup = CustomerGroup::create([
                            'name' => $gName,
                            'color' => 'info',
                        ]);
                        $groupCache[$key] = $createdGroup->id;
                        $report['grupos_creados']++;
                    }
                    $attachIds[] = $groupCache[$key];
                }

                if ($attachIds !== []) {
                    $party->groups()->syncWithoutDetaching(array_values(array_unique($attachIds)));
                }
            }
        });

        return $report;
    }

    private function detectDelimiter(string $line): string
    {
        $counts = [
            ';' => substr_count($line, ';'),
            ',' => substr_count($line, ','),
            "\t" => substr_count($line, "\t"),
        ];
        arsort($counts);
        $best = array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }

    private function matchHeaderRow(array $cells): ?array
    {
        $map = ['name' => null, 'phone' => null, 'email' => null, 'groups' => null, 'document' => null];
        $matched = 0;

        foreach ($cells as $i => $raw) {
            $h = $this->normalizeHeader($raw);
            if (in_array($h, ['nombre', 'name', 'cliente', 'contacto', 'razon social', 'full name'], true)) {
                $map['name'] ??= $i;
                $matched++;
            } elseif (in_array($h, ['telefono', 'phone', 'whatsapp', 'celular', 'movil', 'tel', 'numero', 'phone 1 - value'], true)) {
                $map['phone'] ??= $i;
                $matched++;
            } elseif (in_array($h, ['correo', 'email', 'e-mail', 'mail', 'e-mail 1 - value'], true)) {
                $map['email'] ??= $i;
                $matched++;
            } elseif (in_array($h, ['grupo', 'grupos', 'etiqueta', 'etiquetas', 'tag', 'tags', 'group', 'group membership'], true)) {
                $map['groups'] ??= $i;
                $matched++;
            } elseif (in_array($h, ['documento', 'cedula', 'rif', 'ci', 'dni', 'doc'], true)) {
                $map['document'] ??= $i;
                $matched++;
            }
        }

        return $matched >= 1 && ($map['phone'] !== null || $map['email'] !== null) ? $map : null;
    }

    private function normalizeHeader(string $header): string
    {
        $h = mb_strtolower(trim($header));
        $h = str_replace(['á', 'é', 'í', 'ó', 'ú', 'ñ'], ['a', 'e', 'i', 'o', 'u', 'n'], $h);

        return preg_replace('/\s+/', ' ', $h);
    }

    private function looksLikePhone(string $value): bool
    {
        $digits = preg_replace('/\D+/', '', $value);
        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return false;
        }
        // Rechazar si contiene letras (ej. nombres con números)
        return !preg_match('/[a-zA-Z]/', $value);
    }
}
