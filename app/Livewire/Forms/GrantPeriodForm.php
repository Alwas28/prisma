<?php

namespace App\Livewire\Forms;

use App\Models\GrantPeriod;
use Illuminate\Validation\Rule;
use Livewire\Form;

class GrantPeriodForm extends Form
{
    public ?GrantPeriod $period = null;

    public string $year = '';

    public string $description = '';

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100', Rule::unique(GrantPeriod::class)->ignore($this->period?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'year.unique' => 'Periode untuk tahun ini sudah ada.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'year' => 'tahun',
            'description' => 'keterangan',
        ];
    }

    public function setPeriod(GrantPeriod $period): void
    {
        $this->period = $period;
        $this->year = (string) $period->year;
        $this->description = $period->description ?? '';
    }

    public function save(): GrantPeriod
    {
        $validated = $this->validate();

        $period = $this->period ?? new GrantPeriod;
        $period->fill([
            'year' => (int) $validated['year'],
            'description' => $validated['description'] ?: null,
        ])->save();

        $this->reset();

        return $period;
    }
}
