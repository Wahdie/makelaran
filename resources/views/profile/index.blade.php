@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">

    <!-- Card Info User & Toko (Read-Only) -->
    <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
        <div class="p-6 border-b border-gray-200 flex items-center justify-between">
            <div class="flex items-center space-x-3.5">
                <div class="w-12 h-12 rounded-full bg-[#0F6E56] text-white flex items-center justify-center font-semibold text-lg shadow-xs">
                    {{ strtoupper(substr($user->username ?? 'T', 0, 1)) }}
                </div>
                <div>
                    <h3 class="font-semibold text-base text-gray-800 leading-tight">Profil Akun Toko</h3>
                </div>
            </div>
            <span class="text-xs font-medium bg-[#E1F5EE] text-[#085041] border border-[#5DCAA5] rounded-full px-3 py-1">
                Aktif
            </span>
        </div>

        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <label class="block text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">
                    Nama Toko
                </label>
                <div class="text-sm text-gray-900 bg-gray-50 border border-gray-200 rounded px-3 py-2 font-medium">
                    {{ $user->store_call ?? $user->nama_toko ?? '-' }}
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">
                    Username Login
                </label>
                <div class="text-sm text-gray-900 bg-gray-50 border border-gray-200 rounded px-3 py-2 font-medium">
                    {{ $user->username ?? '-' }}
                </div>
            </div>

            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">
                    Kode Toko / Badge
                </label>
                <div class="text-sm text-gray-900 bg-gray-50 border border-gray-200 rounded px-3 py-2 font-medium">
                    {{ $user->kode_toko ?? '-' }} (Kode String: {{ $user->kode_toko_str ?? '-' }})
                </div>
            </div>

            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-gray-500 uppercase tracking-wide mb-1">
                    Alamat Toko
                </label>
                <div class="text-sm text-gray-900 bg-gray-50 border border-gray-200 rounded px-3 py-2">
                    {{ $user->alamat_toko ?? '-' }}
                </div>
            </div>
        </div>
    </div>

</div>
@endsection
