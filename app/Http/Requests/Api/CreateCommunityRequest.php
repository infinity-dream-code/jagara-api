<?php

namespace App\Http\Requests\Api;

use App\Models\Community;
use App\Support\Nik;
use Illuminate\Validation\Rule;

class CreateCommunityRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $type = strtolower(trim((string) $this->input('type', '')));

        // Alias UI Indonesia → nilai kanonik API.
        if ($type === 'keluarga') {
            $type = Community::TYPE_FAMILY;
        }

        if ($type !== '') {
            $this->merge(['type' => $type]);
        }
    }

    public function rules(): array
    {
        $type = (string) $this->input('type', Community::TYPE_RT);
        $isFamily = $type === Community::TYPE_FAMILY;

        return [
            'name' => ['required', 'string', 'max:150'],
            'type' => ['nullable', Rule::in(Community::types())],
            'province' => ['nullable', 'string', 'max:100'],
            'regency' => ['nullable', 'string', 'max:100'],
            // Wilayah: wajib untuk RT/RW/desa/instansi; opsional untuk family/keluarga.
            'district' => [$isFamily ? 'nullable' : 'required', 'string', 'max:100'],
            'village' => [$isFamily ? 'nullable' : 'required', 'string', 'max:100'],
            // RT/RW selalu boleh kosong; untuk family/keluarga memang tidak diperlukan.
            'rw' => [
                Rule::requiredIf($type === Community::TYPE_RW),
                'nullable',
                'string',
                'max:20',
            ],
            'rt' => [
                Rule::requiredIf($type === Community::TYPE_RT),
                'nullable',
                'string',
                'max:20',
            ],
            'address_text' => ['nullable', 'string', 'max:255'],
            'roster' => ['nullable', 'array', 'max:2000'],
            'roster.*.nik' => array_merge(Nik::rules(), []),
            'roster.*.name' => ['nullable', 'string', 'max:100'],
            'roster.*.phone' => ['nullable', 'string', 'max:18'],
            'roster.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return array_merge(Nik::messages('roster.*.nik'), [
            'district.required' => 'Kecamatan wajib diisi kecuali tipe family/keluarga.',
            'village.required' => 'Desa/kelurahan wajib diisi kecuali tipe family/keluarga.',
            'rt.required' => 'Nomor RT wajib diisi untuk tipe rt.',
            'rw.required' => 'Nomor RW wajib diisi untuk tipe rw.',
            'type.in' => 'Tipe komunitas tidak valid. Gunakan: rt, rw, desa, instansi, family, other (alias: keluarga → family).',
        ]);
    }
}
