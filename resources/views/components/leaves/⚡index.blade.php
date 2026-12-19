<?php

use App\Models\LeaveRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    public string $type = 'Cuti Tahunan';
    public string $start_date = '';
    public string $end_date = '';
    public string $reason = '';
    public $attachment = null;
    public int $attachmentInputKey = 0;

    public string $filterStatus = 'all';
    public array $adminNotes = [];

    public function save(): void
    {
        abort_if(auth()->user()->role !== 'employee', 403);

        $this->validate([
            'type' => 'required|in:Cuti Tahunan,Sakit,Izin',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|min:5|max:1000',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:2048',
        ]);

        $days = (int) Carbon::parse($this->start_date)->startOfDay()->diffInDays(Carbon::parse($this->end_date)->startOfDay()) + 1;
        $sisaKuota = (int) auth()->user()->leave_quota;

        // Jika nanti ingin hanya Cuti Tahunan yang memotong kuota, tambahkan kondisi: $this->type === 'Cuti Tahunan' &&
        if ($sisaKuota < $days) {
            $this->addError('end_date', "Sisa kuota cuti Anda ({$sisaKuota} hari) tidak mencukupi untuk durasi {$days} hari.");
            return;
        }

        $path = $this->attachment
            ? $this->attachment->store('attachments', 'public')
            : null;

        LeaveRequest::create([
            'user_id' => auth()->id(),
            'type' => $this->type,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'reason' => trim($this->reason),
            'attachment' => $path,
            'status' => 'pending',
        ]);

        $this->reset(['start_date', 'end_date', 'reason', 'attachment']);
        $this->type = 'Cuti Tahunan';
        $this->attachmentInputKey++;

        session()->flash('success', "Pengajuan cuti selama {$days} hari berhasil dikirim dan menunggu persetujuan Admin.");
    }

    public function approve(int $id): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        $note = trim($this->adminNotes[$id] ?? '');

        DB::transaction(function () use ($id, $note) {
            $leave = LeaveRequest::with('user')->lockForUpdate()->findOrFail($id);

            if ($leave->status !== 'pending') {
                session()->flash('error', 'Pengajuan ini sudah diproses sebelumnya.');
                return;
            }

            $days = (int) $leave->start_date->startOfDay()->diffInDays($leave->end_date->startOfDay()) + 1;
            $user = $leave->user;

            // Jika nanti ingin hanya Cuti Tahunan yang memotong kuota, bungkus validasi & decrement dengan: if ($leave->type === 'Cuti Tahunan')
            if (! $user || $user->leave_quota < $days) {
                session()->flash('error', "Kuota cuti {$user?->name} tidak mencukupi (sisa: {$user?->leave_quota} hari, dibutuhkan: {$days} hari).");
                return;
            }

            $user->decrement('leave_quota', $days);

            $leave->update([
                'status' => 'approved',
                'admin_note' => $note !== '' ? $note : null,
            ]);

            unset($this->adminNotes[$id]);
            session()->flash('success', "Pengajuan cuti {$user->name} ({$days} hari) telah disetujui.");
        });
    }

    public function reject(int $id): void
    {
        abort_if(auth()->user()->role !== 'admin', 403);

        $note = trim($this->adminNotes[$id] ?? '');
        $leave = LeaveRequest::with('user')->findOrFail($id);

        if ($leave->status !== 'pending') {
            session()->flash('error', 'Pengajuan ini sudah diproses sebelumnya.');
            return;
        }

        $leave->update([
            'status' => 'rejected',
            'admin_note' => $note !== '' ? $note : null,
        ]);

        unset($this->adminNotes[$id]);
        session()->flash('success', "Pengajuan cuti {$leave->user?->name} telah ditolak.");
    }

    public function delete(int $id): void
    {
        $leave = LeaveRequest::findOrFail($id);

        abort_if($leave->user_id !== auth()->id() || $leave->status !== 'pending', 403);

        if ($leave->attachment) {
            Storage::disk('public')->delete($leave->attachment);
        }

        $leave->delete();
        session()->flash('success', 'Pengajuan cuti berhasil dibatalkan.');
    }

    #[Computed]
    public function leaveRequests()
    {
        $query = LeaveRequest::with('user.department');

        if (auth()->user()->role !== 'admin') {
            $query->where('user_id', auth()->id());
        }

        if ($this->filterStatus !== 'all') {
            $query->where('status', $this->filterStatus);
        }

        return $query
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest()
            ->get();
    }
};
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">Pengajuan Cuti & Izin</h1>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                @if (auth()->user()->role === 'admin')
                    Tinjau, setujui, atau tolak seluruh permohonan cuti karyawan.
                @else
                    Ajukan cuti baru dan pantau status persetujuan pengajuan Anda.
                @endif
            </p>
        </div>

        @if (auth()->user()->role !== 'admin')
            <div class="rounded-xl border border-zinc-200 bg-white px-4 py-3 text-right dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-xs text-zinc-500 dark:text-zinc-400">Sisa Kuota Cuti</p>
                <p class="text-2xl font-bold text-zinc-900 dark:text-white">{{ auth()->user()->leave_quota }} <span class="text-sm font-normal text-zinc-500">hari</span></p>
            </div>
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

    <!-- Form Pengajuan Cuti (Khusus Karyawan) -->
    @if (auth()->user()->role === 'employee')
        <form wire:submit="save" class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="mb-4 text-base font-semibold text-zinc-900 dark:text-white">Form Permohonan Baru</h2>

            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Jenis Pengajuan</label>
                    <select wire:model="type"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                        <option value="Cuti Tahunan">Cuti Tahunan</option>
                        <option value="Sakit">Sakit</option>
                        <option value="Izin">Izin</option>
                    </select>
                    @error('type') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Tanggal Mulai</label>
                    <input type="date" wire:model="start_date"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('start_date') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Tanggal Selesai</label>
                    <input type="date" wire:model="end_date"
                        class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                    @error('end_date') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4">
                <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Alasan</label>
                <textarea rows="3" wire:model="reason" placeholder="Jelaskan alasan pengajuan cuti atau izin..."
                    class="w-full rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white"></textarea>
                @error('reason') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
            </div>

            <div class="mt-4 flex flex-wrap items-end justify-between gap-4">
                <div class="w-full sm:w-auto">
                    <label class="mb-1 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Lampiran Surat / Bukti (Opsional)</label>
                    <input type="file"
                        wire:key="attachment-input-{{ $attachmentInputKey }}"
                        wire:model="attachment"
                        accept=".pdf,.jpg,.jpeg,.png"
                        class="block w-full text-sm text-zinc-600 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-200 file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-zinc-800 hover:file:bg-zinc-300 dark:text-zinc-300 dark:file:bg-zinc-700 dark:file:text-zinc-100">
                    <p class="mt-1 text-xs text-zinc-500">Format: PDF, JPG, JPEG, atau PNG (maks. 2 MB).</p>
                    <div wire:loading wire:target="attachment" class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                        Mengunggah file...
                    </div>
                    @error('attachment') <p class="mt-1 text-xs text-red-500">{{ $message }}</p> @enderror
                </div>

                <button type="submit"
                    wire:loading.attr="disabled"
                    wire:target="save,attachment"
                    class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-60 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">
                    Kirim Pengajuan
                </button>
            </div>
        </form>
    @endif

    <!-- Filter Status -->
    <div class="flex flex-wrap items-center gap-2">
        @foreach (['all' => 'Semua', 'pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'] as $key => $label)
            <button type="button"
                wire:click="$set('filterStatus', '{{ $key }}')"
                class="rounded-lg px-3 py-1.5 text-xs font-medium transition {{ $filterStatus === $key ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' : 'border border-zinc-300 bg-white text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <!-- Tabel Daftar Pengajuan Cuti -->
    <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b border-zinc-200 bg-zinc-50 text-xs uppercase text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    @if (auth()->user()->role === 'admin')
                        <th class="px-4 py-3">Karyawan</th>
                    @endif
                    <th class="px-4 py-3">Jenis & Alasan</th>
                    <th class="px-4 py-3">Periode</th>
                    <th class="px-4 py-3">Lampiran</th>
                    <th class="px-4 py-3">Status & Catatan</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->leaveRequests as $leave)
                    @php
                        $days = (int) $leave->start_date->startOfDay()->diffInDays($leave->end_date->startOfDay()) + 1;
                    @endphp
                    <tr wire:key="leave-{{ $leave->id }}" class="align-top">
                        @if (auth()->user()->role === 'admin')
                            <td class="px-4 py-3">
                                <p class="font-semibold text-zinc-900 dark:text-white">{{ $leave->user?->name ?? '-' }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $leave->user?->department?->code ?? 'Tanpa Divisi' }} • Sisa: {{ $leave->user?->leave_quota ?? 0 }} hr
                                </p>
                            </td>
                        @endif

                        <td class="max-w-xs px-4 py-3">
                            <p class="font-medium text-zinc-900 dark:text-white">{{ $leave->type }}</p>
                            <p class="mt-0.5 whitespace-pre-line text-xs text-zinc-600 dark:text-zinc-400">{{ $leave->reason }}</p>
                        </td>

                        <td class="whitespace-nowrap px-4 py-3">
                            <p class="text-zinc-800 dark:text-zinc-200">
                                {{ $leave->start_date->format('d M Y') }} – {{ $leave->end_date->format('d M Y') }}
                            </p>
                            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $days }} hari</p>
                        </td>

                        <td class="whitespace-nowrap px-4 py-3">
                            @if ($leave->attachment)
                                <a href="{{ asset('storage/' . $leave->attachment) }}" target="_blank"
                                    class="text-xs font-medium text-blue-600 underline hover:text-blue-800 dark:text-blue-400">
                                    Lihat Lampiran
                                </a>
                            @else
                                <span class="text-xs text-zinc-400">-</span>
                            @endif
                        </td>

                        <td class="px-4 py-3">
                            @if ($leave->status === 'approved')
                                <span class="inline-block rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300">
                                    Disetujui
                                </span>
                            @elseif ($leave->status === 'rejected')
                                <span class="inline-block rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-800 dark:bg-red-900/60 dark:text-red-300">
                                    Ditolak
                                </span>
                            @else
                                <span class="inline-block rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/60 dark:text-amber-300">
                                    Menunggu
                                </span>
                            @endif

                            @if ($leave->admin_note)
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Catatan: {{ $leave->admin_note }}</p>
                            @endif
                        </td>

                        <td class="px-4 py-3 text-right">
                            @if (auth()->user()->role === 'admin' && $leave->status === 'pending')
                                <div class="flex flex-col items-end gap-2">
                                    <input type="text"
                                        wire:model="adminNotes.{{ $leave->id }}"
                                        placeholder="Catatan admin (opsional)"
                                        class="w-48 rounded-md border border-zinc-300 bg-white px-2.5 py-1 text-xs text-zinc-900 focus:border-zinc-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-white">
                                    <div class="flex items-center gap-1.5">
                                        <button type="button"
                                            wire:click="approve({{ $leave->id }})"
                                            wire:confirm="Setujui pengajuan {{ $leave->user?->name }} dan kurangi {{ $days }} hari kuota cuti?"
                                            class="rounded-md bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700">
                                            Setujui
                                        </button>
                                        <button type="button"
                                            wire:click="reject({{ $leave->id }})"
                                            wire:confirm="Tolak pengajuan cuti {{ $leave->user?->name }}?"
                                            class="rounded-md bg-red-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-red-700">
                                            Tolak
                                        </button>
                                    </div>
                                </div>
                            @elseif (auth()->user()->role !== 'admin' && $leave->status === 'pending')
                                <button type="button"
                                    wire:click="delete({{ $leave->id }})"
                                    wire:confirm="Batalkan pengajuan cuti ini?"
                                    class="rounded-md bg-red-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-red-700">
                                    Batalkan
                                </button>
                            @else
                                <span class="text-xs text-zinc-400">Selesai</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ auth()->user()->role === 'admin' ? 6 : 5 }}" class="px-4 py-8 text-center text-zinc-500">
                            Belum ada data pengajuan cuti.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>