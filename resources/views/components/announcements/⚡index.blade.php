<?php

use App\Models\Announcement;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $title = '';
    public string $content = '';
    public bool $is_pinned = false;

    public function save(): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        $this->validate([
            'title' => 'required|string|min:3|max:255',
            'content' => 'required|string|min:5',
            'is_pinned' => 'boolean',
        ]);

        Announcement::create([
            'user_id' => auth()->id(),
            'title' => trim($this->title),
            'content' => trim($this->content),
            'is_pinned' => $this->is_pinned,
        ]);

        $this->reset(['title', 'content', 'is_pinned']);
        session()->flash('success', 'Pengumuman berhasil dipublikasikan.');
    }

    public function togglePin(int $id): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        $announcement = Announcement::findOrFail($id);
        $announcement->update([
            'is_pinned' => ! $announcement->is_pinned,
        ]);
    }

    public function delete(int $id): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        Announcement::findOrFail($id)->delete();
        session()->flash('success', 'Pengumuman berhasil dihapus.');
    }

    #[Computed]
    public function announcements()
    {
        return Announcement::with('user')
            ->orderByDesc('is_pinned')
            ->latest()
            ->get();
    }
};
?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">Papan Pengumuman Internal</h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">Informasi resmi, kebijakan, dan agenda terbaru perusahaan.</p>
    </div>

    @if (session('success'))
        <div class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    <!-- Form Tambah Pengumuman (Khusus Admin) -->
    @if (auth()->user()->role === 'admin')
        <form wire:submit="save" class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="mb-4 text-base font-semibold text-zinc-900 dark:text-white">Buat Pengumuman Baru</h2>

            <div class="space-y-4">
                <div>
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Judul Pengumuman</label>
                    <input type="text" wire:model="title" placeholder="Contoh: Jadwal Libur Nasional & Cuti Bersama"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('title') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Isi Pengumuman</label>
                    <textarea rows="3" wire:model="content" placeholder="Tuliskan detail informasi untuk seluruh karyawan..."
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"></textarea>
                    @error('content') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

                <div class="flex items-center justify-between">
                    <label class="inline-flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                        <input type="checkbox" wire:model="is_pinned" class="rounded border-zinc-300 dark:border-zinc-700">
                        <span>Sematkan di bagian atas (Pin)</span>
                    </label>

                    <button type="submit"
                        class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">
                        Publikasikan
                    </button>
                </div>
            </div>
        </form>
    @endif

    <!-- Daftar Pengumuman -->
    <div class="space-y-4">
        @forelse ($this->announcements as $item)
            <div wire:key="ann-{{ $item->id }}"
                class="rounded-xl border p-5 {{ $item->is_pinned ? 'border-amber-400 bg-amber-50/40 dark:border-amber-600/60 dark:bg-amber-950/20' : 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900' }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-base font-semibold text-zinc-900 dark:text-white">{{ $item->title }}</h3>
                            @if ($item->is_pinned)
                                <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/60 dark:text-amber-300">
                                    Disematkan
                                </span>
                            @endif
                        </div>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            Oleh {{ $item->user?->name ?? 'Admin' }} • {{ $item->created_at->diffForHumans() }}
                        </p>
                    </div>

                    @if (auth()->user()->role === 'admin')
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="togglePin({{ $item->id }})"
                                class="rounded-md border border-zinc-300 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-300 dark:hover:bg-zinc-800">
                                {{ $item->is_pinned ? 'Lepas Pin' : 'Sematkan' }}
                            </button>
                            <button type="button" wire:click="delete({{ $item->id }})"
                                wire:confirm="Hapus pengumuman ini?"
                                class="rounded-md bg-red-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-red-700">
                                Hapus
                            </button>
                        </div>
                    @endif
                </div>

                <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">{{ $item->content }}</p>
            </div>
        @empty
            <div class="rounded-xl border border-zinc-200 bg-white p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900">
                Belum ada pengumuman yang dipublikasikan.
            </div>
        @endforelse
    </div>
</div>