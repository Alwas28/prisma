<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Contoh pengumuman LPPM untuk data dummy.
 */
class AnnouncementSeeder extends Seeder
{
    public function run(): void
    {
        $author = User::where('email', 'lppm@umkendari.ac.id')->first();

        $announcements = [
            [
                'title' => 'Sosialisasi Hibah Internal Tahun Anggaran Berjalan',
                'body' => "Seluruh dosen diundang mengikuti sosialisasi skema hibah penelitian dan PkM internal.\nMateri mencakup tata cara pengisian proposal, RAB, dan pengukuran TKT di ".config('app.name').".\n\nPanduan lengkap: https://umkendari.ac.id",
                'audience' => null,
                'is_pinned' => true,
                'published_at' => now()->subDays(3),
            ],
            [
                'title' => 'Jadwal Penilaian Reviewer',
                'body' => "Reviewer dimohon menyelesaikan penilaian substansi sebelum tahap penilaian berakhir.\nNyatakan bebas konflik kepentingan sebelum membuka proposal.",
                'audience' => [Role::REVIEWER],
                'is_pinned' => false,
                'published_at' => now()->subDay(),
            ],
            [
                'title' => 'Draft: Pengumuman Monev Tengah Tahun',
                'body' => 'Jadwal monitoring dan evaluasi akan diumumkan kemudian.',
                'audience' => [Role::DOSEN],
                'is_pinned' => false,
                'published_at' => null,
            ],
        ];

        foreach ($announcements as $announcement) {
            Announcement::updateOrCreate(['title' => $announcement['title']], [...$announcement, 'created_by' => $author?->id]);
        }
    }
}
