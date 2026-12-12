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
            @if ($workerConfigured)
                <div class="telegram-test-notification">
                    <button class="whatsapp-button" type="button" data-telegram-test-button data-context-url="{{ route('telegram.test-notification') }}">
                        <i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Kirim tes notifikasi
                    </button>
                    <p role="status" aria-live="polite" data-telegram-test-status></p>
                </div>
            @else
                <small>Notifikasi uji memerlukan Cloudflare Worker yang sudah dikonfigurasi.</small>
            @endif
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
            <li><code>/todo [YYYY-MM-DD]</code> — lihat to-do pada tanggal tertentu atau hari ini.</li>
            <li><code>/todo_add &lt;judul&gt;</code> dan <code>/todo_add_date YYYY-MM-DD &lt;judul&gt;</code> — tambah to-do.</li>
            <li><code>/todo_done &lt;id&gt;</code> dan <code>/todo_undo &lt;id&gt;</code> — ubah status selesai.</li>
            <li><code>/todo_edit &lt;id&gt; [satu|semua] &lt;judul&gt;</code> — edit satu jadwal atau seluruh rangkaian berulang.</li>
            <li><code>/todo_repeat &lt;id&gt; &lt;none|daily|weekly|monthly|yearly|days:senin,rabu&gt;</code> — atur pengulangan.</li>
            <li><code>/todo_delete &lt;id&gt; [satu|semua] KONFIRMASI</code> — hapus jadwal atau seluruh rangkaian.</li>
            <li><code>/tasks</code> — lihat task aktif; <code>/task_add &lt;judul&gt;</code> — tambah dengan tenggat hari ini.</li>
            <li><code>/task_add_date YYYY-MM-DD &lt;judul&gt;</code> atau <code>/task_add_no_deadline &lt;judul&gt;</code> — tambah task dengan atau tanpa tenggat.</li>
            <li><code>/task_edit &lt;id&gt; &lt;judul&gt;</code>, <code>/task_deadline &lt;id&gt; YYYY-MM-DD|hapus</code> — ubah task atau tenggat.</li>
            <li><code>/task_repeat &lt;id&gt; &lt;none|daily|weekly|monthly|yearly&gt;</code> — atur pengulangan task.</li>
            <li><code>/task_done &lt;id&gt;</code>, <code>/task_undo &lt;id&gt;</code>, <code>/task_delete &lt;id&gt; KONFIRMASI</code>.</li>
            <li><code>/money_summary [YYYY-MM]</code> dan <code>/money_history [YYYY-MM]</code> — ringkasan dan riwayat keuangan.</li>
            <li><code>/money_add</code> — pilih jenis dan metode transaksi dari tombol, lalu isi jumlah, kategori, dan opsional kirim foto bukti pembayaran. Format lengkap tetap bisa diketik langsung.</li>
            <li><code>/money_delete &lt;id&gt; KONFIRMASI</code> dan <code>/money_limit cash|online &lt;jumlah&gt;</code>.</li>
            <li><code>/upload</code> - simpan foto, video, atau dokumen yang dikirim ke File Manager (maks. 20 MB).</li>
            <li><code>/help</code> — tampilkan bantuan bot.</li>
        </ul>
        <p>Gunakan chat pribadi dengan bot. Penghapusan memerlukan kata <code>KONFIRMASI</code>. Perintah task lama tetap tersedia.</p>
    </article>
</section>
@endsection

@push('scripts')
    @vite('resources/js/telegram-test-notification.js')
@endpush
