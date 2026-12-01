<?php

namespace App\Modules\Leads\Application\Services;

/**
 * Fiscal identifiers per country, with the official check digit where one exists.
 * normalize() returns the canonical value (digits, plus the check character for CL) or null when invalid.
 * Bolivia's NIT has no public check-digit algorithm: only the format is validated.
 */
class TaxIdValidator
{
    /** Identifier name per country (also the label searched on websites). */
    public const TYPES = [
        'BO' => 'NIT', 'PE' => 'RUC', 'EC' => 'RUC', 'PY' => 'RUC', 'CL' => 'RUT', 'UY' => 'RUT', 'AR' => 'CUIT',
        'BR' => 'CNPJ', 'CO' => 'NIT', 'MX' => 'RFC', 'IT' => 'PIVA', 'ES' => 'NIF',
    ];

    public static function typeFor(?string $country): ?string
    {
        return self::TYPES[strtoupper((string) $country)] ?? null;
    }

    /** @return array{type: string, value: string}|null */
    public function normalize(?string $country, ?string $raw): ?array
    {
        $country = strtoupper((string) $country);
        $type = self::typeFor($country);
        if ($type === null || $raw === null || trim($raw) === '') {
            return null;
        }
        $clean = strtoupper(preg_replace('/[\s.\-\/]/', '', $raw) ?? '');
        $value = match ($country) {
            'BO' => preg_match('/^\d{7,13}$/', $clean) ? $clean : null,
            'PE' => $this->peRuc($clean),
            'EC' => $this->ecRuc($clean),
            'PY' => $this->pyRuc($clean),
            'CL' => $this->clRut($clean),
            'UY' => $this->uyRut($clean),
            'AR' => $this->arCuit($clean),
            'BR' => $this->brCnpj($clean),
            'CO' => $this->coNit($clean),
            'MX' => preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u', $clean) ? $clean : null,
            'IT' => $this->itPiva(preg_replace('/^IT/', '', $clean) ?? ''),
            'ES' => preg_match('/^([0-9]{8}[A-Z]|[XYZ][0-9]{7}[A-Z]|[ABCDEFGHJNPQRSUVW][0-9]{7}[0-9A-J])$/', preg_replace('/^ES/', '', $clean) ?? '') ? preg_replace('/^ES/', '', $clean) : null,
            default => null,
        };

        return $value === null ? null : ['type' => $type, 'value' => $value];
    }

    /** @param list<int> $weights applied left to right to the first count($weights) digits */
    private function weighted(string $digits, array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $w) {
            $sum += (int) $digits[$i] * $w;
        }

        return $sum;
    }

    private function peRuc(string $v): ?string
    {
        if (! preg_match('/^(10|15|16|17|20)\d{9}$/', $v)) {
            return null;
        }
        $r = 11 - $this->weighted($v, [5, 4, 3, 2, 7, 6, 5, 4, 3, 2]) % 11;
        $dv = $r === 10 ? 0 : ($r === 11 ? 1 : $r);

        return $dv === (int) $v[10] ? $v : null;
    }

    private function ecRuc(string $v): ?string
    {
        if (! preg_match('/^\d{13}$/', $v) || (int) substr($v, 10) < 1) {
            return null;
        }
        $province = (int) substr($v, 0, 2);
        if (! (($province >= 1 && $province <= 24) || $province === 30)) {
            return null;
        }
        $third = (int) $v[2];
        if ($third < 6) { // natural person: cédula, modulo 10
            $sum = 0;
            foreach ([2, 1, 2, 1, 2, 1, 2, 1, 2] as $i => $w) {
                $p = (int) $v[$i] * $w;
                $sum += $p > 9 ? $p - 9 : $p;
            }

            return (10 - $sum % 10) % 10 === (int) $v[9] ? $v : null;
        }
        [$weights, $pos] = match ($third) {
            6 => [[3, 2, 7, 6, 5, 4, 3, 2], 8],      // public entity
            9 => [[4, 3, 2, 7, 6, 5, 4, 3, 2], 9],   // private company
            default => [null, null],
        };
        if ($weights === null) {
            return null;
        }
        $r = $this->weighted($v, $weights) % 11;
        $dv = $r === 0 ? 0 : 11 - $r;

        return $dv === (int) $v[$pos] ? $v : null;
    }

    private function pyRuc(string $v): ?string
    {
        if (! preg_match('/^(\d{5,8})(\d)$/', $v, $m)) {
            return null;
        }
        $sum = 0;
        $k = 2;
        for ($i = strlen($m[1]) - 1; $i >= 0; $i--) {
            $sum += (int) $m[1][$i] * $k;
            $k = $k === 11 ? 2 : $k + 1;
        }
        $r = $sum % 11;
        $dv = $r > 1 ? 11 - $r : 0;

        return $dv === (int) $m[2] ? $v : null;
    }

    private function clRut(string $v): ?string
    {
        if (! preg_match('/^(\d{7,8})([0-9K])$/', $v, $m)) {
            return null;
        }
        $sum = 0;
        $k = 2;
        for ($i = strlen($m[1]) - 1; $i >= 0; $i--) {
            $sum += (int) $m[1][$i] * $k;
            $k = $k === 7 ? 2 : $k + 1;
        }
        $r = 11 - $sum % 11;
        $dv = $r === 11 ? '0' : ($r === 10 ? 'K' : (string) $r);

        return $dv === $m[2] ? $v : null;
    }

    private function uyRut(string $v): ?string
    {
        if (! preg_match('/^\d{12}$/', $v)) {
            return null;
        }
        $r = 11 - $this->weighted($v, [4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]) % 11;
        $dv = $r === 11 ? 0 : $r;

        return $dv !== 10 && $dv === (int) $v[11] ? $v : null;
    }

    private function arCuit(string $v): ?string
    {
        if (! preg_match('/^(20|23|24|25|26|27|30|33|34)\d{9}$/', $v)) {
            return null;
        }
        $r = 11 - $this->weighted($v, [5, 4, 3, 2, 7, 6, 5, 4, 3, 2]) % 11;
        $dv = $r === 11 ? 0 : $r;

        return $dv !== 10 && $dv === (int) $v[10] ? $v : null;
    }

    private function brCnpj(string $v): ?string
    {
        if (! preg_match('/^\d{14}$/', $v) || preg_match('/^(\d)\1{13}$/', $v)) {
            return null;
        }
        foreach ([[12, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]], [13, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]]] as [$pos, $weights]) {
            $r = $this->weighted($v, $weights) % 11;
            if (($r < 2 ? 0 : 11 - $r) !== (int) $v[$pos]) {
                return null;
            }
        }

        return $v;
    }

    private function coNit(string $v): ?string
    {
        if (! preg_match('/^(\d{6,15})(\d)$/', $v, $m)) {
            return null;
        }
        $weights = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43, 47, 53, 59, 67, 71];
        $sum = 0;
        $digits = strrev($m[1]);
        for ($i = 0; $i < strlen($digits); $i++) {
            $sum += (int) $digits[$i] * $weights[$i];
        }
        $r = $sum % 11;
        $dv = $r > 1 ? 11 - $r : $r;

        return $dv === (int) $m[2] ? $v : null;
    }

    private function itPiva(string $v): ?string
    {
        if (! preg_match('/^\d{11}$/', $v)) {
            return null;
        }
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $d = (int) $v[$i];
            if ($i % 2 === 1) {
                $d *= 2;
                $d = $d > 9 ? $d - 9 : $d;
            }
            $sum += $d;
        }

        return (10 - $sum % 10) % 10 === (int) $v[10] ? $v : null;
    }
}
