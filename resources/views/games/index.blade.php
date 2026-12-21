@extends('layouts.app')

@section('title', 'Game - MyDaily')

@push('styles')
    @vite('resources/css/games.css')
@endpush

@section('content')
<div class="games-page">
    <section class="games-heading">
        <div>
            <p class="games-eyebrow">Jadwal aktivitas game</p>
            <h1>Game</h1>
            <p>Pantau event dan misi yang sedang berjalan dari satu halaman.</p>
        </div>
        <span class="games-demo-badge"><i class="fa-solid fa-flask" aria-hidden="true"></i> Data contoh</span>
    </section>

    <p class="games-api-note">
        Halaman ini masih memakai data contoh. Pengambilan API resmi akan ditambahkan setelah tata letak dan countdown selesai.
    </p>

    <div class="games-filter" role="group" aria-label="Filter game">
        <button type="button" class="games-filter-button is-active" data-game-filter="all">Semua game</button>
        @foreach ($games as $game)
            <button type="button" class="games-filter-button" data-game-filter="{{ $game['key'] }}">
                {{ $game['name'] }}
            </button>
        @endforeach
    </div>

    <div class="games-grid">
        @foreach ($games as $game)
            <article class="games-card" data-game-card="{{ $game['key'] }}" style="--game-accent: {{ $game['accent'] }}">
                <header class="games-card-header">
                    <span class="games-card-logo" aria-hidden="true">{{ $game['short_name'] }}</span>
                    <div>
                        <h2>{{ $game['name'] }}</h2>
                        <p>{{ $game['description'] }}</p>
                    </div>
                </header>

                <div class="games-card-items">
                    @foreach ($game['items'] as $item)
                        <section class="games-item">
                            <div class="games-item-heading">
                                <span class="games-item-type games-item-type-{{ $item['type'] }}">
                                    {{ $item['type'] === 'event' ? 'Event' : 'Misi' }}
                                </span>
                                <span class="games-countdown" data-game-countdown="{{ $item['ends_at'] }}" aria-live="polite">
                                    Menghitung...
                                </span>
                            </div>
                            <h3>{{ $item['title'] }}</h3>
                            <p>{{ $item['description'] }}</p>
                            <time datetime="{{ $item['ends_at'] }}">
                                Berakhir {{ \Illuminate\Support\Carbon::parse($item['ends_at'])->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB
                            </time>
                        </section>
                    @endforeach
                </div>
            </article>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
    @vite('resources/js/game-events.js')
@endpush
