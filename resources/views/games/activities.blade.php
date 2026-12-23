@extends('layouts.app')

@section('title', 'Kelola Misi & Event Lokal - MyDaily')

@push('styles')
    @vite('resources/css/games.css')
@endpush

@section('content')
<div class="games-page">
    <section class="card games-heading" style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;">
        <div>
            <p class="games-eyebrow">Database checklist pribadi</p>
            <h1>Kelola Misi &amp; Event</h1>
            <p>Tambah, edit, ceklis, atau hapus target misi dan event lokal tanpa memenuhi timeline berita game.</p>
        </div>
        <a
            href="{{ route('games.index', $selectedGameKey ? ['game' => $selectedGameKey] : []) }}"
            class="games-local-submit"
            style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;background:transparent;color:inherit;border:1px solid currentColor;opacity:.85;"
        >
            &larr; Kembali ke Game
        </a>
    </section>

    <section class="card games-local-manager" id="game-local-form">
        <div class="games-local-manager-heading">
            <div>
                <p class="games-eyebrow">Tambah baru</p>
                <h2>Form misi &amp; event</h2>
                <p>Data yang disimpan akan otomatis muncul di checklist pada halaman Game.</p>
            </div>
        </div>

        @if (session('status'))
            <p class="games-local-feedback" role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <p class="games-local-error" role="alert">Periksa kembali isian form di bawah ini.</p>
        @endif

        <form action="{{ route('games.activities.store') }}" method="POST" class="games-local-form" style="margin-top:14px;">
            @csrf
            <label>
                Game
                <select name="game_key" required>
                    @foreach ($allGames as $option)
                        <option value="{{ $option['key'] }}" @selected(old('game_key', $selectedGameKey ?? $allGames[0]['key']) === $option['key'])>
                            {{ $option['name'] }}
                        </option>
                    @endforeach
                </select>
                @error('game_key') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <label>
                Jenis
                <select name="type" required>
                    <option value="event" @selected(old('type', 'event') === 'event')>Event</option>
                    <option value="mission" @selected(old('type') === 'mission')>Misi</option>
                </select>
                @error('type') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <label class="games-local-form-wide">
                Nama misi/event
                <input type="text" name="title" value="{{ old('title') }}" maxlength="255" required placeholder="Contoh: Selesaikan stage event 6 kali">
                @error('title') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <label class="games-local-form-wide">
                Catatan <span>(opsional)</span>
                <textarea name="description" rows="2" maxlength="2000" placeholder="Catatan atau target tambahan">{{ old('description') }}</textarea>
                @error('description') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <label>
                Tenggat <span>(opsional)</span>
                <input type="datetime-local" name="due_at" value="{{ old('due_at') }}">
                @error('due_at') <span class="games-local-error">{{ $message }}</span> @enderror
            </label>
            <button type="submit" class="games-local-submit">Simpan ke database</button>
        </form>
    </section>

    <section class="card games-local-manager">
        <div class="games-local-list-heading" style="flex-wrap:wrap;gap:12px;">
            <div>
                <h3>Daftar misi &amp; event lokal</h3>
                <p>
                    @if ($selectedGameKey && isset($gameOptions[$selectedGameKey]))
                        Menampilkan data untuk {{ $gameOptions[$selectedGameKey] }}.
                    @else
                        Menampilkan semua game yang tersimpan di akunmu.
                    @endif
                </p>
            </div>
            <span>{{ $activities->count() }}</span>
        </div>

        <nav aria-label="Filter game" style="display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 18px;">
            <a
                href="{{ route('games.activities.index') }}"
                class="games-source-badge"
                style="text-decoration:none;{{ !$selectedGameKey ? 'outline:2px solid currentColor;font-weight:700;' : 'opacity:.8;' }}"
            >
                Semua ({{ $counts->sum('total') }})
            </a>
            @foreach ($allGames as $option)
                @php
                    $gameCount = (int) ($counts->get($option['key'])->total ?? 0);
                    $isActive = $selectedGameKey === $option['key'];
                @endphp
                <a
                    href="{{ route('games.activities.index', ['game' => $option['key']]) }}"
                    class="games-source-badge"
                    style="text-decoration:none;{{ $isActive ? 'outline:2px solid '.$option['accent'].';color:'.$option['accent'].';font-weight:700;' : 'opacity:.8;' }}"
                >
                    {{ $option['short_name'] }} ({{ $gameCount }})
                </a>
            @endforeach
        </nav>

        @if ($activities->isNotEmpty())
            <div class="games-local-items">
                @foreach ($activities as $localItem)
                    @php
                        $dueInput = $localItem->due_at
                            ? \Illuminate\Support\Carbon::parse($localItem->due_at)->format('Y-m-d\TH:i')
                            : '';
                    @endphp
                    <article class="games-local-item {{ $localItem->is_completed ? 'is-completed' : '' }}" style="flex-wrap:wrap;">
                        <form action="{{ route('games.activities.toggle', $localItem->id) }}" method="POST" class="games-local-toggle">
                            @csrf
                            @method('PATCH')
                            <label class="games-local-check-control" title="{{ $localItem->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}">
                                <input type="checkbox" @checked($localItem->is_completed) onchange="this.form.requestSubmit()" aria-label="{{ $localItem->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}: {{ $localItem->title }}">
                                <span aria-hidden="true"></span>
                            </label>
                        </form>

                        <div class="games-local-item-copy" style="min-width:0;flex:1;">
                            <div class="games-local-item-meta" style="flex-wrap:wrap;gap:6px;">
                                <span class="games-source-badge">{{ $gameOptions[$localItem->game_key] ?? $localItem->game_key }}</span>
                                <span class="games-item-type games-item-type-{{ $localItem->type }}">{{ $localItem->type === 'event' ? 'Event' : 'Misi' }}</span>
                                @if ($localItem->due_at)
                                    <time datetime="{{ $localItem->due_at }}">{{ \Illuminate\Support\Carbon::parse($localItem->due_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB</time>
                                @endif
                            </div>
                            <h4>{{ $localItem->title }}</h4>
                            @if ($localItem->description)
                                <p>{{ $localItem->description }}</p>
                            @endif

                            <details style="margin-top:8px;">
                                <summary style="cursor:pointer;font-size:.82rem;font-weight:600;opacity:.85;">Edit</summary>
                                <form action="{{ route('games.activities.update', $localItem->id) }}" method="POST" class="games-local-form" style="margin-top:10px;">
                                    @csrf
                                    @method('PUT')
                                    <label>
                                        Game
                                        <select name="game_key" required>
                                            @foreach ($allGames as $option)
                                                <option value="{{ $option['key'] }}" @selected($localItem->game_key === $option['key'])>
                                                    {{ $option['name'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>
                                        Jenis
                                        <select name="type" required>
                                            <option value="event" @selected($localItem->type === 'event')>Event</option>
                                            <option value="mission" @selected($localItem->type === 'mission')>Misi</option>
                                        </select>
                                    </label>
                                    <label class="games-local-form-wide">
                                        Nama misi/event
                                        <input type="text" name="title" value="{{ $localItem->title }}" maxlength="255" required>
                                    </label>
                                    <label class="games-local-form-wide">
                                        Catatan <span>(opsional)</span>
                                        <textarea name="description" rows="2" maxlength="2000">{{ $localItem->description }}</textarea>
                                    </label>
                                    <label>
                                        Tenggat <span>(opsional)</span>
                                        <input type="datetime-local" name="due_at" value="{{ $dueInput }}">
                                    </label>
                                    <button type="submit" class="games-local-submit">Simpan perubahan</button>
                                </form>
                            </details>
                        </div>

                        <form action="{{ route('games.activities.destroy', $localItem->id) }}" method="POST" class="games-local-delete" onsubmit="return confirm('Hapus item lokal ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" aria-label="Hapus {{ $localItem->title }}" title="Hapus">&times;</button>
                        </form>
                    </article>
                @endforeach
            </div>
        @else
            <p class="games-local-empty">Belum ada misi atau event lokal yang tersimpan. Gunakan form di atas untuk menambahkan data baru.</p>
        @endif
    </section>
</div>
@endsection