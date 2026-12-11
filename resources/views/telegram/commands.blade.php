@extends('layouts.app')

@section('title', 'Command Telegram - MyDaily')

@push('styles')
    @vite(['resources/css/whatsapp.css', 'resources/css/telegram.css', 'resources/css/telegram-commands.css'])
@endpush

@section('content')
<section class="telegram-command-page">
    <div class="telegram-command-heading">
        <div>
            <p class="telegram-command-eyebrow">Pengaturan administrator</p>
            <h1>Command Telegram</h1>
            <p>Atur command yang tersedia di bot dan aksi yang dijalankan setiap command.</p>
        </div>
        <a class="telegram-command-back" href="{{ route('telegram.settings') }}"><i class="fa-brands fa-telegram" aria-hidden="true"></i> Pengaturan bot</a>
    </div>

    @unless ($tableReady)
        <div class="telegram-command-notice" role="alert">
            Jalankan migrasi berikut untuk mengaktifkan pengaturan command:
            <code>php artisan migrate --path=database/migrations/2026_12_10_000002_create_telegram_bot_commands_table.php</code>
        </div>
    @else
        @php
            $builtInCommands = $commands->where('is_custom', false);
            $customCommands = $commands->where('is_custom', true);
        @endphp

        <div class="telegram-command-summary" aria-label="Ringkasan command">
            <span><strong>{{ $builtInCommands->count() }}</strong> command bawaan</span>
            <span><strong>{{ $customCommands->count() }}</strong> command khusus</span>
        </div>

        @foreach ([['title' => 'Command bawaan', 'description' => 'Nama command bawaan tetap. Atur deskripsi, aksi, dan status aktifnya.', 'items' => $builtInCommands, 'kind' => 'Bawaan'], ['title' => 'Command khusus', 'description' => 'Command tambahan yang kamu buat sendiri.', 'items' => $customCommands, 'kind' => 'Khusus']] as $group)
            <section class="telegram-command-section">
                <div class="telegram-command-section-heading">
                    <div><h2>{{ $group['title'] }} <span>{{ $group['items']->count() }}</span></h2><p>{{ $group['description'] }}</p></div>
                </div>
                @if ($group['items']->isEmpty())
                    <p class="telegram-command-empty">Belum ada {{ strtolower($group['kind']) }}.</p>
                @else
                    <div class="telegram-command-list">
                        @foreach ($group['items'] as $command)
                            <form class="telegram-command-item" data-telegram-command-form method="post" action="{{ route('admin.telegram-commands.update', $command->id) }}">
                                @csrf
                                @method('put')
                                <div class="telegram-command-item-heading">
                                    <div class="telegram-command-item-title"><code>/{{ $command->command }}</code><span class="telegram-command-tag">{{ $group['kind'] }}</span></div>
                                    <label class="telegram-command-toggle"><input type="hidden" name="is_enabled" value="0"><input type="checkbox" name="is_enabled" value="1" @checked($command->is_enabled)><span>Aktif</span></label>
                                </div>
                                <div class="telegram-command-fields">
                                    @if ($command->is_custom)
                                        <label class="telegram-command-field"><span>Nama command</span><div class="telegram-command-name"><span>/</span><input name="command" value="{{ $command->command }}" maxlength="32" pattern="[a-z][a-z0-9_]*" required></div></label>
                                    @endif
                                    <label class="telegram-command-field"><span>Deskripsi menu</span><input name="description" value="{{ $command->description }}" maxlength="256" required></label>
                                    <label class="telegram-command-field telegram-command-field-action"><span>Aksi yang dijalankan</span>
                                        <select name="action_key" data-telegram-command-action required>
                                            @foreach ($actions as $key => $label)
                                                <option value="{{ $key }}" @selected($command->action_key === $key)>{{ $label }} ({{ $key }})</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="telegram-command-field telegram-command-reply" data-telegram-command-reply @if ($command->action_key !== 'custom_reply') hidden @endif>
                                        <span>Balasan khusus <small>Gunakan {args} untuk menyisipkan teks setelah command.</small></span>
                                        <textarea name="custom_reply" rows="3" maxlength="3500" placeholder="Contoh: Pesan diterima: {args}">{{ $command->custom_reply }}</textarea>
                                    </label>
                                </div>
                                <div class="telegram-command-item-actions">
                                    <button class="telegram-command-button" type="submit">Simpan perubahan</button>
                                    @if ($command->is_custom)
                                        <button class="telegram-command-button telegram-command-button-danger" type="submit" form="delete-command-{{ $command->id }}" onclick="return confirm('Hapus command /{{ $command->command }}?')">Hapus</button>
                                    @endif
                                </div>
                            </form>
                            @if ($command->is_custom)
                                <form id="delete-command-{{ $command->id }}" method="post" action="{{ route('admin.telegram-commands.destroy', $command->id) }}" hidden>@csrf @method('delete')</form>
                            @endif
                        @endforeach
                    </div>
                @endif
            </section>
        @endforeach

        <details class="telegram-command-create-section" @if ($errors->any() && old('command')) open @endif>
            <summary><span><strong>Tambah command khusus</strong><small>Tambahkan perintah baru ke menu bot Telegram.</small></span><i class="fa-solid fa-plus" aria-hidden="true"></i></summary>
            <form class="telegram-command-create" data-telegram-command-form method="post" action="{{ route('admin.telegram-commands.store') }}">
                @csrf
                <div class="telegram-command-fields">
                    <label class="telegram-command-field"><span>Nama command</span><div class="telegram-command-name"><span>/</span><input name="command" value="{{ old('command') }}" maxlength="32" pattern="[a-z][a-z0-9_]*" placeholder="contoh: sapaan" required></div><small>Huruf kecil, angka, dan garis bawah.</small></label>
                    <label class="telegram-command-field"><span>Deskripsi menu</span><input name="description" value="{{ old('description') }}" maxlength="256" placeholder="Keterangan singkat untuk command" required></label>
                    <label class="telegram-command-field telegram-command-field-action"><span>Aksi yang dijalankan</span><select name="action_key" data-telegram-command-action required>@foreach ($actions as $key => $label)<option value="{{ $key }}" @selected(old('action_key', 'help') === $key)>{{ $label }} ({{ $key }})</option>@endforeach</select></label>
                    <label class="telegram-command-field telegram-command-reply" data-telegram-command-reply @if (old('action_key', 'help') !== 'custom_reply') hidden @endif><span>Balasan khusus <small>Gunakan {args} untuk menyisipkan teks setelah command.</small></span><textarea name="custom_reply" rows="3" maxlength="3500" placeholder="Contoh: Hai! Pesanmu: {args}">{{ old('custom_reply') }}</textarea></label>
                </div>
                <button class="telegram-command-button" type="submit">Tambah command</button>
            </form>
        </details>
    @endunless
</section>
@endsection

@push('scripts')
<script>
(() => {
    const syncReplyField = select => {
        const form = select.closest('[data-telegram-command-form]');
        const field = form?.querySelector('[data-telegram-command-reply]');
        if (field) field.hidden = select.value !== 'custom_reply';
    };

    document.querySelectorAll('[data-telegram-command-action]').forEach(select => {
        syncReplyField(select);
        select.addEventListener('change', () => syncReplyField(select));
    });
})();
</script>
@endpush
