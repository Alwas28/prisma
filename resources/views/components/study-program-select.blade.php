@props(['id' => 'study_program_id', 'placeholder' => '— Pilih program studi —'])

{{-- Pilihan program studi dikelompokkan per fakultas. Pakai dengan wire:model pada komponen. --}}
<select id="{{ $id }}" {{ $attributes->merge(['class' => 'f-input', 'style' => 'width:100%']) }}>
    <option value="">{{ $placeholder }}</option>
    @foreach (\App\Models\Faculty::with('studyPrograms')->orderBy('name')->get() as $faculty)
        <optgroup label="{{ $faculty->name }}">
            @foreach ($faculty->studyPrograms as $program)
                <option value="{{ $program->id }}">{{ $program->fullName() }}</option>
            @endforeach
        </optgroup>
    @endforeach
</select>
