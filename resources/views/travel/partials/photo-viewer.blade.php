{{-- One photo viewer for the hotel banner, the vacation rental banner and the room photos.
     Any link or button with data-photos opens it:
       data-photos  a JSON list of image addresses, or "#some-id" pointing at a <script type="application/json"> that holds the list
       data-start   which photo to show first (0 is the first)
       data-title   the name shown under the photo
     Without JavaScript a link still opens its own photo. Styles are in resources/css/photo-viewer.css. --}}
@once
<dialog class="pv" data-pv aria-label="Photos">
    <button type="button" class="pv-btn pv-close" data-pv-close aria-label="Close photos">&times;</button>
    <div class="pv-stage" data-pv-stage>
        <button type="button" class="pv-btn pv-prev" data-pv-prev aria-label="Previous photo"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
        <img class="pv-img" alt="" data-pv-img>
        <button type="button" class="pv-btn pv-next" data-pv-next aria-label="Next photo"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
    </div>
    <p class="pv-cap" data-pv-cap aria-live="polite"></p>
    <div class="pv-thumbs" data-pv-thumbs></div>
</dialog>
@push('scripts')
<script>
(function () {
    const viewer = document.querySelector('[data-pv]');
    if (!viewer) return;
    const stage = viewer.querySelector('[data-pv-stage]');
    const image = viewer.querySelector('[data-pv-img]');
    const caption = viewer.querySelector('[data-pv-cap]');
    const thumbs = viewer.querySelector('[data-pv-thumbs]');
    const previous = viewer.querySelector('[data-pv-prev]');
    const next = viewer.querySelector('[data-pv-next]');
    let photos = [];
    let at = 0;
    let title = '';

    const show = () => {
        image.src = photos[at];
        image.alt = (title ? title + ' - ' : '') + 'photo ' + (at + 1);
        caption.textContent = (title ? title + ' \u00b7 ' : '') + (at + 1) + ' of ' + photos.length;
        thumbs.querySelectorAll('button').forEach((button, index) => {
            const on = index === at;
            button.classList.toggle('is-on', on);
            button.setAttribute('aria-current', on ? 'true' : 'false');
            if (on) button.scrollIntoView({block: 'nearest', inline: 'center'});
        });
        // Load the photo that comes next so the arrow feels instant.
        if (photos.length > 1) new Image().src = photos[(at + 1) % photos.length];
    };
    const step = (by) => { at = (at + by + photos.length) % photos.length; show(); };

    const open = (list, start, name) => {
        photos = list;
        title = name;
        at = Math.max(0, Math.min(start, list.length - 1));
        const many = list.length > 1;
        previous.hidden = next.hidden = thumbs.hidden = !many;
        thumbs.replaceChildren();
        if (many) {
            list.forEach((src, index) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'pv-thumb';
                button.setAttribute('aria-label', 'Show photo ' + (index + 1));
                const small = document.createElement('img');
                small.src = src;
                small.alt = '';
                small.loading = 'lazy';
                button.append(small);
                button.addEventListener('click', () => { at = index; show(); });
                thumbs.append(button);
            });
        }
        document.body.classList.add('pv-lock');
        viewer.showModal();
        show();
        viewer.querySelector('[data-pv-close]').focus({preventScroll: true});
    };

    // One listener for every trigger on the page, including ones added later.
    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-photos]');
        if (!trigger) return;
        let list;
        try {
            const raw = trigger.dataset.photos;
            list = JSON.parse(raw.charAt(0) === '#' ? (document.querySelector(raw) || {}).textContent || '[]' : raw);
        } catch (error) { return; }
        if (!Array.isArray(list) || !list.length) return;
        event.preventDefault();
        open(list, Number(trigger.dataset.start) || 0, trigger.dataset.title || '');
    });

    previous.addEventListener('click', () => step(-1));
    next.addEventListener('click', () => step(1));
    viewer.querySelector('[data-pv-close]').addEventListener('click', () => viewer.close());
    // A tap on the dark area around the photo closes the viewer.
    viewer.addEventListener('click', (event) => { if (event.target === viewer || event.target === stage) viewer.close(); });
    viewer.addEventListener('close', () => document.body.classList.remove('pv-lock'));
    viewer.addEventListener('keydown', (event) => {
        if (photos.length < 2) return;
        if (event.key === 'ArrowLeft') { event.preventDefault(); step(-1); }
        if (event.key === 'ArrowRight') { event.preventDefault(); step(1); }
        if (event.key === 'Home') { event.preventDefault(); at = 0; show(); }
        if (event.key === 'End') { event.preventDefault(); at = photos.length - 1; show(); }
    });

    // Swipe on a phone.
    let startX = null;
    let startY = null;
    stage.addEventListener('touchstart', (event) => { startX = event.touches[0].clientX; startY = event.touches[0].clientY; }, {passive: true});
    stage.addEventListener('touchend', (event) => {
        if (startX === null || photos.length < 2) return;
        const dx = event.changedTouches[0].clientX - startX;
        const dy = event.changedTouches[0].clientY - startY;
        startX = startY = null;
        if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) step(dx < 0 ? 1 : -1);
    }, {passive: true});
})();
</script>
@endpush
@endonce
