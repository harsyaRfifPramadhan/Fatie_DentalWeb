{{--
    Loading screen Fatie Dental Care — video logo (green screen sudah dihapus).
    Pemakaian: @include('partials.preloader', ['intro' => true])
      intro = true  : kunjungan pertama per sesi memutar video penuh (bisa dilewati)
      intro = false : hanya loader singkat saat halaman dimuat / pindah halaman
    Link / form yang tidak boleh memicu loader: tambahkan atribut data-no-loader.
--}}
@php($fdcIntro = $intro ?? false)
<style>
    #fdc-loader{position:fixed;inset:0;z-index:99999;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;
        background:radial-gradient(circle at 50% 42%,#ffffff 0%,#e3f4f1 55%,#cdebe6 100%);
        transition:opacity .45s ease,visibility .45s ease}
    #fdc-loader.is-hidden{opacity:0;visibility:hidden;pointer-events:none}
    #fdc-loader .fdc-stage{position:relative;width:min(420px,78vw);aspect-ratio:480/456}
    #fdc-loader video,#fdc-loader canvas{position:absolute;inset:0;width:100%;height:100%;object-fit:contain}
    #fdc-loader canvas{display:none}
    #fdc-loader.use-canvas video{opacity:0}
    #fdc-loader.use-canvas canvas{display:block}
    #fdc-loader .fdc-bar{width:min(220px,50vw);height:4px;border-radius:99px;background:rgba(20,153,140,.15);overflow:hidden}
    #fdc-loader .fdc-bar i{display:block;width:40%;height:100%;border-radius:inherit;background:#14998c;animation:fdcBar 1.1s ease-in-out infinite}
    #fdc-loader .fdc-skip{position:absolute;right:20px;bottom:20px;border:1px solid rgba(20,153,140,.35);background:rgba(255,255,255,.8);color:#0e7a70;
        font:600 13px/1 'Plus Jakarta Sans',system-ui,sans-serif;padding:9px 16px;border-radius:99px;cursor:pointer;display:none}
    #fdc-loader.is-intro .fdc-skip{display:block}
    #fdc-loader .fdc-skip:hover{background:#14998c;color:#fff}
    @keyframes fdcBar{0%{transform:translateX(-110%)}100%{transform:translateX(260%)}}
    @media print{#fdc-loader{display:none!important}}
    @media (prefers-reduced-motion:reduce){#fdc-loader .fdc-bar i{animation:none;width:100%}}
</style>
<div id="fdc-loader" role="status" aria-live="polite" aria-label="Memuat halaman">
    <div class="fdc-stage">
        <video id="fdc-loader-video" muted playsinline preload="auto" disablepictureinpicture>
        </video>
        <canvas id="fdc-loader-canvas" width="480" height="456"></canvas>
    </div>
    <div class="fdc-bar"><i></i></div>
    <button type="button" class="fdc-skip">Lewati &rsaquo;</button>
</div>
<script>
(function () {
    var el = document.getElementById('fdc-loader');
    var video = document.getElementById('fdc-loader-video');
    var canvas = document.getElementById('fdc-loader-canvas');
    var KEY = 'fdc_intro_seen';
    // Loader singkat memakai potongan video (detik 5,5-10, logo sudah lengkap), bukan seek:
    // `php artisan serve` tidak mendukung HTTP Range sehingga currentTime tidak bisa dilompati.
    var FULL = '{{ asset('videos/logo-loader') }}', SHORT = '{{ asset('videos/logo-loader-short') }}';
    var wantIntro = {{ $fdcIntro ? 'true' : 'false' }};
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var seen = false;
    try { seen = sessionStorage.getItem(KEY) === '1'; } catch (e) {}
    var intro = wantIntro && !seen && !reduced;
    var loaded = false, introDone = !intro, startedAt = Date.now(), hidden = false;

    // Safari belum mendukung alpha pada WebM -> pakai MP4 + chroma key di canvas.
    var isSafari = /^((?!chrome|chromium|android|crios|fxios|edg).)*safari/i.test(navigator.userAgent);
    var ctx = null, drawing = false;
    function draw() {
        if (hidden) { drawing = false; return; }
        if (video.readyState >= 2) {
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            var img = ctx.getImageData(0, 0, canvas.width, canvas.height), d = img.data;
            for (var i = 0; i < d.length; i += 4) {
                var r = d[i], g = d[i + 1], b = d[i + 2], m = r > b ? r : b, diff = g - m;
                if (diff > 70) d[i + 3] = 0;
                else if (diff > 25) { d[i + 3] = 255 - (diff - 25) * 5.6; d[i + 1] = m; }
                else if (diff > 0) d[i + 1] = m + diff * .4;
            }
            ctx.putImageData(img, 0, 0);
        }
        requestAnimationFrame(draw);
    }
    function startDraw() { if (ctx && !drawing) { drawing = true; requestAnimationFrame(draw); } }
    if (isSafari) {
        el.classList.add('use-canvas');
        ctx = canvas.getContext('2d', { willReadFrequently: true });
    }

    var ext = !isSafari && video.canPlayType('video/webm; codecs="vp9"') ? '.webm' : '.mp4';
    if (ext === '.mp4' && !ctx) {
        el.classList.add('use-canvas');
        ctx = canvas.getContext('2d', { willReadFrequently: true });
    }
    function play(base) {
        if (video.getAttribute('src') !== base + ext) video.src = base + ext;
        else if (video.ended) video.currentTime = 0;
        var p = video.play();
        if (p && p.catch) p.catch(function () {});
        startDraw();
    }
    function hide() {
        if (hidden) return;
        hidden = true;
        el.classList.add('is-hidden');
        el.classList.remove('is-intro');
        setTimeout(function () { if (hidden) video.pause(); }, 500);
    }
    function show() {
        hidden = false;
        el.classList.remove('is-hidden');
        play(SHORT);
    }
    function maybeHide() {
        if (!loaded || !introDone) return;
        setTimeout(hide, Math.max(0, 600 - (Date.now() - startedAt)));
    }
    function finishIntro() {
        if (introDone) return;
        introDone = true;
        try { sessionStorage.setItem(KEY, '1'); } catch (e) {}
        maybeHide();
    }

    if (reduced && !intro) { el.classList.add('is-hidden'); hidden = true; return; }

    if (intro) {
        el.classList.add('is-intro');
        play(FULL);
        video.addEventListener('ended', finishIntro);
        el.querySelector('.fdc-skip').addEventListener('click', function () { finishIntro(); hide(); });
        setTimeout(finishIntro, 12000);
    } else {
        play(SHORT);
    }
    // loader singkat: ulangi bagian logo bila halaman lama dimuat
    video.addEventListener('ended', function () { if (!hidden && introDone) play(SHORT); });

    function onLoaded() { loaded = true; maybeHide(); }
    if (document.readyState === 'complete') onLoaded();
    else window.addEventListener('load', onLoaded);
    setTimeout(onLoaded, 6000);                                   // jaringan lambat
    setTimeout(function () { if (introDone) hide(); }, 9000);     // pengaman

    // Tampilkan lagi saat pindah halaman / kirim form
    function skipLink(a) {
        if (!a || a.hasAttribute('data-no-loader') || a.hasAttribute('download')) return true;
        if (a.target && a.target !== '_self') return true;
        var href = a.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(href)) return true;
        if (a.origin !== location.origin) return true;
        if (a.pathname === location.pathname && a.search === location.search && a.hash) return true;
        return false;
    }
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest ? e.target.closest('a') : null;
        if (skipLink(a)) return;
        show();
        setTimeout(hide, 8000);
    });
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (f.hasAttribute('data-no-loader') || (f.target && f.target !== '_self')) return;
        setTimeout(function () { if (!e.defaultPrevented) { show(); setTimeout(hide, 8000); } }, 0);
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) hide(); });
})();
</script>
