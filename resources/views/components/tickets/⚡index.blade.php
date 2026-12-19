<?php

use App\Models\Ticket;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $title = '';
    public string $category = 'Hardware';
    public string $priority = 'Medium';
    public string $description = '';
    public string $filterStatus = 'all';

    public function save(): void
    {
        abort_if(auth()->user()->role !== 'employee', 403);

        $this->validate([
            'title' => 'required|string|min:4|max:255',
            'category' => 'required|in:Hardware,Software,Network',
            'priority' => 'required|in:Low,Medium,High',
            'description' => 'required|string|min:10|max:2000',
        ]);

        Ticket::create([
            'user_id' => auth()->id(),
            'title' => trim($this->title),
            'category' => $this->category,
            'priority' => $this->priority,
            'description' => trim($this->description),
            'status' => 'open',
        ]);

        $this->reset(['title', 'description']);
        $this->category = 'Hardware';
        $this->priority = 'Medium';

        session()->flash('success', 'Tiket laporan kendala berhasil dikirim dan sedang menunggu penanganan tim IT.');
    }

    public function updateStatus(int $id, string $status): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);
        abort_unless(in_array($status, ['open', 'in_progress', 'resolved'], true), 422);

        $ticket = Ticket::findOrFail($id);
        $ticket->update(['status' => $status]);

        $label = match ($status) {
            'in_progress' => 'In Progress',
            'resolved' => 'Resolved',
            default => 'Open',
        };

        session()->flash('success', "Status tiket \"{$ticket->title}\" berhasil diubah menjadi {$label}.");
    }

    public function delete(int $id): void
    {
        $ticket = Ticket::findOrFail($id);

        abort_if($ticket->user_id !== auth()->id() || $ticket->status !== 'open', 403);

        $ticket->delete();
        session()->flash('success', 'Tiket berhasil dibatalkan.');
    }

    #[Computed]
    public function statusCounts(): array
    {
        $base = Ticket::query();

        if (auth()->user()->role !== 'admin') {
            $base->where('user_id', auth()->id());
        }

        $grouped = $base
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $open = (int) ($grouped['open'] ?? 0);
        $inProgress = (int) ($grouped['in_progress'] ?? 0);
        $resolved = (int) ($grouped['resolved'] ?? 0);

        return [
            'all' => $open + $inProgress + $resolved,
            'open' => $open,
            'in_progress' => $inProgress,
            'resolved' => $resolved,
        ];
    }

    #[Computed]
    public function tickets()
    {
        $query = Ticket::with('user.department');

        if (auth()->user()->role !== 'admin') {
            $query->where('user_id', auth()->id());
        }

        if ($this->filterStatus !== 'all') {
            $query->where('status', $this->filterStatus);
        }

        return $query
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE priority WHEN 'High' THEN 0 WHEN 'Medium' THEN 1 ELSE 2 END")
            ->latest()
            ->get();
    }
};
?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">IT Helpdesk</h1>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            @if (auth()->user()->role === 'admin')
                Pantau dan perbarui progres penanganan tiket kendala teknis dari seluruh karyawan.
            @else
                Laporkan kendala perangkat keras, perangkat lunak, atau jaringan dan pantau status perbaikannya.
            @endif
        </p>
    </div>

    @if (session('success'))
        <div class="rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    <!-- Form Buat Tiket Baru (Khusus Karyawan) -->
    @if (auth()->user()->role === 'employee')
        <form wire:submit="save" class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="mb-4 text-base font-semibold text-zinc-900 dark:text-white">Buat Laporan Kendala Baru</h2>

            <div class="grid gap-4 sm:grid-cols-4">
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Judul Kendala</label>
                    <input type="text" wire:model="title" placeholder="Contoh: Printer ruang HR tidak bisa konek"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('title') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Kategori</label>
                    <select wire:model="category"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        <option value="Hardware">Hardware</option>
                        <option value="Software">Software</option>
                        <option value="Network">Network</option>
                    </select>
                    @error('category') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Prioritas</label>
                    <select wire:model="priority"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        <option value="Low">Low</option>
                        <option value="Medium">Medium</option>
                        <option value="High">High</option>
                    </select>
                    @error('priority') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4">
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Deskripsi Masalah</label>
                <textarea rows="3" wire:model="description" placeholder="Jelaskan kronologi, gejala error, atau nomor ruangan..."
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"></textarea>
                @error('description') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div class="mt-4 flex justify-end">
                <button type="submit"
                    wire:loading.attr="disabled"
                    wire:target="save"
                    class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-60 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">
                    Kirim Tiket
                </button>
            </div>
        </form>
    @endif

    <!-- Filter Status -->
    <div class="flex flex-wrap items-center gap-2">
        @foreach ([
            'all' => 'Semua',
            'open' => 'Open',
            'in_progress' => 'In Progress',
            'resolved' => 'Resolved',
        ] as $key => $label)
            <button type="button"
                wire:click="$set('filterStatus', '{{ $key }}')"
                class="rounded-lg px-3 py-1.5 text-xs font-medium transition {{ $filterStatus === $key ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' : 'border border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800' }}">
                {{ $label }} ({{ $this->statusCounts[$key] }})
            </button>
        @endforeach
    </div>

    <!-- Tabel Daftar Tiket -->
    <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-zinc-200 bg-zinc-50 text-xs uppercase text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    @if (auth()->user()->role === 'admin')
                        <th class="px-4 py-3">Pelapor</th>
                    @endif
                    <th class="px-4 py-3">Kendala</th>
                    <th class="px-4 py-3">Kategori</th>
                    <th class="px-4 py-3">Prioritas</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->tickets as $ticket)
                    <tr wire:key="ticket-{{ $ticket->id }}" class="align-top">
                        @if (auth()->user()->role === 'admin')
                            <td class="whitespace-nowrap px-4 py-3">
                                <p class="font-semibold text-zinc-900 dark:text-white">{{ $ticket->user?->name ?? '-' }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $ticket->user?->department?->code ?? 'Tanpa Divisi' }} &bull; {{ $ticket->created_at->diffForHumans() }}
                                </p>
                            </td>
                        @endif

                        <td class="max-w-md px-4 py-3">
                            <p class="font-medium text-zinc-900 dark:text-white">{{ $ticket->title }}</p>
                            <p class="mt-0.5 whitespace-pre-line text-xs text-zinc-600 dark:text-zinc-400">{{ $ticket->description }}</p>
                            @if (auth()->user()->role !== 'admin')
                                <p class="mt-1 text-xs text-zinc-400">Dibuat {{ $ticket->created_at->diffForHumans() }}</p>
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-4 py-3 text-zinc-700 dark:text-zinc-300">
                            {{ $ticket->category }}
                        </td>

                        <td class="whitespace-nowrap px-4 py-3">
                            @if ($ticket->priority === 'High')
                                <span class="inline-block rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-800 dark:bg-red-900/60 dark:text-red-300">
                                    High
                                </span>
                            @elseif ($ticket->priority === 'Medium')
                                <span class="inline-block rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/60 dark:text-amber-300">
                                    Medium
                                </span>
                            @else
                                <span class="inline-block rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300">
                                    Low
                                </span>
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-4 py-3">
                            @if ($ticket->status === 'resolved')
                                <span class="inline-block rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300">
                                    Resolved
                                </span>
                            @elseif ($ticket->status === 'in_progress')
                                <span class="inline-block rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/60 dark:text-amber-300">
                                    In Progress
                                </span>
                            @else
                                <span class="inline-block rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-medium text-sky-800 dark:bg-sky-900/60 dark:text-sky-300">
                                    Open
                                </span>
                            @endif
                        </td>

                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            @if (auth()->user()->role === 'admin')
                                <div class="flex justify-end gap-1.5">
                                    @if ($ticket->status !== 'in_progress' && $ticket->status !== 'resolved')
                                        <button type="button"
                                            wire:click="updateStatus({{ $ticket->id }}, 'in_progress')"
                                            class="rounded-md bg-amber-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-amber-700">
                                            Proses
                                        </button>
                                    @endif

                                    @if ($ticket->status !== 'resolved')
                                        <button type="button"
                                            wire:click="updateStatus({{ $ticket->id }}, 'resolved')"
                                            class="rounded-md bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700">
                                            Selesai
                                        </button>
                                    @endif

                                    @if ($ticket->status !== 'open')
                                        <button type="button"
                                            wire:click="updateStatus({{ $ticket->id }}, 'open')"
                                            class="rounded-md border border-zinc-300 px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-600 dark:text-zinc-300 dark:hover:bg-zinc-800">
                                            Buka Lagi
                                        </button>
                                    @endif
                                </div>
                            @elseif ($ticket->status === 'open')
                                <button type="button"
                                    wire:click="delete({{ $ticket->id }})"
                                    wire:confirm="Yakin ingin membatalkan tiket ini?"
                                    class="rounded-md bg-red-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-red-700">
                                    Batalkan
                                </button>
                            @else
                                <span class="text-xs text-zinc-400">Sedang/Sudah Ditangani</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ auth()->user()->role === 'admin' ? 6 : 5 }}" class="px-4 py-8 text-center text-zinc-500">
                            Belum ada tiket laporan pada status ini.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>