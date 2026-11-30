<?php

namespace App\Livewire\Forms;

use App\Enums\GrantStage;
use App\Models\GrantCall;
use App\Models\GrantPeriod;
use App\Models\GrantScheme;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Form;

class GrantCallForm extends Form
{
    public ?GrantCall $call = null;

    public string $grant_period_id = '';

    public string $name = '';

    public string $description = '';

    public bool $is_published = false;

    /**
     * @var list<string>
     */
    public array $scheme_ids = [];

    /**
     * Pagu & kuota per skema untuk pembukaan ini: [scheme_id => ['budget_limit' => '', 'quota' => '']].
     *
     * @var array<int|string, array{budget_limit: string, quota: string}>
     */
    public array $scheme_settings = [];

    /**
     * Jadwal per tahapan: ['pengajuan' => ['start' => 'Y-m-d', 'end' => 'Y-m-d'], ...].
     *
     * @var array<string, array{start: string, end: string}>
     */
    public array $stages = [];

    public function resetStages(): void
    {
        $this->stages = collect(GrantStage::cases())
            ->mapWithKeys(fn (GrantStage $stage) => [$stage->value => ['start' => '', 'end' => '']])
            ->all();
    }

    /**
     * Pilih semua skema yang berstatus aktif.
     */
    public function selectActiveSchemes(): void
    {
        $this->scheme_ids = GrantScheme::where('is_active', true)
            ->pluck('id')
            ->map(fn (int $id) => (string) $id)
            ->all();

        $this->prepareSchemeSettings();
    }

    /**
     * Siapkan isian pagu & kuota (kosong) untuk setiap skema.
     */
    public function prepareSchemeSettings(): void
    {
        GrantScheme::pluck('id')
            ->each(function (int $schemeId) {
                $this->scheme_settings[$schemeId] ??= ['budget_limit' => '', 'quota' => ''];
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'grant_period_id' => ['required', Rule::exists(GrantPeriod::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_published' => ['boolean'],
            'scheme_ids' => ['required', 'array', 'min:1'],
            'scheme_ids.*' => [Rule::exists(GrantScheme::class, 'id')],
        ];

        foreach ($this->scheme_ids as $schemeId) {
            $rules["scheme_settings.{$schemeId}.budget_limit"] = ['required', 'numeric', 'min:0', 'max:9999999999999'];
            $rules["scheme_settings.{$schemeId}.quota"] = ['nullable', 'integer', 'min:1', 'max:100000'];
        }

        foreach (GrantStage::cases() as $stage) {
            $key = "stages.{$stage->value}";

            $rules["{$key}.start"] = [$stage->isRequired() ? 'required' : "required_with:{$key}.end", 'nullable', 'date'];
            $rules["{$key}.end"] = [$stage->isRequired() ? 'required' : "required_with:{$key}.start", 'nullable', 'date', "after_or_equal:{$key}.start"];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'scheme_ids.required' => 'Pilih minimal satu skema yang dibuka.',
            'scheme_ids.min' => 'Pilih minimal satu skema yang dibuka.',
            'scheme_ids.*.exists' => 'Skema yang dipilih tidak valid.',
            'scheme_settings.*.budget_limit.required' => 'Pagu maksimal wajib diisi.',
            'scheme_settings.*.budget_limit.numeric' => 'Pagu maksimal harus berupa angka.',
            'scheme_settings.*.budget_limit.min' => 'Pagu maksimal tidak boleh negatif.',
            'scheme_settings.*.quota.integer' => 'Kuota harus berupa bilangan bulat.',
            'scheme_settings.*.quota.min' => 'Kuota minimal 1 judul.',
            'stages.*.start.required' => 'Tanggal mulai wajib diisi.',
            'stages.*.start.required_with' => 'Tanggal mulai wajib diisi.',
            'stages.*.end.required' => 'Tanggal selesai wajib diisi.',
            'stages.*.end.required_with' => 'Tanggal selesai wajib diisi.',
            'stages.*.end.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'grant_period_id' => 'periode',
            'name' => 'nama pembukaan',
            'description' => 'keterangan',
        ];
    }

    public function setCall(GrantCall $call): void
    {
        $this->call = $call;
        $this->grant_period_id = (string) $call->grant_period_id;
        $this->name = $call->name;
        $this->description = $call->description ?? '';
        $this->is_published = $call->is_published;
        $this->scheme_ids = $call->schemes->pluck('id')->map(fn (int $id) => (string) $id)->all();

        $this->scheme_settings = [];
        $this->prepareSchemeSettings();
        foreach ($call->schemes as $scheme) {
            $this->scheme_settings[$scheme->id] = [
                'budget_limit' => (string) (int) $scheme->pivot->budget_limit,
                'quota' => (string) ($scheme->pivot->quota ?? ''),
            ];
        }

        $this->resetStages();
        foreach ($call->stages as $stage) {
            $this->stages[$stage->stage->value] = [
                'start' => $stage->start_date->format('Y-m-d'),
                'end' => $stage->end_date->format('Y-m-d'),
            ];
        }
    }

    public function save(): GrantCall
    {
        $validated = $this->validate();

        $call = DB::transaction(function () use ($validated) {
            $call = $this->call ?? new GrantCall;
            $call->fill([
                'grant_period_id' => $validated['grant_period_id'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'is_published' => $validated['is_published'],
            ])->save();

            $call->schemes()->sync(
                collect($validated['scheme_ids'])->mapWithKeys(fn (string $schemeId) => [$schemeId => [
                    'budget_limit' => $validated['scheme_settings'][$schemeId]['budget_limit'],
                    'quota' => $validated['scheme_settings'][$schemeId]['quota'] ?: null,
                ]])->all()
            );

            $scheduled = collect($validated['stages'])->filter(fn (array $dates) => filled($dates['start']));

            $call->stages()->whereNotIn('stage', $scheduled->keys())->delete();

            foreach ($scheduled as $stage => $dates) {
                $call->stages()->updateOrCreate(['stage' => $stage], [
                    'start_date' => $dates['start'],
                    'end_date' => $dates['end'],
                ]);
            }

            return $call;
        });

        $this->reset();
        $this->resetStages();

        return $call;
    }
}
