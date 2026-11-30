<?php

namespace App\Livewire\Forms;

use App\Models\Announcement;
use App\Models\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Form;

class AnnouncementForm extends Form
{
    public ?Announcement $announcement = null;

    public string $title = '';

    public string $body = '';

    /**
     * Nama role penerima; kosong berarti semua pengguna.
     *
     * @var list<string>
     */
    public array $audience = [];

    public bool $is_pinned = false;

    /**
     * draft | sekarang | jadwal
     */
    public string $publish_mode = 'sekarang';

    public string $published_at = '';

    public string $expires_at = '';

    public bool $notify = true;

    public bool $notify_by_email = false;

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'audience' => ['array'],
            'audience.*' => [Rule::in(array_keys(Role::definitions()))],
            'is_pinned' => ['boolean'],
            'publish_mode' => ['required', Rule::in(['draft', 'sekarang', 'jadwal'])],
            'published_at' => [Rule::requiredIf($this->publish_mode === 'jadwal'), 'nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:today'],
            'notify' => ['boolean'],
            'notify_by_email' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'published_at.required' => 'Tentukan waktu terbit untuk pengumuman terjadwal.',
            'expires_at.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum hari ini.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'title' => 'judul',
            'body' => 'isi pengumuman',
            'audience' => 'penerima',
            'published_at' => 'waktu terbit',
            'expires_at' => 'tanggal berakhir',
        ];
    }

    public function setAnnouncement(Announcement $announcement): void
    {
        $this->announcement = $announcement;
        $this->title = $announcement->title;
        $this->body = $announcement->body;
        $this->audience = $announcement->audience ?? [];
        $this->is_pinned = $announcement->is_pinned;
        $this->publish_mode = match (true) {
            $announcement->published_at === null => 'draft',
            $announcement->published_at->isFuture() => 'jadwal',
            default => 'sekarang',
        };
        $this->published_at = $announcement->published_at?->format('Y-m-d\TH:i') ?? '';
        $this->expires_at = $announcement->expires_at?->toDateString() ?? '';
        $this->notify = $announcement->notified_at === null;
        $this->notify_by_email = false;
    }

    public function save(): Announcement
    {
        $validated = $this->validate();

        $announcement = $this->announcement ?? new Announcement(['created_by' => Auth::id()]);
        $wasPublished = $announcement->published_at !== null && ! $announcement->published_at->isFuture();

        $announcement->fill([
            'title' => $validated['title'],
            'body' => $validated['body'],
            'audience' => array_values(array_unique($validated['audience'])) ?: null,
            'is_pinned' => $validated['is_pinned'],
            'published_at' => match ($validated['publish_mode']) {
                'draft' => null,
                'jadwal' => Carbon::parse($validated['published_at']),
                default => $wasPublished ? $announcement->published_at : now(),
            },
            'expires_at' => $validated['expires_at'] ?: null,
        ])->save();

        return $announcement;
    }
}
