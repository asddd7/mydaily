@extends('layouts.app')

@section('title', 'WhatsApp Bot - MyDaily')

@push('styles')
    @vite('resources/css/whatsapp.css')
@endpush

@section('content')
<section class="whatsapp-settings-page">
    <div class="whatsapp-heading">
        <span class="whatsapp-heading-icon" aria-hidden="true"><i class="fa-brands fa-whatsapp"></i></span>
        <div>
            <p class="whatsapp-eyebrow">Integrasi pesan</p>
            <h1>WhatsApp Bot</h1>
            <p>Tautkan akun WhatsApp (Meta Cloud API &amp; Baileys) untuk mengelola task, to-do, dan keuangan melalui chat pribadi.</p>
        </div>
    </div>

    @unless ($botConfigured)
        <div class="whatsapp-setup-notice" role="status">
            Integrasi belum dikonfigurasi. Administrator perlu mengisi pengaturan WhatsApp di environment server
            dan mendaftarkan webhook sebelum akun dapat ditautkan.
        </div>
    @endunless

    @php
        $metaLinked = filled($account?->phone_number);
        $baileysLinked = filled($account?->baileys_id);
        $anyLinked = $metaLinked || $baileysLinked;
        $bothLinked = $metaLinked && $baileysLinked;
    @endphp

    <article class="whatsapp-card">
        @if ($anyLinked)
            <div class="whatsapp-connection-status">
                <span class="whatsapp-status-dot" aria-hidden="true"></span>
                <div>
                    <strong>Status koneksi</strong>
                    <p>Meta Cloud API: {{ $metaLinked ? '+'.$account->phone_number : 'Belum terhubung' }}</p>
                    <p>Baileys (Pairing): {{ $baileysLinked ? $account->baileys_id : 'Belum terhubung' }}</p>
                </div>
            </div>
        @endif

        @unless ($bothLinked)
            <h2>{{ $anyLinked ? 'Tambahkan koneksi kedua' : 'Hubungkan akun' }}</h2>
            <p>Buat kode sekali pakai, lalu kirim ke bot WhatsApp ({{ !$metaLinked && !$baileysLinked ? 'Meta Cloud API atau Baileys' : (!$metaLinked ? 'Meta Cloud API' : 'Baileys') }})
                dengan format <code>tautkan 12345678</code>. Kode berlaku selama 10 menit.</p>

            @if (session('link_code'))
                <div class="whatsapp-link-code" role="status">
                    <span>Kode tautan Anda</span>
                    <strong>{{ session('link_code') }}</strong>
                    <small>Jangan bagikan kode ini kepada orang lain.</small>
                </div>
            @endif

            <form method="post" action="{{ route('whatsapp.link-code') }}">
                @csrf
                <button class="whatsapp-button" type="submit" @disabled(!$botConfigured)>
                    Buat kode tautan
                </button>
            </form>
            @unless ($botConfigured)
                <p class="whatsapp-config-hint" role="status">
                    Tombol aktif setelah konfigurasi WhatsApp di server dilengkapi.
                </p>
            @endunless
        @endunless

        @if ($anyLinked)
            <form method="post" action="{{ route('whatsapp.unlink') }}" style="margin-top: 12px;"
                onsubmit="return confirm('Putuskan semua tautan WhatsApp (Meta & Baileys) dari akun ini?')">
                @csrf
                @method('delete')
                <button class="whatsapp-button whatsapp-button-danger" type="submit">Putuskan tautan</button>
            </form>
        @endif
    </article>

    <article class="whatsapp-card whatsapp-commands">
        <h2>Perintah yang tersedia</h2>
        <ul>
            <li><code>daftar</code> — lihat to-do hari ini dan task aktif.</li>
            <li><code>todo tambah &lt;judul&gt;</code>, <code>todo ubah &lt;id&gt; &lt;judul&gt;</code>, <code>todo selesai &lt;id&gt;</code>.</li>
            <li><code>todo hapus &lt;id&gt; konfirmasi</code>.</li>
            <li><code>task tambah [YYYY-MM-DD] &lt;judul&gt;</code> — tenggat default hari ini.</li>
            <li><code>task ubah &lt;id&gt; &lt;judul&gt;</code>.</li>
            <li><code>task selesai &lt;id&gt;</code>.</li>
            <li><code>task hapus &lt;id&gt; konfirmasi</code> — juga menghapus subtugas.</li>
            <li><code>money ringkasan [YYYY-MM]</code> &amp; <code>money riwayat [YYYY-MM]</code>.</li>
            <li><code>money tambah &lt;income|expense&gt; &lt;cash|online&gt; &lt;nominal&gt; &lt;kategori&gt; | &lt;catatan&gt;</code>.</li>
            <li><code>money hapus &lt;id&gt; konfirmasi</code>.</li>
            <li><code>bantuan</code> — tampilkan bantuan bot.</li>
        </ul>
        <p>Penghapusan memerlukan kata <code>konfirmasi</code>. Bot hanya menerima pesan teks masuk.</p>
    </article>
</section>
@endsection