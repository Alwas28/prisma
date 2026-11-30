<?php

namespace App\Livewire\Forms;

use App\Enums\ActivityType;
use App\Models\GrantScheme;
use Illuminate\Validation\Rule;
use Livewire\Form;

class GrantSchemeForm extends Form
{
    public ?GrantScheme $scheme = null;

    public string $code = '';

    public string $name = '';

    public string $activity_type = 'penelitian';

    public string $duration_months = '12';

    public string $max_members = '3';

    public bool $requires_tkt = false;

    public bool $is_active = true;

    public string $description = '';

    public string $requirements = '';

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'code' => [
                'required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique(GrantScheme::class)->ignore($this->scheme?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'activity_type' => ['required', Rule::enum(ActivityType::class)],
            'duration_months' => ['required', 'integer', 'between:1,60'],
            'max_members' => ['required', 'integer', 'between:0,20'],
            'requires_tkt' => ['boolean'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'requirements' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'code.unique' => 'Kode skema sudah dipakai.',
            'code.regex' => 'Kode hanya boleh berisi huruf, angka, dan tanda hubung.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'code' => 'kode skema',
            'name' => 'nama skema',
            'activity_type' => 'jenis kegiatan',
            'duration_months' => 'durasi',
            'max_members' => 'jumlah anggota maksimal',
            'description' => 'deskripsi',
            'requirements' => 'persyaratan',
        ];
    }

    public function setScheme(GrantScheme $scheme): void
    {
        $this->scheme = $scheme;
        $this->code = $scheme->code;
        $this->name = $scheme->name;
        $this->activity_type = $scheme->activity_type->value;
        $this->duration_months = (string) $scheme->duration_months;
        $this->max_members = (string) $scheme->max_members;
        $this->requires_tkt = $scheme->requires_tkt;
        $this->is_active = $scheme->is_active;
        $this->description = $scheme->description ?? '';
        $this->requirements = $scheme->requirements ?? '';
    }

    public function save(): GrantScheme
    {
        $this->code = strtoupper(trim($this->code));
        $validated = $this->validate();

        $scheme = $this->scheme ?? new GrantScheme;
        $scheme->fill([
            ...$validated,
            'code' => strtoupper($validated['code']),
            'description' => $validated['description'] ?: null,
            'requirements' => $validated['requirements'] ?: null,
        ])->save();

        $this->reset();

        return $scheme;
    }
}
