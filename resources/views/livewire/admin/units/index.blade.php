<?php

use App\Models\Faculty;
use App\Models\Role;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.app', ['header' => 'Fakultas & Program Studi', 'subtitle' => 'Administrasi Sistem'])] #[Title('Fakultas & Program Studi')] class extends Component
{
    public bool $showFaculty = false;

    public ?int $facultyId = null;

    public string $facultyCode = '';

    public string $facultyName = '';

    public bool $showProgram = false;

    public ?int $programId = null;

    public string $programFacultyId = '';

    public string $programCode = '';

    public string $programName = '';

    public string $programLevel = 'S1';

    public function mount(): void
    {
        $this->authorize('manage-grant-program');
    }

    public function createFaculty(): void
    {
        $this->reset('facultyId', 'facultyCode', 'facultyName');
        $this->resetValidation();
        $this->showFaculty = true;
    }

    public function editFaculty(int $id): void
    {
        $faculty = Faculty::findOrFail($id);
        $this->facultyId = $faculty->id;
        $this->facultyCode = $faculty->code;
        $this->facultyName = $faculty->name;
        $this->resetValidation();
        $this->showFaculty = true;
    }

    public function saveFaculty(): void
    {
        $this->authorize('manage-grant-program');
        $this->facultyCode = mb_strtoupper(trim($this->facultyCode));

        $validated = $this->validate([
            'facultyCode' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique(Faculty::class, 'code')->ignore($this->facultyId)],
            'facultyName' => ['required', 'string', 'max:150', Rule::unique(Faculty::class, 'name')->ignore($this->facultyId)],
        ], [], ['facultyCode' => 'kode', 'facultyName' => 'nama fakultas']);

        $faculty = Faculty::updateOrCreate(['id' => $this->facultyId], ['code' => $validated['facultyCode'], 'name' => $validated['facultyName']]);
        Audit::log('system.unit_saved', $faculty, ($this->facultyId ? 'Mengubah' : 'Menambah')." {$faculty->name}");

        $this->showFaculty = false;
        $this->dispatch('toast', type: 'success', message: "{$faculty->name} tersimpan.");
    }

    public function deleteFaculty(int $id): void
    {
        $this->authorize('manage-grant-program');
        $faculty = Faculty::withCount(['studyPrograms', 'users'])->findOrFail($id);

        if ($faculty->study_programs_count > 0 || $faculty->users_count > 0) {
            $this->dispatch('toast', type: 'error', message: 'Fakultas masih memiliki program studi atau pengguna.');

            return;
        }

        $faculty->delete();
        Audit::log('system.unit_deleted', null, "Menghapus {$faculty->name}", ['id' => $faculty->id]);
        $this->dispatch('toast', type: 'success', message: "{$faculty->name} dihapus.");
    }

    public function createProgram(int $facultyId): void
    {
        $this->reset('programId', 'programCode', 'programName');
        $this->programFacultyId = (string) $facultyId;
        $this->programLevel = 'S1';
        $this->resetValidation();
        $this->showProgram = true;
    }

    public function editProgram(int $id): void
    {
        $program = StudyProgram::findOrFail($id);
        $this->programId = $program->id;
        $this->programFacultyId = (string) $program->faculty_id;
        $this->programCode = $program->code;
        $this->programName = $program->name;
        $this->programLevel = $program->level;
        $this->resetValidation();
        $this->showProgram = true;
    }

    public function saveProgram(): void
    {
        $this->authorize('manage-grant-program');
        $this->programCode = mb_strtoupper(trim($this->programCode));

        $validated = $this->validate([
            'programFacultyId' => ['required', 'integer', Rule::exists(Faculty::class, 'id')],
            'programCode' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique(StudyProgram::class, 'code')->ignore($this->programId)],
            'programName' => ['required', 'string', 'max:150',
                Rule::unique(StudyProgram::class, 'name')->ignore($this->programId)
                    ->where('faculty_id', (int) $this->programFacultyId)->where('level', $this->programLevel)],
            'programLevel' => ['required', Rule::in(StudyProgram::LEVELS)],
        ], [
            'programName.unique' => 'Program studi dengan nama dan jenjang ini sudah ada di fakultas tersebut.',
        ], ['programFacultyId' => 'fakultas', 'programCode' => 'kode', 'programName' => 'nama program studi', 'programLevel' => 'jenjang']);

        $program = StudyProgram::updateOrCreate(['id' => $this->programId], [
            'faculty_id' => (int) $validated['programFacultyId'],
            'code' => $validated['programCode'],
            'name' => $validated['programName'],
            'level' => $validated['programLevel'],
        ]);

        // Fakultas pengguna mengikuti fakultas prodi bila prodi dipindahkan.
        $program->users()->where('faculty_id', '!=', $program->faculty_id)->update(['faculty_id' => $program->faculty_id]);

        Audit::log('system.unit_saved', $program, ($this->programId ? 'Mengubah' : 'Menambah')." prodi {$program->fullName()}");
        $this->showProgram = false;
        $this->dispatch('toast', type: 'success', message: "Prodi {$program->fullName()} tersimpan.");
    }

    public function deleteProgram(int $id): void
    {
        $this->authorize('manage-grant-program');
        $program = StudyProgram::withCount('users')->findOrFail($id);

        if ($program->users_count > 0) {
            $this->dispatch('toast', type: 'error', message: "Prodi masih memiliki {$program->users_count} pengguna. Pindahkan pengguna terlebih dahulu.");

            return;
        }

        $program->delete();
        Audit::log('system.unit_deleted', null, "Menghapus prodi {$program->fullName()}", ['id' => $program->id]);
        $this->dispatch('toast', type: 'success', message: 'Program studi dihapus.');
    }

    public function with(): array
    {
        return [
            'faculties' => Faculty::query()
                ->withCount('users')
                ->with(['studyPrograms' => fn ($query) => $query->withCount('users')])
                ->orderBy('name')
                ->get(),
            'levels' => StudyProgram::LEVELS,
            'unassigned' => User::whereNull('faculty_id')
                ->whereHas('roles', fn ($query) => $query->whereIn('name', [Role::DOSEN, Role::ANGGOTA]))
                ->count(),
        ];
    }
}; ?>

<div class="flex flex-col gap-5">
    <div class="card animate-fadeUp">
        <div class="card-body" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:space-between;align-items:center">
            <div style="font-size:13px;color:var(--sub)">
                {{ $faculties->count() }} fakultas · {{ $faculties->sum(fn ($faculty) => $faculty->studyPrograms->count()) }} program studi
                @if ($unassigned > 0)
                    · <a href="{{ route('admin.users', ['role' => 'dosen']) }}" wire:navigate class="link">{{ $unassigned }} dosen belum memiliki prodi</a>
                @endif
            </div>
            <button type="button" class="btn btn-primary" style="padding:7px 14px;font-size:12.5px" wire:click="createFaculty">
                <i class="fa-solid fa-plus"></i>Tambah Fakultas
            </button>
        </div>
    </div>

    @forelse ($faculties as $faculty)
        <div class="card animate-fadeUp d1" wire:key="faculty-{{ $faculty->id }}">
            <div class="card-header">
                <div class="card-title">
                    <code class="a-text" style="font-size:12px;margin-right:6px">{{ $faculty->code }}</code>{{ $faculty->name }}
                    <span class="badge badge-gray" style="margin-left:6px">{{ $faculty->users_count }} pengguna</span>
                </div>
                <div class="row-actions">
                    <button type="button" class="btn btn-secondary" style="padding:6px 12px;font-size:12px" wire:click="createProgram({{ $faculty->id }})">
                        <i class="fa-solid fa-plus"></i>Prodi
                    </button>
                    <button type="button" class="row-btn" title="Ubah fakultas" wire:click="editFaculty({{ $faculty->id }})"><i class="fa-solid fa-pen"></i></button>
                    <button type="button" class="row-btn" title="Hapus fakultas" wire:click="deleteFaculty({{ $faculty->id }})" wire:confirm="Hapus {{ $faculty->name }}?"><i class="fa-solid fa-trash-can"></i></button>
                </div>
            </div>
            <div style="overflow-x:auto">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Program Studi</th>
                            <th style="text-align:right">Pengguna</th>
                            <th style="text-align:right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($faculty->studyPrograms as $program)
                            <tr wire:key="program-{{ $program->id }}">
                                <td><code style="font-size:12px">{{ $program->code }}</code></td>
                                <td class="td-main">{{ $program->fullName() }}</td>
                                <td style="text-align:right">{{ $program->users_count }}</td>
                                <td style="text-align:right">
                                    <div class="row-actions" style="justify-content:flex-end">
                                        <button type="button" class="row-btn" title="Ubah" wire:click="editProgram({{ $program->id }})"><i class="fa-solid fa-pen"></i></button>
                                        <button type="button" class="row-btn" title="Hapus" wire:click="deleteProgram({{ $program->id }})" wire:confirm="Hapus prodi {{ $program->fullName() }}?"><i class="fa-solid fa-trash-can"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" style="text-align:center;color:var(--muted);padding:18px">Belum ada program studi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty-state">
                <div class="empty-icon"><i class="fa-solid fa-building-columns"></i></div>
                <div style="font-size:15px;font-weight:600;margin-top:12px">Belum ada fakultas</div>
                <p style="font-size:13px;color:var(--sub);margin-top:4px">Tambahkan fakultas dan program studi sesuai struktur universitas.</p>
            </div>
        </div>
    @endforelse

    <x-form-modal model="showFaculty" :title="$facultyId ? 'Ubah Fakultas' : 'Tambah Fakultas'" icon="fa-building-columns" maxWidth="480px">
        <form wire:submit="saveFaculty">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div>
                    <label class="f-label" for="faculty-code">Kode</label>
                    <input id="faculty-code" type="text" class="f-input @error('facultyCode') is-invalid @enderror" wire:model="facultyCode" maxlength="20" style="width:100%;text-transform:uppercase">
                    @error('facultyCode') <div class="f-error">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label class="f-label" for="faculty-name">Nama Fakultas</label>
                    <input id="faculty-name" type="text" class="f-input @error('facultyName') is-invalid @enderror" wire:model="facultyName" style="width:100%">
                    @error('facultyName') <div class="f-error">{{ $message }}</div> @enderror
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i>Simpan</button>
            </div>
        </form>
    </x-form-modal>

    <x-form-modal model="showProgram" :title="$programId ? 'Ubah Program Studi' : 'Tambah Program Studi'" icon="fa-graduation-cap" maxWidth="520px">
        <form wire:submit="saveProgram">
            <div class="modal-body" style="display:flex;flex-direction:column;gap:14px">
                <div>
                    <label class="f-label" for="program-faculty">Fakultas</label>
                    <select id="program-faculty" class="f-input @error('programFacultyId') is-invalid @enderror" wire:model="programFacultyId" style="width:100%">
                        @foreach ($faculties as $faculty)
                            <option value="{{ $faculty->id }}">{{ $faculty->name }}</option>
                        @endforeach
                    </select>
                    @error('programFacultyId') <div class="f-error">{{ $message }}</div> @enderror
                </div>
                <div style="display:grid;grid-template-columns:120px 1fr 110px;gap:10px">
                    <div>
                        <label class="f-label" for="program-code">Kode</label>
                        <input id="program-code" type="text" class="f-input @error('programCode') is-invalid @enderror" wire:model="programCode" maxlength="20" style="width:100%;text-transform:uppercase">
                    </div>
                    <div>
                        <label class="f-label" for="program-name">Nama Program Studi</label>
                        <input id="program-name" type="text" class="f-input @error('programName') is-invalid @enderror" wire:model="programName" style="width:100%">
                    </div>
                    <div>
                        <label class="f-label" for="program-level">Jenjang</label>
                        <select id="program-level" class="f-input" wire:model="programLevel" style="width:100%">
                            @foreach ($levels as $level)
                                <option value="{{ $level }}">{{ $level }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                @foreach (['programCode', 'programName', 'programLevel'] as $field)
                    @error($field) <div class="f-error">{{ $message }}</div> @enderror
                @endforeach
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-secondary" @click="open = false">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i>Simpan</button>
            </div>
        </form>
    </x-form-modal>
</div>
