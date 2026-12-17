{{--
    The intake poster as a pop-up on the homepage, once per visitor (remembered in the browser).
    Switch and dates: Admin > Content & Media > Announcement Bar. /?poster=preview shows it to admins any time.
--}}
@php
    $posterPreview = request()->query('poster') === 'preview' && auth()->user()?->role === 'admin';
@endphp
@if ($posterPreview || \App\Services\AnnouncementBar::isPosterVisible())
    <style>
        .ip-popup { width: min(1000px, calc(100vw - 32px)); max-width: none; max-height: calc(100vh - 32px); max-height: calc(100dvh - 32px); margin: auto; padding: 0; border: 0; border-radius: 28px; background: transparent; overflow: auto; overscroll-behavior: contain; }
        .ip-popup::backdrop { background: rgba(12, 20, 50, .72); }
        .ip-popup[open] { animation: ip-pop .45s cubic-bezier(.2, 1.3, .4, 1); }
        .ip-popup .ip-card { padding-top: 56px; }
        .ip-close { position: absolute; z-index: 3; top: 10px; right: 10px; width: 44px; height: 44px; display: grid; place-items: center; border-radius: 50%; background: #14224f; color: #fff; cursor: pointer; }
        .ip-close:hover { background: #1e40af; }
        .ip-close:focus-visible { outline: 3px solid #fff; outline-offset: -5px; }
        html:has(.ip-popup[open]) { overflow: hidden; }
        @keyframes ip-pop { from { opacity: 0; transform: translateY(24px) scale(.94); } }
        @media (prefers-reduced-motion: reduce) { .ip-popup[open] { animation: none; } }
    </style>
    <dialog id="intake-popup" class="ip-popup" aria-label="January 2027 intake offer">
        <div style="position: relative">
            <form method="dialog">
                <button class="ip-close" aria-label="Close">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </form>
            <x-intake-poster />
        </div>
    </dialog>
    <script>
        (() => {
            const popup = document.getElementById('intake-popup');
            const preview = @js($posterPreview);
            const key = 'intake-poster-2027-seen';
            const seen = () => { try { return localStorage.getItem(key); } catch { return null; } };
            const remember = () => { try { localStorage.setItem(key, '1'); } catch { /* private mode: it may show again */ } };

            popup.addEventListener('click', (e) => { if (e.target === popup) popup.close(); });
            if (! preview && seen()) return;
            setTimeout(() => {
                popup.showModal();
                if (! preview) remember();
            }, preview ? 0 : 1500);
        })();
    </script>
@endif
