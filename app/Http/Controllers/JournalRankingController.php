<?php

namespace App\Http\Controllers;

use App\Models\JournalRanking;
use App\Models\ResearchRecord;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Impor daftar jurnal Scimago (SJR) — berkas CSV gratis dari scimagojr.com — sebagai acuan kuartil Q1–Q4
 * dan status terindeks Scopus, karena kampus tidak berlangganan Scopus.
 */
class JournalRankingController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-grant-program');

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:51200'],
            'year' => ['required', 'integer', 'min:2000', 'max:'.(now()->year + 1)],
        ], [], ['file' => 'berkas Scimago', 'year' => 'tahun data']);

        $journals = $this->parse($request->file('file')->getRealPath());

        if ($journals === []) {
            return back()->withErrors(['file' => 'Tidak ada jurnal yang terbaca. Pastikan berkas adalah CSV unduhan scimagojr.com (kolom Title, Issn, SJR Best Quartile).']);
        }

        $updated = DB::transaction(function () use ($journals, $validated) {
            JournalRanking::query()->delete();

            $timestamp = now();
            foreach (array_chunk($journals, 1000, true) as $chunk) {
                JournalRanking::insert(array_map(fn (array $journal, string $issn) => [
                    'issn' => $issn,
                    'title' => $journal['title'],
                    'quartile' => $journal['quartile'],
                    'sjr' => $journal['sjr'],
                    'year' => $validated['year'],
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ], $chunk, array_keys($chunk)));
            }

            return $this->refreshRecordQuartiles();
        });

        Audit::log('research.scimago_imported', null, 'Mengimpor daftar jurnal Scimago '.$validated['year'].' ('.number_format(count($journals), 0, ',', '.').' ISSN)', [
            'tahun' => $validated['year'],
            'issn' => count($journals),
            'rekam_diperbarui' => $updated,
        ]);

        return back()->with('toast', [
            'type' => 'success',
            'message' => 'Daftar Scimago diimpor ('.number_format(count($journals), 0, ',', '.')." ISSN); kuartil {$updated} rekam riset diperbarui.",
        ]);
    }

    /**
     * @return array<string, array{title: string, quartile: ?string, sjr: ?float}>
     */
    private function parse(string $path): array
    {
        $stream = fopen($path, 'r');
        $firstLine = (string) fgets($stream);
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
        $header = array_map(fn ($column) => Str::lower(trim((string) $column, " \t\n\r\0\x0B\"\u{FEFF}")), str_getcsv($firstLine, $delimiter, escape: ''));

        $columns = [
            'title' => array_search('title', $header, true),
            'issn' => array_search('issn', $header, true),
            'quartile' => array_search('sjr best quartile', $header, true),
            'sjr' => array_search('sjr', $header, true),
        ];

        if ($columns['title'] === false || $columns['issn'] === false) {
            fclose($stream);

            return [];
        }

        $journals = [];
        while (($row = fgetcsv($stream, null, $delimiter, escape: '')) !== false) {
            $quartile = $columns['quartile'] !== false ? strtoupper(trim((string) ($row[$columns['quartile']] ?? ''))) : '';
            $sjr = $columns['sjr'] !== false ? str_replace(',', '.', trim((string) ($row[$columns['sjr']] ?? ''))) : '';
            $journal = [
                'title' => Str::limit(trim((string) ($row[$columns['title']] ?? '')), 297),
                'quartile' => in_array($quartile, ResearchRecord::QUARTILES, true) ? $quartile : null,
                'sjr' => is_numeric($sjr) ? min((float) $sjr, 99999) : null,
            ];

            foreach (JournalRanking::issnList(preg_replace('/(\d{4})(\d{3}[\dXx])/', '$1-$2', (string) ($row[$columns['issn']] ?? ''))) as $issn) {
                $current = $journals[$issn] ?? null;
                if (! $current || ($journal['quartile'] && (! $current['quartile'] || $journal['quartile'] < $current['quartile']))) {
                    $journals[$issn] = $journal;
                }
            }
        }

        fclose($stream);

        return $journals;
    }

    /**
     * Terapkan ulang kuartil ke rekam riset ber-ISSN; mengembalikan jumlah rekam yang berubah.
     */
    private function refreshRecordQuartiles(): int
    {
        $updated = 0;

        ResearchRecord::query()->whereNotNull('issn')->chunkById(500, function ($records) use (&$updated) {
            foreach ($records as $record) {
                $quartile = JournalRanking::quartileFor($record->issn);

                if ($quartile && $quartile !== $record->quartile) {
                    $record->forceFill(['quartile' => $quartile])->saveQuietly();
                    $updated++;
                }
            }
        });

        return $updated;
    }
}
