<?php

namespace App\Livewire\Forms;

use App\Models\HelpArticle;
use App\Models\Role;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Form;

class HelpArticleForm extends Form
{
    public ?HelpArticle $article = null;

    public string $title = '';

    public string $category = 'memulai';

    public string $summary = '';

    public string $body = '';

    /**
     * Role sasaran; kosong berarti semua pengguna.
     *
     * @var list<string>
     */
    public array $audience = [];

    public string $sort_order = '0';

    public bool $is_published = true;

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:5', 'max:200'],
            'category' => ['required', Rule::in(array_keys(HelpArticle::CATEGORIES))],
            'summary' => ['nullable', 'string', 'max:300'],
            'body' => ['required', 'string', 'min:10', 'max:50000'],
            'audience' => ['array'],
            'audience.*' => [Rule::in(array_keys(Role::definitions()))],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
            'is_published' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'title' => 'judul',
            'category' => 'kategori',
            'summary' => 'ringkasan',
            'body' => 'isi panduan',
            'audience' => 'sasaran',
            'sort_order' => 'urutan',
        ];
    }

    public function setArticle(HelpArticle $article): void
    {
        $this->article = $article;
        $this->title = (string) $article->getRawOriginal('title');
        $this->category = $article->category;
        $this->summary = (string) $article->getRawOriginal('summary');
        $this->body = $article->body;
        $this->audience = $article->audience ?? [];
        $this->sort_order = (string) $article->sort_order;
        $this->is_published = $article->is_published;
    }

    public function save(): HelpArticle
    {
        $this->validate();

        $article = $this->article ?? new HelpArticle(['slug' => HelpArticle::uniqueSlug($this->title)]);
        $article->fill([
            'title' => trim($this->title),
            'category' => $this->category,
            'summary' => trim($this->summary) ?: null,
            'body' => $this->body,
            'audience' => $this->audience === [] ? null : array_values(array_unique($this->audience)),
            'sort_order' => (int) $this->sort_order,
            'is_published' => $this->is_published,
        ]);
        $article->updated_by = Auth::id();
        $article->save();

        return $article;
    }
}
