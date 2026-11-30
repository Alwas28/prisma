<?php

namespace Database\Factories;

use App\Models\ResearcherProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ResearcherProfile>
 */
class ResearcherProfileFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'functional_position' => fake()->randomElement(['asisten_ahli', 'lektor', 'lektor_kepala']),
            'field_of_study' => fake()->randomElement(['Teknik Informatika', 'Pendidikan', 'Perikanan', 'Kesehatan Masyarakat', 'Manajemen']),
            'expertise' => fake()->randomElements(['Internet of Things', 'Kualitas Air', 'Pembelajaran Berbasis Proyek', 'Budidaya Perikanan', 'Sistem Informasi', 'Gizi Masyarakat', 'UMKM', 'Pemasaran Digital'], 3),
            'orcid' => self::orcid(),
            'sinta_id' => fake()->numerify('6#####'),
            'scopus_id' => fake()->numerify('57#########'),
            'scholar_id' => Str::random(12),
            'sinta_score' => fake()->numberBetween(0, 900),
            'sinta_score_3yr' => fake()->numberBetween(0, 300),
            'h_index_scopus' => fake()->numberBetween(0, 6),
            'h_index_scholar' => fake()->numberBetween(0, 15),
            'metrics_updated_on' => now()->subDays(fake()->numberBetween(1, 60))->toDateString(),
        ];
    }

    /**
     * ORCID acak dengan digit pemeriksa yang valid.
     */
    public static function orcid(): string
    {
        $base = '0000'.fake()->numerify('###########');

        return implode('-', str_split($base.ResearcherProfile::orcidCheckDigit($base), 4));
    }

    /**
     * Profil yang belum mengisi identitas peneliti.
     */
    public function empty(): static
    {
        return $this->state(fn () => [
            'functional_position' => null, 'field_of_study' => null, 'expertise' => null,
            'orcid' => null, 'sinta_id' => null, 'scopus_id' => null, 'scholar_id' => null,
            'sinta_score' => null, 'sinta_score_3yr' => null, 'h_index_scopus' => null, 'h_index_scholar' => null,
            'metrics_updated_on' => null,
        ]);
    }
}
