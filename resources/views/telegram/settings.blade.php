@extends('layouts.app')

@section('title', 'Telegram Bot - MyDaily')

@push('styles')
    @vite(['resources/css/whatsapp.css', 'resources/css/telegram.css'])
@endpush

@section('content')
<section class="whatsapp-settings-page telegram-settings-page">
    <div class="whatsapp-heading">
        <span class="whatsapp-heading-icon" aria-hidden="true"><i class="fa-brands fa-telegram"></i></span>
        <div>
            <p class="whatsapp-eyebrow">Integrasi pesan</p>
            <h1>Telegram Bot</h1>
            <p>Tautkan akun Telegram untuk mengelola task dan to-do lewat chat pribadi.</p>
        </div>
    </div>

    @unless ($botConfigured)
        <div class="whatsapp-setup-notice" role="status">
            Integrasi belum dikonfigurasi. Administrator perlu mengisi <code>TELEGRAM_BOT_TOKEN</code>
            dan <code>TELEGRAM_WEBHOOK_SECRET</code> di environment server.
        </div>
    @endunless

    <article class="whatsapp-card">
        @if ($account?->chat_id)
            <div class="whatsapp-connection-status">
                <span class="whatsapp-status-dot" aria-hidden="true"></span>
                <div>
                    <strong>Akun Telegram terhubung</strong>
                    <p>{{ $account->telegram_username ? '@'.$account->telegram_username : 'Chat ID '.$account->chat_id }}</p>
                </div>
            </div>
            <form method="post" action="{{ route('telegram.unlink') }}" onsubmit="return confirm('Putuskan Telegram dari akun ini?')">
                @csrf
                @method('delete')
                <button class="whatsapp-button whatsapp-button-danger" type="submit">Putuskan tautan</button>
            </form>
        @else
            <h2>Hubungkan akun</h2>
            <p>Buat kode sekali pakai, lalu kirim ke bot dengan format <code>/start 12345678</code>.
                Kode berlaku selama 10 menit.</p>

            @if (session('link_code'))
                <div class="whatsapp-link-code" role="status">
                    <span>Kode tautan Anda</span>
                    <strong>{{ session('link_code') }}</strong>
                    @if ($botUsername !== '')
                        <a class="whatsapp-button" href="https://t.me/{{ $botUsername }}?start={{ session('link_code') }}">Buka bot dan tautkan</a>
                    @endif
                    <small>Jangan bagikan kode ini kepada orang lain.</small>
                </div>
            @endif

            @if ($botConfigured)
                <form method="post" action="{{ route('telegram.link-code') }}">
                    @csrf
                    <button class="whatsapp-button" type="submit">Buat kode tautan</button>
                </form>
            @endif
        @endif
    </article>

    <article class="whatsapp-card telegram-webhook-card">
        <h2>Webhook</h2>
        <p>Alamat webhook untuk bot ini:</p>
        <code class="telegram-webhook-url">{{ $webhookUrl }}</code>
        @if (request()->attributes->get('currentUser')->role === 'admin' && $botConfigured)
            @if ($workerConfigured)
                <small>Worker Cloudflare meneruskan update ke Laravel. Jalankan perintah ini dari terminal komputer lokal. Pastikan secret webhook di lokal, hosting, dan Worker sama:</small>
            @else
                <form method="post" action="{{ route('telegram.register-webhook') }}">
                    @csrf
                    <button class="whatsapp-button" type="submit">Daftarkan webhook ke Telegram</button>
                </form>
                <small>Jika server gagal menghubungi Telegram, jalankan perintah ini dari terminal komputer lokal dengan token dan secret Telegram di file <code>.env</code> lokal:</small>
            @endif
            <code class="telegram-webhook-url">php artisan telegram:webhook-register "{{ $webhookUrl }}"</code>
        @else
            <small>Administrator dapat mendaftarkan webhook setelah token bot dikonfigurasi.</small>
        @endif
    </article>

    <article class="whatsapp-card whatsapp-commands">
        <h2>Perintah yang tersedia</h2>
        <ul>
            <li><code>DAFTAR</code> — lihat to-do hari ini dan task aktif.</li>
            <li><code>TODO TAMBAH &lt;judul&gt;</code>, <code>TODO UBAH &lt;id&gt; &lt;judul&gt;</code>, <code>TODO SELESAI &lt;id&gt;</code>.</li>
            <li><code>TODO HAPUS &lt;id&gt; KONFIRMASI</code>.</li>
            <li><code>TASK TAMBAH &lt;judul&gt;</code> — tenggat otomatis hari ini.</li>
            <li><code>TASK UBAH &lt;id&gt; &lt;judul&gt;</code>, <code>TASK SELESAI &lt;id&gt;</code>.</li>
            <li><code>TASK HAPUS &lt;id&gt; KONFIRMASI</code> — juga menghapus subtugas.</li>
            <li><code>BANTUAN</code> — tampilkan bantuan bot.</li>
        </ul>
        <p>Gunakan chat pribadi dengan bot. Penghapusan memerlukan kata <code>KONFIRMASI</code>.</p>
    </article>
</section>
@endsection
