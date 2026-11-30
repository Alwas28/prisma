<?php

namespace App\Support\Research;

use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;

/**
 * Menarik daftar karya publik dari ORCID Public API (tanpa autentikasi).
 */
class OrcidClient
{
    private const BASE_URL = 'https://pub.orcid.org/v3.0';

    /**
     * @return list<array<string, mixed>>
     */
    public function works(string $orcid): array
    {
        $json = ResearchHttp::send('ORCID', fn () => ResearchHttp::client()->get(self::BASE_URL."/{$orcid}/works"), nullOnNotFound: true)?->json() ?? [];

        return collect($json['group'] ?? [])
            ->map(fn (array $group) => $group['work-summary'][0] ?? null)
            ->filter(fn ($summary) => filled($summary['title']['title']['value'] ?? null))
            ->map(fn (array $summary) => [
                'type' => $this->type((string) ($summary['type'] ?? ''))->value,
                'source' => ResearchRecordSource::Orcid->value,
                'external_id' => isset($summary['put-code']) ? (string) $summary['put-code'] : null,
                'title' => strip_tags((string) $summary['title']['title']['value']),
                'year' => isset($summary['publication-date']['year']['value']) ? (int) $summary['publication-date']['year']['value'] : null,
                'venue' => $summary['journal-title']['value'] ?? null,
                'doi' => $this->doi($summary['external-ids']['external-id'] ?? []),
                'url' => $summary['url']['value'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $identifiers
     */
    private function doi(array $identifiers): ?string
    {
        foreach ($identifiers as $identifier) {
            if (strtolower((string) ($identifier['external-id-type'] ?? '')) === 'doi') {
                return $identifier['external-id-value'] ?? null;
            }
        }

        return null;
    }

    private function type(string $type): ResearchRecordType
    {
        return match ($type) {
            'journal-article', 'review' => ResearchRecordType::Article,
            'conference-paper', 'conference-abstract' => ResearchRecordType::Proceeding,
            'book', 'edited-book' => ResearchRecordType::Book,
            'book-chapter' => ResearchRecordType::BookChapter,
            'patent' => ResearchRecordType::IntellectualProperty,
            'newspaper-article', 'magazine-article' => ResearchRecordType::MassMedia,
            default => ResearchRecordType::Other,
        };
    }
}
