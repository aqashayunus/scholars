{{--
    January 2027 intake poster: an open gift box (the welcome kit) with the early
    bird prices floating out of it. Prices come from config/pricing.php.
    `social` draws the portrait version for sharing: logo on top, web address instead of the button.
--}}
@props(['social' => false])
@php
    $pricing = config('pricing');
    $rm = $pricing['currency'];
@endphp
<style>
    .ip { container-type: inline-size; color: #14224f; }
    .ip-card { position: relative; isolation: isolate; overflow: hidden; border-radius: 28px; background: #f0c545; display: grid; gap: 8px; padding: 32px 20px 0; text-align: center; }
    .ip-rays { position: absolute; z-index: -1; left: 50%; top: 72%; width: 2400px; height: 2400px; transform: translate(-50%, -50%); border-radius: 50%;
        background: radial-gradient(circle, #fff3c4 0, rgba(255, 243, 196, 0) 26%), repeating-conic-gradient(#f5d263 0 7.5deg, #edbd35 7.5deg 15deg); }
    .ip-logo { height: 58px; width: auto; margin: 0 auto 10px; }
    .ip-when { font: 700 15px/1.4 Inter, sans-serif; }
    .ip-title { font: 800 clamp(34px, 10.4cqw, 54px)/1.04 Poppins, sans-serif; letter-spacing: -.02em; margin: 8px 0 12px; text-wrap: balance; }
    .ip-offer { font: 500 16px/1.5 Inter, sans-serif; max-width: 30em; margin: 0 auto; text-wrap: pretty; }
    .ip-offer strong { font-weight: 700; }
    .ip-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 52px; margin-top: 18px; padding: 0 30px; border-radius: 999px; background: #14224f; color: #fff; font: 700 17px/1 Inter, sans-serif; box-shadow: 0 10px 22px -8px rgba(20, 34, 79, .6); transition: background .2s, transform .2s; }
    .ip-btn:hover { background: #1e40af; transform: translateY(-2px); }
    .ip-btn:focus-visible { outline: 3px solid #14224f; outline-offset: 3px; }
    .ip-scene { position: relative; width: 100%; max-width: 560px; margin: 22px auto 0; }
    .ip-tags { position: relative; z-index: 1; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 3%; list-style: none; padding: 0; margin: 0; }
    .ip-tag { position: relative; background: #fff; border-radius: 16px; padding: 14px 4px 26px; text-align: center; box-shadow: 0 14px 24px -12px rgba(20, 34, 79, .55); animation: ip-float 5s ease-in-out infinite alternate; }
    .ip-tag:nth-child(1) { --r: -6deg; top: 22px; }
    .ip-tag:nth-child(2) { --r: 1deg; animation-delay: -2s; }
    .ip-tag:nth-child(3) { --r: 6deg; top: 22px; animation-delay: -3.5s; }
    .ip-tag { transform: rotate(var(--r)); }
    .ip-tag::after { content: ''; position: absolute; left: 50%; bottom: 8px; width: 10px; height: 10px; margin-left: -5px; border-radius: 50%; background: #14224f; }
    @keyframes ip-float { from { transform: translateY(4px) rotate(var(--r)); } to { transform: translateY(-5px) rotate(var(--r)); } }
    .ip-level { display: block; font: 700 14px/1.3 Inter, sans-serif; }
    .ip-price { display: block; font: 800 clamp(25px, 7.4cqw, 40px)/1.15 Poppins, sans-serif; letter-spacing: -.03em; color: #1e40af; }
    .ip-was { display: block; font: 500 13px/1.3 Inter, sans-serif; color: #475069; }
    .ip-box { display: block; width: 100%; height: auto; margin-top: -6px; overflow: visible; }
    .ip-lid { transform-box: fill-box; transform-origin: 80% 80%; transition: transform .5s cubic-bezier(.3, 1.6, .5, 1); }
    .ip-card:hover .ip-lid { transform: translateY(-10px) rotate(5deg); }
    .ip-social .ip-scene { max-width: 440px; margin-top: 0; }
    .ip-social .ip-price { font-size: 34px; }
    .ip-foot { position: absolute; z-index: 2; inset: auto 0 0; padding: 13px 16px; background: #14224f; color: #fff; font: 600 15px/1.3 Inter, sans-serif; display: flex; justify-content: space-between; }
    @container (min-width: 820px) {
        .ip-card { grid-template-columns: minmax(0, 1fr) minmax(0, 1.08fr); align-items: center; gap: 24px; padding: 40px 48px 0 60px; text-align: left; }
        .ip-rays { left: 73%; }
        .ip-copy { padding-bottom: 40px; }
        .ip-title { font-size: clamp(46px, 5.1cqw, 64px); }
        .ip-when, .ip-offer { font-size: 18px; }
        .ip-offer { margin: 0; }
        .ip-price { font-size: 40px; }
        .ip-level { font-size: 16px; }
        .ip-was { font-size: 14px; }
        .ip-scene { margin-top: 0; }
    }
    @media (prefers-reduced-motion: reduce) {
        .ip-tag { animation: none; }
        .ip-lid, .ip-btn { transition: none; }
        .ip-card:hover .ip-lid, .ip-btn:hover { transform: none; }
    }
</style>
<div class="ip {{ $social ? 'ip-social' : '' }}">
    <div class="ip-card">
        <div class="ip-rays" aria-hidden="true"></div>
        <div class="ip-copy">
            @if ($social)
                <img src="{{ asset('images/logo-horizontal.png') }}" alt="Olympian Scholars" class="ip-logo">
            @endif
            <p class="ip-when">January 2027 intake, Year 4 – Form 5</p>
            <h2 class="ip-title">Start the year with confidence</h2>
            <p class="ip-offer">Live online tuition. New students get a <strong>free welcome kit</strong>, plus <strong>{{ $rm }}{{ $pricing['early_bird_discount'] }} off the first month</strong>.</p>
            @unless ($social)
                <a href="{{ route('register') }}" class="ip-btn">Register now <span aria-hidden="true">→</span></a>
            @endunless
        </div>
        <div class="ip-scene">
            <ul class="ip-tags" aria-label="Early bird prices for the first month">
                @foreach ($pricing['packages'] as $package)
                    <li class="ip-tag">
                        <span class="ip-level">{{ $package['levels'] }}</span>
                        <span class="ip-price">{{ $rm }}{{ $package['early_bird'] }}</span>
                        <span class="ip-was">then {{ $rm }}{{ $package['standard'] }}/mo</span>
                    </li>
                @endforeach
            </ul>
            <svg class="ip-box" viewBox="0 0 560 300" role="img" aria-label="An open gift box labelled free welcome kit">
                <defs>
                    <linearGradient id="ip-front" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#2450c8"/><stop offset="1" stop-color="#19368f"/></linearGradient>
                    <linearGradient id="ip-glow" x1="0" y1="1" x2="0" y2="0"><stop stop-color="#fffbe6" stop-opacity=".95"/><stop offset="1" stop-color="#fffbe6" stop-opacity="0"/></linearGradient>
                </defs>
                {{-- light from inside, then the strings --}}
                <path d="M128 132 L20 0 H540 L432 132 Z" fill="url(#ip-glow)"/>
                <g fill="none" stroke="#14224f" stroke-width="2.5" stroke-linecap="round">
                    <path d="M90 10 C96 70 210 80 246 136"/><path d="M280 -8 C270 40 290 90 280 136"/><path d="M470 10 C464 70 350 80 314 136"/>
                </g>
                {{-- confetti --}}
                <g>
                    <path d="M44 96l7 14 15 2-11 11 3 15-14-7-14 7 3-15-11-11 15-2z" fill="#fff"/>
                    <path d="M508 150l6 12 13 2-9 9 2 13-12-6-12 6 2-13-9-9 13-2z" fill="#1e40af"/>
                    <rect x="78" y="166" width="20" height="9" rx="2" transform="rotate(-32 88 170)" fill="#d63f3f"/>
                    <rect x="180" y="34" width="18" height="8" rx="2" transform="rotate(28 189 38)" fill="#1e40af"/>
                    <rect x="372" y="30" width="18" height="8" rx="2" transform="rotate(-40 381 34)" fill="#d63f3f"/>
                    <circle cx="30" cy="200" r="7" fill="#1e40af"/><circle cx="226" cy="60" r="5" fill="#d63f3f"/><circle cx="530" cy="92" r="7" fill="#fff"/><circle cx="340" cy="62" r="6" fill="#fff"/>
                </g>
                {{-- box: inside, front, shade, ribbon --}}
                <path d="M128 132 H432 L410 156 H150 Z" fill="#0e1a42"/>
                <path d="M116 150 H444 V330 H116 Z" fill="url(#ip-front)"/>
                <path d="M404 150 H444 V330 H404 Z" fill="#14224f" opacity=".35"/>
                <path d="M116 150 H444 V163 H116 Z" fill="#14224f" opacity=".4"/>
                <path d="M136 150 H160 V330 H136 Z" fill="#f7d878"/><path d="M152 150 H160 V330 H152 Z" fill="#d9a92b"/>
                <text x="288" y="222" text-anchor="middle" font-family="Poppins, sans-serif" font-weight="800" font-size="56" fill="#ffdf7a">FREE</text>
                <text x="288" y="266" text-anchor="middle" font-family="Poppins, sans-serif" font-weight="700" font-size="36" fill="#fff">Welcome Kit</text>
                {{-- lid leaning on the right side, with its bow --}}
                <g class="ip-lid"><g transform="rotate(64 470 250)">
                    <path d="M382 226 H566 V262 H382 Z" fill="#2c5ad6"/><path d="M382 252 H566 V262 H382 Z" fill="#19368f"/>
                    <path d="M462 226 H486 V262 H462 Z" fill="#f7d878"/>
                    <g fill="#f7d878" stroke="#d9a92b" stroke-width="4"><ellipse cx="448" cy="208" rx="26" ry="13" transform="rotate(28 448 208)"/><ellipse cx="500" cy="208" rx="26" ry="13" transform="rotate(-28 500 208)"/></g>
                    <circle cx="474" cy="222" r="9" fill="#d9a92b"/>
                </g></g>
            </svg>
        </div>
        @if ($social)
            <div class="ip-foot"><span>olympianscholars.com</span><span>admin@olympianscholars.com</span></div>
        @endif
    </div>
</div>
