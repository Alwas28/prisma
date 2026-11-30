<?php

namespace Database\Factories;

use App\Enums\ResearchDocumentType;
use App\Models\ResearchRecord;
use App\Models\ResearchRecordDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResearchRecordDocument>
 */
class ResearchRecordDocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'research_record_id' => ResearchRecord::factory(),
            'type' => fake()->randomElement(ResearchDocumentType::cases()),
            'note' => null,
            'path' => 'research-documents/'.fake()->uuid().'.pdf',
            'original_name' => 'dokumen.pdf',
            'size' => 20480,
        ];
    }
}
