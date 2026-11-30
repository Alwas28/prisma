<?php

namespace App\Support\Research;

use App\Enums\ResearchRecordSource;
use App\Enums\ResearchRecordType;

/**
 * Membaca berkas ekspor profil Google Scholar (BibTeX atau CSV) menjadi kandidat rekam riset.
 * Google Scholar tidak menyediakan API, sehingga dosen mengekspor sendiri dari profilnya.
 */
class ScholarFileParser
{
    public const MAX_ENTRIES = 1000;

    /**
     * @return list<array<string, mixed>>
     */
    public function parse(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);

        $entries = str_contains($contents, '@') && preg_match('/@\w+\s*[{(]/', $contents)
            ? $this->parseBibtex($contents)
            : $this->parseCsv($contents);

        return array_slice(array_values(array_filter($entries, fn (array $entry) => mb_strlen($entry['title']) >= 5)), 0, self::MAX_ENTRIES);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseBibtex(string $contents): array
    {
        $entries = [];
        $length = strlen($contents);
        $offset = 0;

        while (preg_match('/@(\w+)\s*([{(])/', $contents, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $type = strtolower($match[1][0]);
            $start = $match[2][1] + 1;
            $close = $match[2][0] === '{' ? '}' : ')';
            $depth = 1;
            $position = $start;

            while ($position < $length && $depth > 0) {
                $character = $contents[$position];
                if ($character === '{' || ($close === ')' && $character === '(')) {
                    $depth++;
                } elseif ($character === '}' || ($close === ')' && $character === ')')) {
                    $depth--;
                }
                $position++;
            }

            $offset = $position;

            if (in_array($type, ['comment', 'string', 'preamble'], true)) {
                continue;
            }

            $fields = $this->bibtexFields(substr($contents, $start, $position - $start - 1));

            if (filled($fields['title'] ?? null)) {
                $entries[] = $this->candidate($this->bibtexType($type), $fields);
            }
        }

        return $entries;
    }

    /**
     * @return array<string, string>
     */
    private function bibtexFields(string $body): array
    {
        $fields = [];
        $body = substr($body, (int) strpos($body, ',') + 1);
        $length = strlen($body);
        $position = 0;

        while ($position < $length && preg_match('/\G[\s,]*([A-Za-z][\w-]*)\s*=\s*/', $body, $match, 0, $position)) {
            $name = strtolower($match[1]);
            $position += strlen($match[0]);
            $value = '';

            if (($body[$position] ?? '') === '{') {
                $depth = 0;
                $begin = $position;
                do {
                    $depth += match ($body[$position]) {
                        '{' => 1,
                        '}' => -1,
                        default => 0,
                    };
                    $position++;
                } while ($position < $length && $depth > 0);
                $value = substr($body, $begin + 1, $position - $begin - 2);
            } elseif (($body[$position] ?? '') === '"') {
                $end = $position + 1;
                while ($end < $length && ($body[$end] !== '"' || $body[$end - 1] === '\\')) {
                    $end++;
                }
                $value = substr($body, $position + 1, $end - $position - 1);
                $position = $end + 1;
            } elseif (preg_match('/\G[^,}\s]+/', $body, $bare, 0, $position)) {
                $value = $bare[0];
                $position += strlen($bare[0]);
            } else {
                break;
            }

            $fields[$name] = $this->cleanLatex($value);
        }

        return $fields;
    }

    private function cleanLatex(string $value): string
    {
        $value = str_replace(['\\&', '\\%', '\\_', '\\$', '\\#', '--'], ['&', '%', '_', '$', '#', '–'], $value);
        $value = preg_replace('/\\\\[\'"`^~=.]\s*\{?([A-Za-z])\}?/', '$1', $value);
        $value = preg_replace('/\\\\[A-Za-z]+\s*/', '', $value);
        $value = str_replace(['{', '}'], '', $value);

        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    private function bibtexType(string $type): ResearchRecordType
    {
        return match ($type) {
            'article' => ResearchRecordType::Article,
            'inproceedings', 'conference', 'proceedings' => ResearchRecordType::Proceeding,
            'book' => ResearchRecordType::Book,
            'incollection', 'inbook' => ResearchRecordType::BookChapter,
            'patent' => ResearchRecordType::IntellectualProperty,
            default => ResearchRecordType::Other,
        };
    }

    /**
     * Ekspor CSV Google Scholar: Authors, Title, Publication, Volume, Number, Pages, Year, Publisher.
     *
     * @return list<array<string, mixed>>
     */
    private function parseCsv(string $contents): array
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $header = null;
        $entries = [];

        while (($row = fgetcsv($stream, escape: '')) !== false) {
            if ($header === null) {
                $header = array_map(fn ($column) => strtolower(trim((string) $column)), $row);
                if (! in_array('title', $header, true)) {
                    break;
                }

                continue;
            }

            $values = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));

            if (filled($values['title'] ?? null)) {
                $entries[] = $this->candidate(ResearchRecordType::Article, [
                    'title' => $values['title'],
                    'author' => $values['authors'] ?? '',
                    'journal' => $values['publication'] ?? '',
                    'publisher' => $values['publisher'] ?? '',
                    'year' => $values['year'] ?? '',
                ], authorsSeparator: ';');
            }
        }

        fclose($stream);

        return $entries;
    }

    /**
     * @param  array<string, string>  $fields
     * @return array<string, mixed>
     */
    private function candidate(ResearchRecordType $type, array $fields, string $authorsSeparator = ' and '): array
    {
        $year = preg_match('/\b(19|20)\d{2}\b/', (string) ($fields['year'] ?? ''), $match) ? (int) $match[0] : null;

        return [
            'type' => $type->value,
            'source' => ResearchRecordSource::Scholar->value,
            'external_id' => null,
            'title' => mb_substr(trim($fields['title']), 0, 500),
            'year' => $year,
            'authors' => $this->authors((string) ($fields['author'] ?? ''), $authorsSeparator),
            'venue' => collect([$fields['journal'] ?? null, $fields['booktitle'] ?? null, $fields['publisher'] ?? null, $fields['school'] ?? null])
                ->first(fn ($value) => filled($value)),
            'doi' => $fields['doi'] ?? null,
            'issn' => $fields['issn'] ?? null,
            'isbn' => $fields['isbn'] ?? null,
            'url' => $fields['url'] ?? null,
        ];
    }

    private function authors(string $value, string $separator): ?string
    {
        $parts = $separator === ' and '
            ? preg_split('/\s+and\s+/i', $value)
            : explode($separator, $value);

        $names = collect($parts)
            ->map(fn (string $name) => trim($name))
            ->filter()
            ->map(fn (string $name) => str_contains($name, ',')
                ? trim(implode(' ', array_reverse(array_map('trim', explode(',', $name, 2)))))
                : $name)
            ->take(30);

        return $names->isEmpty() ? null : mb_substr($names->implode(', '), 0, 2000);
    }
}
