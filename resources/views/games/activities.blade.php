@extends('layouts.app')

@section('title', 'Kelola Misi & Event Lokal - MyDaily')

@push('styles')
    @vite('resources/css/games.css')
@endpush

@section('content')
<div class="games-page games-activities-page">
    <section class="card games-heading games-activities-heading">
        <div>
            <p class="games-eyebrow">Database checklist pribadi</p>
            <h1>Kelola Misi &amp; Event</h1>
            <p>Atur target lokalmu, tandai yang selesai, dan pisahkan dari timeline berita game.</p>
        </div>
        <a href="{{ route('games.index', $selectedGameKey ? ['game' => $selectedGameKey] : []) }}" class="games-back-link">
            <span aria-hidden="true">←</span> Kembali ke Game
        </a>
    </section>

    <section class="card games-local-manager games-crud-form-panel" id="game-local-form">
        <div class="games-local-manager-heading">
            <div>
                <p class="games-eyebrow">Tambah baru</p>
                <h2>Tambah misi atau event</h2>
                <p>Data tersimpan di akunmu dan muncul di checklist game terkait.</p>
            </div>
        </div>

        @if (session('status'))
            <p class="games-local-feedback" role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <p class="games-local-error" role="alert">Periksa kembali isian form di bawah ini.</p>
        @endif

        <form action="{{ route('games.activities.store') }}" method="POST" class="games-local-form games-crud-create-form">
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

    <section class="card games-local-manager games-crud-list-panel">
        <header class="games-crud-list-header">
            <div>
                <p class="games-eyebrow">Daftar tersimpan</p>
                <h2>Misi &amp; event lokal</h2>
                <p>
                    @if ($selectedGameKey && isset($gameOptions[$selectedGameKey]))
                        {{ $gameOptions[$selectedGameKey] }}
                    @else
                        Semua game
                    @endif
                </p>
            </div>
            <span class="games-crud-total" aria-label="{{ $activities->count() }} item">{{ $activities->count() }}</span>
        </header>

        <nav class="games-crud-filters" aria-label="Filter daftar berdasarkan game">
            <a
                href="{{ route('games.activities.index') }}"
                class="games-crud-filter {{ !$selectedGameKey ? 'is-active' : '' }}"
                @if (!$selectedGameKey) aria-current="page" @endif
            >
                Semua <span>{{ $counts->sum('total') }}</span>
            </a>
            @foreach ($allGames as $option)
                @php
                    $gameCount = (int) ($counts->get($option['key'])->total ?? 0);
                    $isActive = $selectedGameKey === $option['key'];
                @endphp
                <a
                    href="{{ route('games.activities.index', ['game' => $option['key']]) }}"
                    class="games-crud-filter {{ $isActive ? 'is-active' : '' }}"
                    style="--filter-accent: {{ $option['accent'] }}"
                    @if ($isActive) aria-current="page" @endif
                >
                    {{ $option['short_name'] }} <span>{{ $gameCount }}</span>
                </a>
            @endforeach
        </nav>

        @if ($activities->isNotEmpty())
            <div class="games-crud-items">
                @foreach ($activities as $localItem)
                    @php
                        $dueInput = $localItem->due_at
                            ? \Illuminate\Support\Carbon::parse($localItem->due_at)->format('Y-m-d\TH:i')
                            : '';
                    @endphp
                    <article class="games-local-item games-crud-item {{ $localItem->is_completed ? 'is-completed' : '' }}">
                        <form action="{{ route('games.activities.toggle', $localItem->id) }}" method="POST" class="games-local-toggle">
                            @csrf
                            @method('PATCH')
                            <label class="games-local-check-control" title="{{ $localItem->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}">
                                <input type="checkbox" @checked($localItem->is_completed) onchange="this.form.requestSubmit()" aria-label="{{ $localItem->is_completed ? 'Tandai belum selesai' : 'Tandai selesai' }}: {{ $localItem->title }}">
                                <span aria-hidden="true"></span>
                            </label>
                        </form>

                        <div class="games-local-item-copy">
                            <div class="games-local-item-meta">
                                <span class="games-crud-game-badge">{{ $gameOptions[$localItem->game_key] ?? $localItem->game_key }}</span>
                                <span class="games-item-type games-item-type-{{ $localItem->type }}">{{ $localItem->type === 'event' ? 'Event' : 'Misi' }}</span>
                                @if ($localItem->due_at)
                                    <time datetime="{{ $localItem->due_at }}">{{ \Illuminate\Support\Carbon::parse($localItem->due_at)->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB</time>
                                @endif
                            </div>
                            <h3>{{ $localItem->title }}</h3>
                            @if ($localItem->description)
                                <p>{{ $localItem->description }}</p>
                            @endif
                            <details class="games-crud-edit">
                                <summary>Edit</summary>
                                <form action="{{ route('games.activities.update', $localItem->id) }}" method="POST" class="games-local-form games-crud-edit-form">
                                    @csrf
                                    @method('PUT')
                                    <label>
                                        Game
                                        <select name="game_key" required>
                                            @foreach ($allGames as $option)
                                                <option value="{{ $option['key'] }}" @selected($localItem->game_key === $option['key'])>{{ $option['name'] }}</option>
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

                        <div class="games-crud-actions">
                            <form action="{{ route('games.activities.destroy', $localItem->id) }}" method="POST" onsubmit="return confirm('Hapus item lokal ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="games-crud-delete" aria-label="Hapus {{ $localItem->title }}" title="Hapus">Hapus</button>
                            </form>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="games-crud-empty">
                <span class="games-crud-empty-icon" aria-hidden="true">✓</span>
                <h3>Belum ada misi atau event</h3>
                <p>Tambahkan target lewat form di atas. Daftar yang kamu buat akan muncul di sini.</p>
            </div>
        @endif
    </section>
</div>
@endsection
