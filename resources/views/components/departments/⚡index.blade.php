<?php

use App\Models\Department;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $name = '';
    public string $code = '';

    public function mount(): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);
    }

    public function save(): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        $this->code = strtoupper(trim($this->code));

        $this->validate([
            'name' => 'required|string|min:2|max:255|unique:departments,name',
            'code' => 'required|string|max:10|unique:departments,code',
        ]);

        Department::create([
            'name' => trim($this->name),
            'code' => $this->code,
        ]);

        $this->reset(['name', 'code']);
        session()->flash('success', 'Departemen berhasil ditambahkan.');
    }

    public function delete(int $id): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        Department::findOrFail($id)->delete();
        session()->flash('success', 'Departemen berhasil dihapus.');
    }

    #[Computed]
    public function departments()
    {
        return Department::latest()->get();
    }
};
?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">Manajemen Departemen</h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">Kelola data master divisi atau departemen perusahaan.</p>
    </div>

    @if (session('success'))
        <div class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    <!-- Form Tambah Departemen -->
    <form wire:submit="save" class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <h2 class="mb-4 text-base font-semibold text-zinc-900 dark:text-white">Tambah Departemen Baru</h2>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-2">
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Nama Departemen</label>
                <input type="text" wire:model="name" placeholder="Contoh: Operations"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                @error('name') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Kode Divisi</label>
                <input type="text" wire:model="code" placeholder="Contoh: OPS"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm uppercase text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                @error('code') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-4 flex justify-end">
            <button type="submit"
                class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">
                Simpan Departemen
            </button>
        </div>
    </form>

    <!-- Tabel Daftar Departemen -->
    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-zinc-200 bg-zinc-50 text-xs uppercase text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    <th class="px-4 py-3">Kode</th>
                    <th class="px-4 py-3">Nama Departemen</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->departments as $department)
                    <tr wire:key="dept-{{ $department->id }}">
                        <td class="px-4 py-3 font-mono font-semibold text-zinc-900 dark:text-white">{{ $department->code }}</td>
                        <td class="px-4 py-3 text-zinc-700 dark:text-zinc-300">{{ $department->name }}</td>
                        <td class="px-4 py-3 text-right">
                            <button type="button"
                                wire:click="delete({{ $department->id }})"
                                wire:confirm="Yakin ingin menghapus departemen {{ $department->name }}?"
                                class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-red-700">
                                Hapus
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-4 py-6 text-center text-zinc-500">Belum ada data departemen.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>