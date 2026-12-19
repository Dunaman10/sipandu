@extends('layouts.app')

@section('title', 'Profil Saya')

@section('content')
<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h2 class="text-title-md2 font-bold text-gray-800 dark:text-white/90">
            Profil Saya
        </h2>
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Perbarui nama lengkap dan foto profil akun Anda.
        </p>
    </div>

    <nav>
        <ol class="flex items-center gap-2 text-sm">
            <li><a class="font-medium text-gray-500 hover:text-brand-500 dark:text-gray-400" href="{{ route('dashboard') }}">Beranda</a></li>
            <li class="text-gray-400">/</li>
            <li class="font-medium text-brand-500">Profil Saya</li>
        </ol>
    </nav>
</div>

<div class="max-w-2xl rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3">
    <div class="border-b border-gray-100 px-6 py-4 dark:border-gray-800">
        <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Pengaturan Profil</h3>
    </div>

    <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data" class="space-y-6 p-6">
        @csrf
        @method('PUT')

        @if(session('success'))
        <div class="rounded-lg border border-success-200 bg-success-50 p-3.5 text-sm text-success-700 dark:border-success-500/30 dark:bg-success-500/10 dark:text-success-400">
            {{ session('success') }}
        </div>
        @endif

        @if($errors->any())
        <div class="rounded-lg border border-error-200 bg-error-50 p-3.5 text-sm text-error-700 dark:border-error-500/30 dark:bg-error-500/10 dark:text-error-400">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        @endif

        <div class="flex items-center gap-5">
            <img
                src="{{ $user->avatar_url }}"
                alt="Foto Profil"
                class="h-20 w-20 rounded-full object-cover border border-gray-200 dark:border-gray-700"
            />
            <div>
                <p class="text-sm font-semibold text-gray-800 dark:text-white/90">{{ $user->name }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $user->role_label }} &bull; @{{ $user->username }}</p>
            </div>
        </div>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                Nama Lengkap <span class="text-error-500">*</span>
            </label>
            <input
                type="text"
                name="name"
                value="{{ old('name', $user->name) }}"
                required
                minlength="3"
                maxlength="150"
                class="shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 dark:bg-gray-900 h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:text-white/90"
            />
            <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Minimal 3 karakter, maksimal 150 karakter.</p>
        </div>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-400">
                Foto Profil
            </label>
            <input
                type="file"
                name="avatar"
                accept=".jpg,.jpeg,.png,.webp"
                class="block w-full text-sm text-gray-700 file:mr-4 file:rounded-lg file:border-0 file:bg-brand-50 file:px-4 file:py-2 file:text-sm file:font-medium file:text-brand-600 hover:file:bg-brand-100 dark:text-gray-300 dark:file:bg-brand-500/15 dark:file:text-brand-400"
            />
            <p class="mt-1.5 text-xs text-gray-500 dark:text-gray-400">Opsional. Format JPG, JPEG, PNG, atau WEBP maksimal 2 MB. Jika tidak diunggah, sistem menggunakan foto default.</p>
        </div>

        <div class="flex justify-end">
            <button
                type="submit"
                class="rounded-lg bg-brand-500 px-5 py-2.5 text-sm font-medium text-white hover:bg-brand-600 transition cursor-pointer"
            >
                Simpan Perubahan
            </button>
        </div>
    </form>
</div>
@endsection
