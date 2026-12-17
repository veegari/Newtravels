// Footer behaviour.
//  1. When a page is at least as tall as the screen, the page stops at its end and the green footer rises over it
//     (the page is "sticky" by its bottom edge, and a soft dark layer fades in while the footer covers it).
//  2. The round "back to top" button appears after a little scrolling and a ring around it fills as you go down.
// With "reduce motion" switched on there is no cover effect: the footer is simply the end of the page.
(() => {
    const under = document.querySelector('[data-footer-under]');
    const footer = document.querySelector('[data-site-footer]');
    const shade = document.querySelector('[data-footer-shade]');
    const topButton = document.querySelector('[data-back-to-top]');

    if (!footer) {
        return;
    }

    const still = window.matchMedia('(prefers-reduced-motion: reduce)');
    let screenHeight = window.innerHeight;
    let footerHeight = 0;
    let rising = false;
    let queued = false;
    let lastCover = -1;

    const update = () => {
        queued = false;
        const scrolled = window.scrollY;
        const maxScroll = document.documentElement.scrollHeight - screenHeight;

        if (topButton) {
            topButton.classList.toggle('is-on', scrolled > 300);
            topButton.style.setProperty('--uf-p', maxScroll > 0 ? Math.min(1, Math.max(0, scrolled / maxScroll)).toFixed(3) : '0');
        }

        if (!rising || !shade) {
            return;
        }

        // 0 = footer not on screen yet, 1 = footer covers the screen (or its own height, if it is shorter).
        const covered = (screenHeight - footer.getBoundingClientRect().top) / Math.max(1, Math.min(screenHeight, footerHeight));
        const cover = Math.round(Math.min(1, Math.max(0, covered)) * 100) / 100;

        if (cover !== lastCover) {
            lastCover = cover;
            shade.style.opacity = (cover * 0.5).toFixed(2);
        }
    };

    const ask = () => {
        if (!queued) {
            queued = true;
            requestAnimationFrame(update);
        }
    };

    const measure = () => {
        screenHeight = window.innerHeight;
        footerHeight = footer.offsetHeight;

        if (under) {
            const underHeight = under.offsetHeight;
            // A page shorter than the screen has nothing to stay behind: the footer just follows it.
            rising = !still.matches && underHeight >= screenHeight;
            under.classList.toggle('is-rise', rising);

            if (rising) {
                // Stuck by its bottom edge: it stops once its bottom reaches the bottom of the screen.
                under.style.setProperty('--uf-top', `${screenHeight - underHeight}px`);
            } else {
                under.style.removeProperty('--uf-top');
                if (shade) {
                    shade.style.opacity = '0';
                }
            }
        }

        lastCover = -1;
        ask();
    };

    // While the footer covers the page, the page is held in place, so where a part of it "is" right now is not where it
    // is in the page. For a moment the page is laid out normally again so the browser finds the real place:
    //  - a link to a spot on this same page (e.g. "Find a journey" -> #search) lands in the right place;
    //  - something in the page that gets keyboard focus while hidden under the footer is brought into view.
    const release = (focused = null) => {
        if (!rising || !under) {
            return;
        }

        under.classList.remove('is-rise');

        window.setTimeout(() => {
            if (focused && document.activeElement === focused) {
                focused.scrollIntoView({ block: 'center', behavior: 'auto' });
            }

            // The page ends on the screen at this point and the footer takes over below it,
            // so never stay further down than that: from here the footer would cover what was found.
            const limit = under.offsetHeight - screenHeight;

            if (window.scrollY > limit) {
                window.scrollTo({ top: Math.max(0, limit), behavior: 'auto' });
            }

            measure();
        }, 0);
    };

    document.addEventListener('click', (event) => {
        const link = rising && event.target.closest ? event.target.closest('a[href*="#"]') : null;

        if (!link) {
            return;
        }

        try {
            const url = new URL(link.href, window.location.href);

            if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash.length > 1) {
                release();
            }
        } catch (error) {
            // A link the browser cannot read is left to the browser.
        }
    });

    if (under) {
        under.addEventListener('focusin', (event) => {
            if (!rising) {
                return;
            }

            // Only when the focused part cannot be seen above the footer right now.
            const box = event.target.getBoundingClientRect();

            if (box.bottom > footer.getBoundingClientRect().top || box.top < 0) {
                release(event.target);
            }
        });
    }

    window.addEventListener('scroll', ask, { passive: true });
    window.addEventListener('resize', measure);
    window.addEventListener('load', measure);
    still.addEventListener('change', measure);

    // The page grows while images and results load; measure again whenever either part changes size.
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(measure);
        observer.observe(footer);
        if (under) {
            observer.observe(under);
        }
    }

    if (topButton) {
        topButton.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: still.matches ? 'auto' : 'smooth' });
        });
    }

    measure();
})();
