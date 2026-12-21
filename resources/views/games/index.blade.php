@extends('layouts.app')

@section('title', 'Game - MyDaily')

@push('styles')
    @vite('resources/css/games.css')
@endpush

@section('content')
<div class="games-page" style="display:flex; flex-direction:column;">
    <section class="card games-heading" style="order:1;">
        <div>
            <p class="games-eyebrow">Jadwal aktivitas game</p>
            <h1>Game</h1>
            <p>Pantau event dan misi yang sedang berjalan dari satu halaman.</p>
        </div>
        <span class="games-demo-badge"><i class="fa-solid fa-flask" aria-hidden="true"></i> Arknights: API resmi</span>
    </section>

    <p class="card games-api-note" style="order:2;">
        Arknights mengambil data dari API resmi melalui Cloudflare Worker. Game lain masih memakai data contoh.
    </p>

    <div class="card games-filter" role="group" aria-label="Filter game" style="order:3;">
        <button type="button" class="games-filter-button is-active" data-game-filter="all">Semua game</button>
        @foreach ($games as $game)
            <button type="button" class="games-filter-button" data-game-filter="{{ $game['key'] }}">
                {{ $game['name'] }}
            </button>
        @endforeach
    </div>

    <div class="games-grid" style="order:4;">
        @foreach ($games as $game)
            <article
                class="card games-card"
                data-game-card="{{ $game['key'] }}"
                @if ($game['key'] === 'arknights') data-game-api-url="{{ $arknightsApiUrl }}" @endif
                style="--game-accent: {{ $game['accent'] }}"
            >
                <header class="games-card-header">
                    <span class="games-card-logo" aria-hidden="true">{{ $game['short_name'] }}</span>
                    <div>
                        <h2>{{ $game['name'] }}</h2>
                        <p>{{ $game['description'] }}</p>
                        @if ($game['key'] === 'arknights')
                            <span class="games-source-badge" data-game-source-badge>Menunggu API</span>
                        @endif
                    </div>
                </header>

                <p class="games-api-status" data-game-api-status @if ($game['key'] !== 'arknights') hidden @endif>
                    @if ($arknightsApiUrl)
                        Mengambil event Arknights...
                    @else
                        Worker belum dikonfigurasi; data contoh ditampilkan.
                    @endif
                </p>

                <div class="games-card-items" data-game-items>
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
