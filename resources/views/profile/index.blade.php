@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-2xl space-y-6">

    {{-- Kartu Info Akun Toko --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200/80 bg-white dark:border-white/8 dark:bg-[#11151f]">
        <div class="flex items-center justify-between border-b border-zinc-200/80 px-6 py-5 dark:border-white/8">
            <div class="flex items-center gap-3.5">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-zinc-900 text-base font-medium text-white dark:bg-zinc-200 dark:text-zinc-900">
                    {{ strtoupper(substr($user->username ?? 'T', 0, 1)) }}
                </div>
                <div>
                    <h1 class="text-base font-semibold leading-tight text-zinc-900 dark:text-zinc-100">Profil akun toko</h1>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">Informasi identitas cabang terdaftar</p>
                </div>
            </div>
            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-[#0F6E56] dark:text-emerald-400">
                <span class="h-1.5 w-1.5 rounded-full bg-[#0F6E56] dark:bg-emerald-400"></span>
                Aktif
            </span>
        </div>

        <div class="grid grid-cols-1 gap-4 p-6 text-sm sm:grid-cols-2">
            <div>
                <div class="mb-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    Nama toko
                </div>
                <div class="rounded-lg border border-zinc-200/80 bg-zinc-50 px-3 py-2 font-medium text-zinc-900 dark:border-white/8 dark:bg-white/4 dark:text-zinc-100">
                    {{ $user->store_call ?? $user->nama_toko ?? '-' }}
                </div>
            </div>

            <div>
                <div class="mb-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    Username login
                </div>
                <div class="rounded-lg border border-zinc-200/80 bg-zinc-50 px-3 py-2 font-mono text-sm font-medium text-zinc-900 dark:border-white/8 dark:bg-white/4 dark:text-zinc-100">
                    {{ $user->username ?? '-' }}
                </div>
            </div>

            <div class="sm:col-span-2">
                <div class="mb-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    Kode toko
                </div>
                <div class="rounded-lg border border-zinc-200/80 bg-zinc-50 px-3 py-2 font-mono text-sm font-medium text-zinc-900 dark:border-white/8 dark:bg-white/4 dark:text-zinc-100">
                    {{ $user->kode_toko ?? '-' }}
                    @if(! empty($user->kode_toko_str))
                        <span class="ml-1.5 font-sans text-xs font-normal text-zinc-500 dark:text-zinc-400">({{ $user->kode_toko_str }})</span>
                    @endif
                </div>
            </div>

            <div class="sm:col-span-2">
                <div class="mb-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    Alamat toko
                </div>
                <div class="rounded-lg border border-zinc-200/80 bg-zinc-50 px-3 py-2 text-zinc-800 dark:border-white/8 dark:bg-white/4 dark:text-zinc-200">
                    {{ $user->alamat_toko ?? '-' }}
                </div>
            </div>
        </div>
    </div>

</div>
@endsection
