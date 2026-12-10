@extends('layouts.app')

@section('title', 'Command Telegram - MyDaily')

@push('styles')
    @vite(['resources/css/whatsapp.css', 'resources/css/telegram.css', 'resources/css/telegram-commands.css'])
@endpush

@section('content')
<section class="telegram-command-page">
    <header class="telegram-command-heading">
        <div>
            <p class="telegram-command-eyebrow">Pengaturan administrator</p>
            <h1>Command Telegram</h1>
            <p>Atur command yang tersedia di bot dan aksi yang dijalankan setiap command.</p>
        </div>
        <a class="telegram-command-back" href="{{ route('telegram.settings') }}"><i class="fa-brands fa-telegram" aria-hidden="true"></i> Pengaturan bot</a>
    </header>

    @unless ($tableReady)
        <div class="telegram-command-notice" role="alert">
            Jalankan migrasi berikut untuk mengaktifkan pengaturan command:
            <code>php artisan migrate --path=database/migrations/2026_12_10_000002_create_telegram_bot_commands_table.php</code>
        </div>
    @else
        <article class="telegram-command-card">
            <div class="telegram-command-section-heading">
                <div><h2>Command tersedia</h2><p>Command bawaan dapat diatur, tetapi nama command-nya tetap.</p></div>
            </div>
            <div class="telegram-command-list">
                @forelse ($commands as $command)
                    <form class="telegram-command-item" method="post" action="{{ route('admin.telegram-commands.update', $command->id) }}">
                        @csrf
                        @method('put')
                        <div class="telegram-command-item-title">
                            <code>/{{ $command->command }}</code>
                            <span class="telegram-command-tag">{{ $command->is_custom ? 'Khusus' : 'Bawaan' }}</span>
                        </div>
                        @if ($command->is_custom)
                            <label class="telegram-command-field"><span>Nama command</span><div class="telegram-command-name"><span>/</span><input name="command" value="{{ $command->command }}" maxlength="32" pattern="[a-z][a-z0-9_]*" required></div></label>
                        @endif
                        <label class="telegram-command-field"><span>Deskripsi di menu bot</span><input name="description" value="{{ $command->description }}" maxlength="256" required></label>
                        <label class="telegram-command-field"><span>Aksi saat command dikirim</span>
                            <select name="action_key" required>
                                @foreach ($actions as $key => $label)
                                    <option value="{{ $key }}" @selected($command->action_key === $key)>{{ $label }} ({{ $key }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="telegram-command-field"><span>Balasan khusus <small>(gunakan {args} untuk menyisipkan teks setelah command)</small></span><textarea name="custom_reply" rows="3" maxlength="3500" placeholder="Contoh: Pesan diterima: {args}">{{ $command->custom_reply }}</textarea></label>
                        <div class="telegram-command-item-actions">
                            <label class="telegram-command-toggle"><input type="hidden" name="is_enabled" value="0"><input type="checkbox" name="is_enabled" value="1" @checked($command->is_enabled)> <span>Aktif</span></label>
                            <button class="telegram-command-button" type="submit">Simpan</button>
                            @if ($command->is_custom)
                                <button class="telegram-command-button telegram-command-button-danger" type="submit" form="delete-command-{{ $command->id }}" onclick="return confirm('Hapus command /{{ $command->command }}?')">Hapus</button>
                            @endif
                        </div>
                    </form>
                    @if ($command->is_custom)
                        <form id="delete-command-{{ $command->id }}" method="post" action="{{ route('admin.telegram-commands.destroy', $command->id) }}" hidden>@csrf @method('delete')</form>
                    @endif
                @empty
                    <p>Belum ada command yang dikonfigurasi.</p>
                @endforelse
            </div>
        </article>

        <article class="telegram-command-card">
            <div class="telegram-command-section-heading"><div><h2>Tambah command khusus</h2><p>Command baru menjalankan salah satu aksi MyDaily yang tersedia atau mengirim balasan khusus.</p></div></div>
            <form class="telegram-command-create" method="post" action="{{ route('admin.telegram-commands.store') }}">
                @csrf
                <label class="telegram-command-field"><span>Nama command (tanpa /)</span><input name="command" value="{{ old('command') }}" maxlength="32" pattern="[a-z][a-z0-9_]*" placeholder="contoh: sapaan" required><small>Gunakan huruf kecil, angka, dan garis bawah.</small></label>
                <label class="telegram-command-field"><span>Deskripsi menu bot</span><input name="description" value="{{ old('description') }}" maxlength="256" placeholder="Keterangan singkat untuk command" required></label>
                <label class="telegram-command-field"><span>Aksi</span><select name="action_key" required>@foreach ($actions as $key => $label)<option value="{{ $key }}" @selected(old('action_key') === $key)>{{ $label }} ({{ $key }})</option>@endforeach</select></label>
                <label class="telegram-command-field"><span>Balasan khusus <small>(gunakan {args} untuk menyisipkan teks setelah command)</small></span><textarea name="custom_reply" rows="3" maxlength="3500" placeholder="Contoh: Hai! Pesanmu: {args}">{{ old('custom_reply') }}</textarea></label>
                <button class="telegram-command-button" type="submit">Tambah command</button>
            </form>
        </article>
    @endunless
</section>
@endsection
