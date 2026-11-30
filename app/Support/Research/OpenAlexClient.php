<?php

namespace App\Support\Research;

use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;
use App\Models\Setting;

/**
 * Menarik daftar karya dari OpenAlex (gratis, tanpa langganan) berdasarkan ORCID dosen.
 */
class OpenAlexClient
{
    private const BASE_URL = 'https://api.openalex.org';

    private const MAX_PAGES = 5;

    /**
     * @return list<array<string, mixed>>
     */
    public function worksByOrcid(string $orcid): array
    {
        $candidates = [];
        $cursor = '*';

        for ($page = 0; $page < self::MAX_PAGES && $cursor; $page++) {
            $query = array_filter([
                'filter' => "author.orcid:{$orcid}",
                'per-page' => 200,
                'cursor' => $cursor,
                'select' => 'id,doi,display_name,publication_year,type,primary_location,authorships,cited_by_count',
                'mailto' => Setting::get('openalex_mailto') ?: null,
                'api_key' => Setting::get('openalex_api_key') ?: null,
            ]);

            $json = ResearchHttp::send('OpenAlex', fn () => ResearchHttp::client()->get(self::BASE_URL.'/works', $query))->json();
            $results = $json['results'] ?? [];

            foreach ($results as $work) {
                if (filled($work['display_name'] ?? null)) {
                    $candidates[] = $this->candidate($work);
                }
            }

            $cursor = $results === [] ? null : ($json['meta']['next_cursor'] ?? null);
        }

        return $candidates;
    }

    /**
     * @param  array<string, mixed>  $work
     * @return array<string, mixed>
     */
    private function candidate(array $work): array
    {
        $source = $work['primary_location']['source'] ?? null;

        return [
            'type' => $this->type((string) ($work['type'] ?? ''), (string) ($source['type'] ?? ''))->value,
            'source' => ResearchRecordSource::OpenAlex->value,
            'external_id' => basename((string) ($work['id'] ?? '')) ?: null,
            'title' => strip_tags((string) $work['display_name']),
            'year' => $work['publication_year'] ?? null,
            'authors' => collect($work['authorships'] ?? [])->pluck('author.display_name')->filter()->take(30)->implode(', ') ?: null,
            'venue' => $source['display_name'] ?? null,
            'doi' => $work['doi'] ?? null,
            'issn' => implode(', ', $source['issn'] ?? []) ?: null,
            'url' => $work['primary_location']['landing_page_url'] ?? null,
            'citations' => $work['cited_by_count'] ?? null,
        ];
    }

    private function type(string $workType, string $sourceType): ResearchRecordType
    {
        return match (true) {
            $workType === 'book' => ResearchRecordType::Book,
            $workType === 'book-chapter' => ResearchRecordType::BookChapter,
            $sourceType === 'conference' => ResearchRecordType::Proceeding,
            in_array($workType, ['article', 'review', 'letter', 'editorial'], true) => ResearchRecordType::Article,
            default => ResearchRecordType::Other,
        };
    }
}
