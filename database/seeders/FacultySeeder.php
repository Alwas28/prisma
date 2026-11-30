<?php

namespace Database\Seeders;

use App\Models\Faculty;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data contoh fakultas & program studi. Sesuaikan dengan struktur resmi universitas
 * melalui menu Fakultas & Prodi.
 */
class FacultySeeder extends Seeder
{
    public function run(): void
    {
        $faculties = [
            ['FT', 'Fakultas Teknik', [['TI', 'Teknik Informatika'], ['TS', 'Teknik Sipil'], ['PWK', 'Perencanaan Wilayah dan Kota']]],
            ['FPPK', 'Fakultas Pertanian, Perikanan dan Kehutanan', [['AGT', 'Agroteknologi'], ['AGB', 'Agribisnis'], ['BDP', 'Budidaya Perairan']]],
            ['FKIP', 'Fakultas Keguruan dan Ilmu Pendidikan', [['PBI', 'Pendidikan Bahasa Inggris'], ['PMAT', 'Pendidikan Matematika']]],
            ['FISIP', 'Fakultas Ilmu Sosial dan Ilmu Politik', [['ADN', 'Ilmu Administrasi Negara'], ['IKOM', 'Ilmu Komunikasi']]],
            ['FIKES', 'Fakultas Ilmu Kesehatan', [['KEP', 'Keperawatan'], ['FAR', 'Farmasi']]],
            ['FEB', 'Fakultas Ekonomi dan Bisnis', [['MNJ', 'Manajemen'], ['AKT', 'Akuntansi']]],
        ];

        foreach ($faculties as [$code, $name, $programs]) {
            $faculty = Faculty::updateOrCreate(['code' => $code], ['name' => $name]);

            foreach ($programs as [$programCode, $programName]) {
                $faculty->studyPrograms()->updateOrCreate(['code' => $programCode], ['name' => $programName, 'level' => 'S1']);
            }
        }

        // Sebar dosen contoh ke beberapa prodi agar rekap per fakultas terisi.
        $programs = StudyProgram::orderBy('id')->get();
        User::query()
            ->whereNull('study_program_id')
            ->whereHas('roles', fn ($query) => $query->whereIn('name', ['dosen', 'anggota']))
            ->orderBy('id')
            ->get()
            ->values()
            ->each(function (User $user, int $index) use ($programs) {
                $program = $programs[$index % $programs->count()];
                $user->forceFill(['study_program_id' => $program->id, 'faculty_id' => $program->faculty_id])->save();
            });
    }
}
