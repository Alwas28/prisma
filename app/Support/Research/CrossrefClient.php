<?php

namespace App\Support\Research;

use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Models\ResearchRecord;

/**
 * Melengkapi metadata publikasi dari DOI lewat Crossref REST API.
 */
class CrossrefClient
{
    private const BASE_URL = 'https://api.crossref.org/works/';

    /**
     * Metadata publikasi untuk DOI, atau null bila DOI tidak ditemukan.
     *
     * @return array<string, mixed>|null
     */
    public function lookup(string $doi): ?array
    {
        $doi = ResearchRecord::normalizeDoi($doi);

        if (! $doi) {
            return null;
        }

        $path = implode('/', array_map('rawurlencode', explode('/', $doi)));
        $work = ResearchHttp::send('Crossref', fn () => ResearchHttp::client()->get(self::BASE_URL.$path), nullOnNotFound: true)?->json('message') ?? [];

        if (blank($work['title'][0] ?? null)) {
            return null;
        }

        return [
            'type' => $this->type((string) ($work['type'] ?? ''))->value,
            'source' => ResearchRecordSource::Crossref->value,
            'title' => trim(strip_tags((string) $work['title'][0])),
            'year' => $work['issued']['date-parts'][0][0] ?? $work['published']['date-parts'][0][0] ?? null,
            'authors' => collect($work['author'] ?? [])
                ->map(fn (array $author) => trim(($author['given'] ?? '').' '.($author['family'] ?? $author['name'] ?? '')))
                ->filter()->take(30)->implode(', ') ?: null,
            'venue' => $work['container-title'][0] ?? $work['publisher'] ?? null,
            'doi' => $doi,
            'issn' => implode(', ', $work['ISSN'] ?? []) ?: null,
            'isbn' => $work['ISBN'][0] ?? null,
            'url' => $work['URL'] ?? null,
            'citations' => $work['is-referenced-by-count'] ?? null,
        ];
    }

    private function type(string $type): ResearchRecordType
    {
        return match ($type) {
            'journal-article' => ResearchRecordType::Article,
            'proceedings-article' => ResearchRecordType::Proceeding,
            'book', 'monograph', 'edited-book', 'reference-book' => ResearchRecordType::Book,
            'book-chapter' => ResearchRecordType::BookChapter,
            default => ResearchRecordType::Other,
        };
    }
}
