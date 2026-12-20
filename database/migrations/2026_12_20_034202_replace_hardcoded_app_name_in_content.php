<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ganti "SIMHIT" yang tertulis langsung di konten tersimpan agar mengikuti nama aplikasi di Pengaturan.
     * Riwayat (log audit dan notifikasi) sengaja tidak diubah.
     */
    public function up(): void
    {
        $limits = ['title' => 200, 'summary' => 300, 'body' => PHP_INT_MAX];

        foreach (DB::table('help_articles')->get(['id', 'title', 'summary', 'body']) as $article) {
            $changes = [];
            foreach ($limits as $column => $limit) {
                $text = str_replace(['SIMHIT UM Kendari', 'SIMHIT'], '{aplikasi}', (string) $article->{$column});
                if ($text !== (string) $article->{$column} && mb_strlen($text) <= $limit) {
                    $changes[$column] = $text;
                }
            }
            if ($changes !== []) {
                DB::table('help_articles')->where('id', $article->id)->update($changes);
            }
        }

        if (! DB::table('help_articles')->where('slug', 'mengenal-aplikasi')->exists()) {
            DB::table('help_articles')->where('slug', 'mengenal-simhit')->update(['slug' => 'mengenal-aplikasi']);
        }

        foreach (DB::table('tkt_instruments')->where('description', 'like', '%SIMHIT%')->get(['id', 'description']) as $instrument) {
            DB::table('tkt_instruments')->where('id', $instrument->id)->update(['description' => str_replace('SIMHIT', 'Sistem', $instrument->description)]);
        }

        DB::table('users')->where('name', 'Administrator SIMHIT')->update(['name' => 'Administrator Sistem']);

        $appName = trim((string) DB::table('settings')->where('key', 'app_name')->value('value'));
        if ($appName === '' || str_contains($appName, 'SIMHIT')) {
            return;
        }

        foreach (DB::table('announcements')->where('body', 'like', '%SIMHIT%')->orWhere('title', 'like', '%SIMHIT%')->get(['id', 'title', 'body']) as $announcement) {
            $replace = fn (string $text): string => str_replace(['SIMHIT UM Kendari', 'SIMHIT'], $appName, $text);
            $title = $replace($announcement->title);
            DB::table('announcements')->where('id', $announcement->id)->update([
                'title' => mb_strlen($title) <= 200 ? $title : $announcement->title,
                'body' => $replace($announcement->body),
            ]);
        }
    }

    public function down(): void
    {
        // Penggantian teks tidak dapat dikembalikan.
    }
};
