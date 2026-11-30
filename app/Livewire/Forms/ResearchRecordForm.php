<?php

namespace App\Livewire\Forms;

use App\Enums\FundingCategory;
use App\Enums\ResearchDocumentType;
use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Enums\ResearchScope;
use App\Models\ResearchRecord;
use App\Models\ResearchRecordDocument;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Form;

class ResearchRecordForm extends Form
{
    public ?ResearchRecord $record = null;

    public string $type = 'artikel';

    public string $title = '';

    public string $year = '';

    public string $year_end = '';

    public string $authors = '';

    public string $venue = '';

    public string $doi = '';

    public string $issn = '';

    public string $isbn = '';

    public string $url = '';

    public string $quartile = '';

    public string $sinta_rank = '';

    public string $citations = '';

    public string $ipr_kind = '';

    public string $ipr_number = '';

    public string $ipr_status = '';

    public string $ipr_date = '';

    public string $funding_category = '';

    public string $scope = '';

    public string $parent_id = '';

    public string $role = '';

    public string $funding_source = '';

    public string $funding_amount = '';

    /**
     * Dokumen pendukung baru yang akan diunggah: [type, note, file].
     *
     * @var list<array{type: string, note: string, file: mixed}>
     */
    public array $documents = [];

    /**
     * ID dokumen lama yang ditandai untuk dihapus saat disimpan.
     *
     * @var list<int>
     */
    public array $removed_documents = [];

    public function addDocument(): void
    {
        $this->documents[] = ['type' => ResearchDocumentType::suggestedFor($this->typeEnum())->value, 'note' => '', 'file' => null];
    }

    public function removeDocument(int $index): void
    {
        unset($this->documents[$index]);
        $this->documents = array_values($this->documents);
    }

    /**
     * Jumlah dokumen setelah disimpan (lama yang tidak dihapus + baru yang berisi berkas).
     */
    public function documentCount(): int
    {
        $existing = $this->record ? $this->record->documents()->whereNotIn('id', $this->removed_documents)->count() : 0;

        return $existing + collect($this->documents)->filter(fn (array $document) => $document['file'] !== null)->count();
    }

    public function typeEnum(): ResearchRecordType
    {
        return ResearchRecordType::tryFrom($this->type) ?? ResearchRecordType::Article;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $type = $this->typeEnum();
        $isActivity = $type->group() === 'kegiatan';

        return [
            'type' => ['required', Rule::enum(ResearchRecordType::class)],
            'title' => ['required', 'string', 'min:5', 'max:500'],
            'year' => ['required', 'integer', 'min:1950', 'max:'.(now()->year + 1)],
            'year_end' => ['nullable', 'integer', 'gte:year', 'max:'.(now()->year + 5)],
            'authors' => ['nullable', 'string', 'max:2000'],
            'venue' => [Rule::requiredIf(in_array($type, [ResearchRecordType::Article, ResearchRecordType::Proceeding, ResearchRecordType::Book], true)), 'nullable', 'string', 'max:300'],
            'doi' => ['nullable', 'string', 'max:255', 'regex:#^(https?://(dx\.)?doi\.org/|doi:\s*)?10\.\d{4,9}/\S+$#i'],
            'issn' => ['nullable', 'string', 'max:60'],
            'isbn' => ['nullable', 'string', 'max:40'],
            'url' => ['nullable', 'url:http,https', 'max:500'],
            'quartile' => ['nullable', Rule::in(ResearchRecord::QUARTILES)],
            'sinta_rank' => ['nullable', 'integer', 'between:1,6'],
            'citations' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'ipr_kind' => [Rule::requiredIf($type === ResearchRecordType::IntellectualProperty), 'nullable', Rule::in(array_keys(ResearchRecord::IPR_KINDS))],
            'ipr_number' => [Rule::requiredIf($type === ResearchRecordType::IntellectualProperty), 'nullable', 'string', 'max:100'],
            'ipr_status' => [Rule::requiredIf($type === ResearchRecordType::IntellectualProperty), 'nullable', Rule::in(array_keys(ResearchRecord::IPR_STATUSES))],
            'ipr_date' => ['nullable', 'date', 'before_or_equal:today'],
            'role' => [Rule::requiredIf($isActivity), 'nullable', Rule::in(array_keys(ResearchRecord::ROLES))],
            'funding_category' => [Rule::requiredIf($isActivity), 'nullable', Rule::enum(FundingCategory::class)],
            'scope' => [Rule::requiredIf($isActivity), 'nullable', Rule::enum(ResearchScope::class)],
            'funding_source' => ['nullable', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer'],
            'funding_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'documents' => ['array', 'max:'.ResearchRecordDocument::MAX_PER_RECORD],
            'documents.*.type' => ['required', Rule::enum(ResearchDocumentType::class)],
            'documents.*.note' => ['nullable', 'string', 'max:150'],
            'documents.*.file' => ['nullable', 'file', 'mimes:'.ResearchRecordDocument::MIMES, 'max:'.ResearchRecordDocument::MAX_KILOBYTES],
            'removed_documents.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'doi.regex' => 'DOI tidak valid (contoh: 10.1234/abcd.2024.001).',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'type' => 'jenis',
            'title' => 'judul',
            'year' => 'tahun',
            'year_end' => 'tahun selesai',
            'ipr_status' => 'status HKI',
            'ipr_date' => 'tanggal permohonan/pencatatan',
            'funding_category' => 'sumber pendanaan',
            'scope' => 'lingkup',
            'parent_id' => 'penelitian/pengabdian asal',
            'authors' => 'penulis/inventor',
            'venue' => $this->venueLabel(),
            'url' => 'tautan',
            'quartile' => 'kuartil',
            'sinta_rank' => 'peringkat SINTA',
            'citations' => 'jumlah sitasi',
            'ipr_kind' => 'jenis HKI',
            'ipr_number' => 'nomor pencatatan/permohonan',
            'role' => 'peran',
            'funding_source' => 'nama pemberi dana',
            'funding_amount' => 'jumlah dana',
            'documents.*.type' => 'jenis dokumen',
            'documents.*.note' => 'keterangan dokumen',
            'documents.*.file' => 'berkas dokumen',
        ];
    }

    public function venueLabel(): string
    {
        return match ($this->typeEnum()) {
            ResearchRecordType::Article => 'nama jurnal',
            ResearchRecordType::Proceeding => 'nama seminar/prosiding',
            ResearchRecordType::Book, ResearchRecordType::BookChapter => 'penerbit',
            ResearchRecordType::IntellectualProperty => 'pemegang hak',
            ResearchRecordType::Research, ResearchRecordType::CommunityService => 'skema/program',
            ResearchRecordType::MassMedia => 'nama media',
            ResearchRecordType::Other => 'keterangan',
        };
    }

    public function setRecord(ResearchRecord $record): void
    {
        $this->record = $record;
        $this->fillFrom([
            ...$record->only(['title', 'authors', 'venue', 'doi', 'issn', 'isbn', 'url', 'quartile', 'ipr_kind', 'ipr_number', 'role', 'funding_source']),
            'type' => $record->type->value,
            'year' => $record->year,
            'year_end' => $record->year_end,
            'ipr_status' => $record->ipr_status,
            'ipr_date' => $record->ipr_date?->toDateString(),
            'funding_category' => $record->funding_category?->value,
            'scope' => $record->scope?->value,
            'parent_id' => $record->parent_id,
            'sinta_rank' => $record->sinta_rank,
            'citations' => $record->citations,
            'funding_amount' => $record->funding_amount !== null ? (string) (float) $record->funding_amount : null,
        ]);
    }

    /**
     * Isi kolom dari array (rekam atau hasil pencarian DOI); kolom kosong pada sumber tidak menimpa isian.
     *
     * @param  array<string, mixed>  $values
     */
    public function fillFrom(array $values, bool $onlyBlank = false): void
    {
        foreach (['type', 'title', 'year', 'year_end', 'ipr_status', 'ipr_date', 'funding_category', 'scope', 'parent_id', 'authors', 'venue', 'doi', 'issn', 'isbn', 'url', 'quartile', 'sinta_rank', 'citations', 'ipr_kind', 'ipr_number', 'role', 'funding_source', 'funding_amount'] as $field) {
            if (! array_key_exists($field, $values) || ($onlyBlank && $this->{$field} !== '' && $field !== 'type')) {
                continue;
            }
            $this->{$field} = (string) ($values[$field] ?? '');
        }
    }

    public function save(User $owner): ResearchRecord
    {
        $this->validate();

        $type = $this->typeEnum();
        $isPublication = $type->isPublication();
        $isActivity = $type->group() === 'kegiatan';
        $blank = fn (string $value) => trim($value) === '' ? null : trim($value);

        $parentId = null;
        if (($isPublication || $type === ResearchRecordType::IntellectualProperty) && $this->parent_id !== '') {
            $parentId = $owner->researchRecords()
                ->whereIn('type', [ResearchRecordType::Research, ResearchRecordType::CommunityService])
                ->when($this->record, fn ($query) => $query->whereKeyNot($this->record->id))
                ->whereKey((int) $this->parent_id)
                ->value('id');

            if (! $parentId) {
                throw ValidationException::withMessages(['form.parent_id' => 'Penelitian/pengabdian asal tidak ditemukan di profil Anda.']);
            }
        }

        $attributes = [
            'type' => $type,
            'title' => trim($this->title),
            'year' => (int) $this->year,
            'year_end' => $isActivity && $this->year_end !== '' ? (int) $this->year_end : null,
            'ipr_status' => $type === ResearchRecordType::IntellectualProperty ? $blank($this->ipr_status) : null,
            'ipr_date' => $type === ResearchRecordType::IntellectualProperty ? $blank($this->ipr_date) : null,
            'funding_category' => $isActivity ? FundingCategory::tryFrom($this->funding_category) : null,
            'scope' => $isActivity ? ResearchScope::tryFrom($this->scope) : null,
            'parent_id' => $parentId,
            'authors' => $blank($this->authors),
            'venue' => $blank($this->venue),
            'doi' => $isPublication ? $blank($this->doi) : null,
            'issn' => $isPublication ? $blank($this->issn) : null,
            'isbn' => in_array($type, [ResearchRecordType::Book, ResearchRecordType::BookChapter, ResearchRecordType::Proceeding], true) ? $blank($this->isbn) : null,
            'url' => $blank($this->url),
            'quartile' => $type === ResearchRecordType::Article || $type === ResearchRecordType::Proceeding ? $blank($this->quartile) : null,
            'sinta_rank' => $type === ResearchRecordType::Article && $this->sinta_rank !== '' ? (int) $this->sinta_rank : null,
            'citations' => $isPublication && $this->citations !== '' ? (int) $this->citations : null,
            'ipr_kind' => $type === ResearchRecordType::IntellectualProperty ? $blank($this->ipr_kind) : null,
            'ipr_number' => $type === ResearchRecordType::IntellectualProperty ? $blank($this->ipr_number) : null,
            'role' => $isActivity ? $blank($this->role) : null,
            'funding_source' => $isActivity ? $blank($this->funding_source) : null,
            'funding_amount' => $isActivity && $this->funding_amount !== '' ? (float) $this->funding_amount : null,
        ];

        $record = $this->record ?? $owner->researchRecords()->make(['source' => ResearchRecordSource::Manual]);
        $record->fill($attributes);

        if ($this->documentCount() > ResearchRecordDocument::MAX_PER_RECORD) {
            throw ValidationException::withMessages(['form.documents' => 'Maksimal '.ResearchRecordDocument::MAX_PER_RECORD.' dokumen per rekam riset.']);
        }

        // Rekam yang ditolak LPPM kembali menunggu verifikasi setelah diperbaiki.
        $record->rejected_at = null;

        $record->save();

        if ($this->removed_documents !== []) {
            $record->documents()->whereIn('id', $this->removed_documents)->get()->each->delete();
        }

        foreach ($this->documents as $document) {
            if ($document['file'] === null) {
                continue;
            }

            $record->documents()->create([
                'type' => $document['type'],
                'note' => trim((string) $document['note']) ?: null,
                'path' => $document['file']->store("research-documents/{$owner->id}", 'local'),
                'original_name' => mb_substr($document['file']->getClientOriginalName(), 0, 250),
                'size' => (int) $document['file']->getSize(),
                'uploaded_by' => $owner->id,
            ]);
        }

        return $record;
    }
}
