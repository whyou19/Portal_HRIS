<?php

use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    // Filter & pencarian
    public string $search = '';
    public string $filterDepartment = 'all';
    public string $filterRole = 'all';

    // Form tambah karyawan baru
    public string $newName = '';
    public string $newEmail = '';
    public string $newPassword = '';
    public ?string $newDepartmentId = null;
    public string $newRole = 'employee';
    public $newLeaveQuota = 12;

    // State edit inline per baris (key = user id)
    public array $departmentIds = [];
    public array $roles = [];
    public array $leaveQuotas = [];

    public function mount(): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);
        $this->syncRowState();
    }

    protected function syncRowState(): void
    {
        $users = User::query()->get(['id', 'department_id', 'role', 'leave_quota']);

        foreach ($users as $user) {
            $this->departmentIds[$user->id] = $user->department_id !== null ? (string) $user->department_id : '';
            $this->roles[$user->id] = $user->role;
            $this->leaveQuotas[$user->id] = $user->leave_quota;
        }
    }

    public function createEmployee(): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        if ($this->newDepartmentId === '') {
            $this->newDepartmentId = null;
        }

        $validated = $this->validate([
            'newName' => ['required', 'string', 'min:3', 'max:255'],
            'newEmail' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'newPassword' => ['required', 'string', 'min:8'],
            'newDepartmentId' => ['nullable', 'integer', 'exists:departments,id'],
            'newRole' => ['required', Rule::in(['admin', 'employee'])],
            'newLeaveQuota' => ['required', 'integer', 'min:0', 'max:365'],
        ]);

        $employee = new User();
        $employee->name = trim($validated['newName']);
        $employee->email = strtolower(trim($validated['newEmail']));
        $employee->email_verified_at = now();
        $employee->password = Hash::make($validated['newPassword']);
        $employee->department_id = $validated['newDepartmentId'] !== null ? (int) $validated['newDepartmentId'] : null;
        $employee->role = $validated['newRole'];
        $employee->leave_quota = (int) $validated['newLeaveQuota'];
        $employee->save();

        $this->departmentIds[$employee->id] = $employee->department_id !== null ? (string) $employee->department_id : '';
        $this->roles[$employee->id] = $employee->role;
        $this->leaveQuotas[$employee->id] = $employee->leave_quota;

        $this->reset(['newName', 'newEmail', 'newPassword', 'newDepartmentId']);
        $this->newRole = 'employee';
        $this->newLeaveQuota = 12;

        unset($this->employees, $this->unassignedCount);
        session()->flash('success', "Akun {$employee->name} berhasil ditambahkan.");
    }

    public function updateEmployee(int $id): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        $employee = User::findOrFail($id);

        $rawDept = $this->departmentIds[$id] ?? null;
        $departmentId = ($rawDept === '' || $rawDept === null) ? null : $rawDept;
        $role = $this->roles[$id] ?? $employee->role;
        $quota = $this->leaveQuotas[$id] ?? null;

        if ($employee->id === auth()->id() && $role !== 'admin') {
            $this->roles[$id] = 'admin';
            session()->flash('error', 'Anda tidak dapat menurunkan peran akun Anda sendiri dari Admin.');
            return;
        }

        $validator = Validator::make([
            'department_id' => $departmentId,
            'role' => $role,
            'leave_quota' => $quota,
        ], [
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'role' => ['required', Rule::in(['admin', 'employee'])],
            'leave_quota' => ['required', 'integer', 'min:0', 'max:365'],
        ]);

        if ($validator->fails()) {
            session()->flash('error', "Gagal memperbarui {$employee->name}: " . $validator->errors()->first());
            return;
        }

        $validated = $validator->validated();

        $employee->department_id = $validated['department_id'] !== null ? (int) $validated['department_id'] : null;
        $employee->role = $validated['role'];
        $employee->leave_quota = (int) $validated['leave_quota'];
        $employee->save();

        $this->departmentIds[$id] = $employee->department_id !== null ? (string) $employee->department_id : '';
        $this->roles[$id] = $employee->role;
        $this->leaveQuotas[$id] = $employee->leave_quota;

        unset($this->employees, $this->unassignedCount);
        session()->flash('success', "Data {$employee->name} berhasil diperbarui.");
    }

    public function deleteEmployee(int $id): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        $employee = User::findOrFail($id);

        if ($employee->id === auth()->id()) {
            session()->flash('error', 'Anda tidak dapat menghapus akun yang sedang digunakan.');
            return;
        }

        $hasHistory = DB::table('leave_requests')->where('user_id', $employee->id)->exists()
            || DB::table('tickets')->where('user_id', $employee->id)->exists()
            || DB::table('announcements')->where('user_id', $employee->id)->exists();

        if ($hasHistory) {
            session()->flash('error', "Akun {$employee->name} tidak dapat dihapus karena masih memiliki riwayat cuti, tiket, atau pengumuman.");
            return;
        }

        $name = $employee->name;
        $employee->delete();

        unset($this->departmentIds[$id], $this->roles[$id], $this->leaveQuotas[$id]);
        unset($this->employees, $this->unassignedCount);
        session()->flash('success', "Akun {$name} berhasil dihapus.");
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'filterDepartment', 'filterRole']);
    }

    #[Computed]
    public function departments()
    {
        return Department::query()->orderBy('code')->get();
    }

    #[Computed]
    public function unassignedCount(): int
    {
        return User::query()->whereNull('department_id')->count();
    }

    #[Computed]
    public function employees()
    {
        $query = User::with('department');

        $search = trim($this->search);
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($this->filterDepartment === 'none') {
            $query->whereNull('department_id');
        } elseif ($this->filterDepartment !== 'all') {
            $query->where('department_id', (int) $this->filterDepartment);
        }

        if ($this->filterRole !== 'all') {
            $query->where('role', $this->filterRole);
        }

        return $query
            ->orderByRaw('CASE WHEN department_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('name')
            ->get();
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">Manajemen Karyawan</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                Tetapkan pembagian departemen, peran akses, dan kuota cuti setiap akun perusahaan.
            </p>
        </div>

        @if ($this->unassignedCount > 0)
            <button type="button"
                wire:click="$set('filterDepartment', 'none')"
                class="rounded-full bg-amber-100 px-3.5 py-1.5 text-xs font-medium text-amber-800 transition hover:bg-amber-200 dark:bg-amber-900/60 dark:text-amber-300 dark:hover:bg-amber-900">
                {{ $this->unassignedCount }} akun belum punya divisi
            </button>
        @endif
    </div>

    @if (session('success'))
        <div class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-950/50 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    <!-- Form Tambah Karyawan Baru -->
    <form wire:submit="createEmployee" class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <h2 class="mb-4 text-base font-semibold text-zinc-900 dark:text-white">Tambah Karyawan Baru</h2>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Nama Lengkap</label>
                <input type="text" wire:model="newName" placeholder="Contoh: Siti Rahma"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                @error('newName') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Email</label>
                <input type="email" wire:model="newEmail" placeholder="siti@portal.test"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                @error('newEmail') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Password Awal</label>
                <input type="password" wire:model="newPassword" placeholder="Minimal 8 karakter"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                @error('newPassword') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Departemen</label>
                <select wire:model="newDepartmentId"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    <option value="">Tanpa Divisi</option>
                    @foreach ($this->departments as $dept)
                        <option value="{{ $dept->id }}">{{ $dept->code }} – {{ $dept->name }}</option>
                    @endforeach
                </select>
                @error('newDepartmentId') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Peran Akses</label>
                <select wire:model="newRole"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    <option value="employee">Karyawan (employee)</option>
                    <option value="admin">Admin HR & IT (admin)</option>
                </select>
                @error('newRole') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Kuota Cuti (hari)</label>
                <input type="number" min="0" max="365" wire:model="newLeaveQuota"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                @error('newLeaveQuota') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-4 flex justify-end">
            <button type="submit"
                wire:loading.attr="disabled"
                wire:target="createEmployee"
                class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-60 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">
                Tambah Karyawan
            </button>
        </div>
    </form>

    <!-- Bar Pencarian & Filter -->
    <div class="flex flex-wrap items-center gap-3">
        <input type="text"
            wire:model.live.debounce.300ms="search"
            placeholder="Cari nama atau email..."
            class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none sm:w-64 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">

        <select wire:model.live="filterDepartment"
            class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
            <option value="all">Semua Divisi</option>
            <option value="none">Tanpa Divisi</option>
            @foreach ($this->departments as $dept)
                <option value="{{ $dept->id }}">{{ $dept->code }} – {{ $dept->name }}</option>
            @endforeach
        </select>

        <select wire:model.live="filterRole"
            class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-white">
            <option value="all">Semua Peran</option>
            <option value="admin">Admin</option>
            <option value="employee">Karyawan</option>
        </select>

        @if ($search !== '' || $filterDepartment !== 'all' || $filterRole !== 'all')
            <button type="button"
                wire:click="resetFilters"
                class="rounded-lg border border-zinc-300 px-3 py-2 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                Reset Filter
            </button>
        @endif
    </div>

    <!-- Tabel Daftar & Penempatan Karyawan -->
    <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-zinc-200 bg-zinc-50 text-xs uppercase text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    <th class="px-4 py-3">Karyawan</th>
                    <th class="px-4 py-3">Departemen</th>
                    <th class="px-4 py-3">Peran</th>
                    <th class="px-4 py-3">Kuota Cuti</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->employees as $employee)
                    @php
                        $isSelf = $employee->id === auth()->id();
                    @endphp
                    <tr wire:key="employee-{{ $employee->id }}" class="align-middle">
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-zinc-900 dark:text-white">{{ $employee->name }}</span>
                                @if ($isSelf)
                                    <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-[11px] font-medium text-indigo-800 dark:bg-indigo-900/60 dark:text-indigo-300">
                                        Anda
                                    </span>
                                @endif
                                @if ($employee->department_id === null)
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-900/60 dark:text-amber-300">
                                        Belum ada divisi
                                    </span>
                                @endif
                            </div>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $employee->email }}</p>
                        </td>

                        <td class="px-4 py-3">
                            <select wire:model="departmentIds.{{ $employee->id }}"
                                class="w-48 rounded-md border border-zinc-300 bg-white px-2.5 py-1.5 text-xs text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                                <option value="">Tanpa Divisi</option>
                                @foreach ($this->departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->code }} – {{ $dept->name }}</option>
                                @endforeach
                            </select>
                        </td>

                        <td class="px-4 py-3">
                            <select wire:model="roles.{{ $employee->id }}"
                                @disabled($isSelf)
                                class="w-32 rounded-md border border-zinc-300 bg-white px-2.5 py-1.5 text-xs text-zinc-900 focus:border-zinc-500 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                                <option value="employee">Karyawan</option>
                                <option value="admin">Admin</option>
                            </select>
                        </td>

                        <td class="px-4 py-3">
                            <div class="flex items-center gap-1.5">
                                <input type="number" min="0" max="365"
                                    wire:model="leaveQuotas.{{ $employee->id }}"
                                    class="w-20 rounded-md border border-zinc-300 bg-white px-2.5 py-1.5 text-xs text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">hr</span>
                            </div>
                        </td>

                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <div class="flex justify-end gap-1.5">
                                <button type="button"
                                    wire:click="updateEmployee({{ $employee->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="updateEmployee({{ $employee->id }})"
                                    class="rounded-md bg-zinc-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-zinc-700 disabled:opacity-60 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">
                                    Simpan
                                </button>

                                @if (! $isSelf)
                                    <button type="button"
                                        wire:click="deleteEmployee({{ $employee->id }})"
                                        wire:confirm="Yakin ingin menghapus akun {{ $employee->name }}?"
                                        class="rounded-md bg-red-600 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-red-700">
                                        Hapus
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-zinc-500">
                            Tidak ada data karyawan yang sesuai dengan filter.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>