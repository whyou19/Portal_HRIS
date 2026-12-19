<x-layouts.app>
    @php
        $user = auth()->user();
        $isAdmin = $user->role === 'admin';

        $totalUsers = \App\Models\User::count();
        $totalEmployees = \App\Models\User::where('role', 'employee')->count();

        $pendingLeaves = $isAdmin
            ? \App\Models\LeaveRequest::where('status', 'pending')->count()
            : \App\Models\LeaveRequest::where('user_id', $user->id)->where('status', 'pending')->count();

        $activeTickets = $isAdmin
            ? \App\Models\Ticket::where('status', '!=', 'resolved')->count()
            : \App\Models\Ticket::where('user_id', $user->id)->where('status', '!=', 'resolved')->count();

        $totalAnnouncements = \App\Models\Announcement::count();

        $latestLeave = $isAdmin
            ? null
            : \App\Models\LeaveRequest::where('user_id', $user->id)->latest()->first();

        $announcements = \App\Models\Announcement::with('user')
            ->orderByDesc('is_pinned')
            ->latest()
            ->take(3)
            ->get();

        $departmentDistribution = $isAdmin
            ? \App\Models\Department::query()
                ->leftJoin('users', 'departments.id', '=', 'users.department_id')
                ->select('departments.id', 'departments.name', 'departments.code')
                ->selectRaw('COUNT(users.id) as users_count')
                ->groupBy('departments.id', 'departments.name', 'departments.code')
                ->orderByDesc('users_count')
                ->get()
            : collect();

        $maxDeptUsers = max((int) ($departmentDistribution->max('users_count') ?? 1), 1);
    @endphp

    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <!-- Header Sambutan -->
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-zinc-900 dark:text-white">
                    Selamat datang, {{ $user->name }}
                </h1>
                <p class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ $isAdmin ? 'Admin HR & IT' : 'Karyawan' }} &bull;
                    {{ $user->department?->name ?? 'Belum terhubung ke divisi' }}
                </p>
            </div>

            <span class="rounded-full px-3 py-1 text-xs font-medium {{ $isAdmin ? 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/60 dark:text-indigo-300' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300' }}">
                {{ $isAdmin ? 'Akses Administrator' : 'Akses Karyawan' }}
            </span>
        </div>

        <!-- 4 Kartu Ringkasan Metrik -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @if ($isAdmin)
                <a href="{{ route('employees.index') }}" wire:navigate
                    class="rounded-xl border border-zinc-200 bg-white p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Total Pengguna</p>
                    <p class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">{{ $totalUsers }}</p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $totalEmployees }} akun karyawan aktif</p>
                </a>
            @else
                <a href="{{ route('leaves.index') }}" wire:navigate
                    class="rounded-xl border border-zinc-200 bg-white p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Sisa Kuota Cuti</p>
                    <p class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">{{ $user->leave_quota }} <span class="text-base font-normal text-zinc-500">hr</span></p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Jatah cuti tahunan aktif</p>
                </a>
            @endif

            <a href="{{ route('leaves.index') }}" wire:navigate
                class="rounded-xl border border-zinc-200 bg-white p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                    {{ $isAdmin ? 'Cuti Menunggu' : 'Cuti Pending Saya' }}
                </p>
                <p class="mt-2 text-3xl font-bold text-amber-600 dark:text-amber-400">{{ $pendingLeaves }}</p>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Menunggu persetujuan Admin</p>
            </a>

            <a href="{{ route('tickets.index') }}" wire:navigate
                class="rounded-xl border border-zinc-200 bg-white p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                    {{ $isAdmin ? 'Tiket IT Aktif' : 'Tiket Aktif Saya' }}
                </p>
                <p class="mt-2 text-3xl font-bold text-sky-600 dark:text-sky-400">{{ $activeTickets }}</p>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Status Open / In Progress</p>
            </a>

            @if ($isAdmin)
                <a href="{{ route('leaves.index') }}" wire:navigate
                    class="rounded-xl border border-zinc-200 bg-white p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Kuota Cuti Saya</p>
                    <p class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">{{ $user->leave_quota }} <span class="text-base font-normal text-zinc-500">hr</span></p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Sisa kuota pribadi</p>
                </a>
            @else
                <a href="{{ route('announcements.index') }}" wire:navigate
                    class="rounded-xl border border-zinc-200 bg-white p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                    <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Pengumuman</p>
                    <p class="mt-2 text-3xl font-bold text-zinc-900 dark:text-white">{{ $totalAnnouncements }}</p>
                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Total informasi terbit</p>
                </a>
            @endif
        </div>

        <!-- Area Bawah: Pengumuman & Panel Pendamping -->
        <div class="grid gap-6 lg:grid-cols-3">
            <!-- 3 Pengumuman Tersemat / Terbaru -->
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 lg:col-span-2">
                <div class="mb-4 flex items-center justify-between gap-2">
                    <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Pengumuman Terbaru &amp; Tersemat</h2>
                    <a href="{{ route('announcements.index') }}" wire:navigate
                        class="text-xs font-medium text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white">
                        Lihat semua &rarr;
                    </a>
                </div>

                <div class="space-y-3">
                    @forelse ($announcements as $item)
                        <div class="rounded-lg border p-4 {{ $item->is_pinned ? 'border-amber-300 bg-amber-50/40 dark:border-amber-700/60 dark:bg-amber-950/20' : 'border-zinc-200 bg-zinc-50/60 dark:border-zinc-700 dark:bg-zinc-800/40' }}">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $item->title }}</h3>
                                @if ($item->is_pinned)
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-900/60 dark:text-amber-300">
                                        Disematkan
                                    </span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs leading-relaxed text-zinc-600 dark:text-zinc-300">
                                {{ \Illuminate\Support\Str::limit($item->content, 160) }}
                            </p>
                            <p class="mt-2 text-[11px] text-zinc-400">
                                Oleh {{ $item->user?->name ?? 'Admin' }} &bull; {{ $item->created_at->diffForHumans() }}
                            </p>
                        </div>
                    @empty
                        <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                            Belum ada pengumuman yang dipublikasikan.
                        </div>
                    @endforelse
                </div>
            </div>

            <!-- Kolom Kanan: Distribusi Divisi (Admin) atau Status Terakhir & Aksi Cepat (Karyawan) -->
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                @if ($isAdmin)
                    <div class="mb-4 flex items-center justify-between gap-2">
                        <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Distribusi Divisi</h2>
                        <a href="{{ route('departments.index') }}" wire:navigate
                            class="text-xs font-medium text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white">
                            Kelola &rarr;
                        </a>
                    </div>

                    <div class="space-y-4">
                        @forelse ($departmentDistribution as $dept)
                            @php
                                $count = (int) $dept->users_count;
                                $width = $count > 0 ? round(($count / $maxDeptUsers) * 100) : 0;
                            @endphp
                            <div>
                                <div class="mb-1 flex items-center justify-between text-xs">
                                    <span class="font-medium text-zinc-700 dark:text-zinc-300">
                                        <span class="font-mono text-zinc-500 dark:text-zinc-400">{{ $dept->code }}</span> &ndash; {{ $dept->name }}
                                    </span>
                                    <span class="font-semibold text-zinc-900 dark:text-white">{{ $count }} orang</span>
                                </div>
                                <div class="h-2 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800">
                                    <div class="h-full rounded-full bg-zinc-900 dark:bg-zinc-100" style="width: {{ $width }}%"></div>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">Belum ada data departemen.</p>
                        @endforelse
                    </div>
                @else
                    <h2 class="mb-4 text-base font-semibold text-zinc-900 dark:text-white">Status Cuti Terakhir</h2>

                    @if ($latestLeave)
                        <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $latestLeave->type }}</span>
                                @if ($latestLeave->status === 'approved')
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-medium text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-300">Disetujui</span>
                                @elseif ($latestLeave->status === 'rejected')
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-medium text-red-800 dark:bg-red-900/60 dark:text-red-300">Ditolak</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:bg-amber-900/60 dark:text-amber-300">Menunggu</span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-300">
                                {{ $latestLeave->start_date->format('d M Y') }} &ndash; {{ $latestLeave->end_date->format('d M Y') }}
                            </p>
                            @if ($latestLeave->admin_note)
                                <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">Catatan: {{ $latestLeave->admin_note }}</p>
                            @endif
                        </div>
                    @else
                        <p class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                            Anda belum pernah mengajukan cuti.
                        </p>
                    @endif

                    <div class="mt-5 space-y-2">
                        <p class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Aksi Cepat</p>
                        <a href="{{ route('leaves.index') }}" wire:navigate
                            class="block w-full rounded-lg bg-zinc-900 px-4 py-2 text-center text-xs font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900 dark:hover:bg-zinc-200">
                            Ajukan Cuti Baru
                        </a>
                        <a href="{{ route('tickets.index') }}" wire:navigate
                            class="block w-full rounded-lg border border-zinc-300 px-4 py-2 text-center text-xs font-medium text-zinc-800 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
                            Laporkan Kendala IT
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-layouts.app>