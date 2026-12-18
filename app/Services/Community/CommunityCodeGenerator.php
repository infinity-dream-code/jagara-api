<?php

namespace App\Services\Community;

use App\Models\Community;
use Illuminate\Support\Str;

class CommunityCodeGenerator
{
    /**
     * Format wilayah: ID-{YYMMDD}-{KEC}-{DES}-RT{xx}[-001…]
     * Format family:  ID-{YYMMDD}-FAM-{SLUG}[-001…]
     * Contoh: ID-261218-DONOROJO-TULAKAN-RT05 · ID-261218-FAM-KELUARGA-SANTOSO
     */
    public function generate(array $parts): string
    {
        $ymd = now(config('jagara.check_in.timezone', 'Asia/Jakarta'))->format('ymd');
        $prefix = strtoupper((string) config('jagara.community.code_prefix', 'ID'));
        $type = (string) ($parts['type'] ?? Community::TYPE_RT);

        if ($type === Community::TYPE_FAMILY) {
            $nameSlug = $this->slug($parts['name'] ?? 'KELUARGA');
            $base = "{$prefix}-{$ymd}-FAM-{$nameSlug}";
        } else {
            $district = $this->slug($parts['district'] ?? 'KECAMATAN');
            $village = $this->slug($parts['village'] ?? 'DESA');
            $rt = $this->rtToken($parts['rt'] ?? null);
            $base = "{$prefix}-{$ymd}-{$district}-{$village}-{$rt}";
        }

        $code = $base;
        $i = 1;

        while (Community::query()->where('code', $code)->exists()) {
            $code = $base.'-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $i++;
        }

        return $code;
    }

    public function rtToken(?string $rt): string
    {
        $digits = preg_replace('/\D+/', '', (string) $rt) ?? '';
        if ($digits === '') {
            return 'RT00';
        }
        if (strlen($digits) > 2) {
            $digits = substr($digits, -2);
        }

        return 'RT'.str_pad($digits, 2, '0', STR_PAD_LEFT);
    }

    public function slug(string $value): string
    {
        $value = Str::upper(trim($value));
        $value = preg_replace('/[^A-Z0-9]+/', '-', $value) ?? 'X';
        $value = trim($value, '-');

        return $value !== '' ? Str::limit($value, 24, '') : 'X';
    }
}