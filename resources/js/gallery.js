for (const carousel of document.querySelectorAll('[data-gallery-carousel]')) {
    const slides = Array.from(carousel.querySelectorAll('[data-gallery-slide]'));
    if (slides.length < 2) continue;

    const liveRegion = carousel.querySelector('[aria-live]');
    const delay = Math.min(Number(carousel.dataset.galleryAutoplaySeconds) * 1000, 2_147_483_647);
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const canHover = window.matchMedia('(hover: hover)');
    let current = 0;
    let timer;

    const advance = (step) => {
        slides[current].hidden = true;
        current = (current + step + slides.length) % slides.length;
        slides[current].hidden = false;
    };

    const restartAutoplay = () => {
        if (!(delay > 0)) return;

        clearInterval(timer);
        timer = setInterval(() => {
            if (document.hidden || reducedMotion.matches || carousel.getClientRects().length === 0
                || carousel.matches(':focus-within') || (canHover.matches && carousel.matches(':hover'))
                || document.querySelector('[data-gallery-viewer][open]')) return;

            liveRegion.setAttribute('aria-live', 'off');
            advance(1);
        }, delay);
    };

    for (const button of carousel.querySelectorAll('[data-gallery-step]')) {
        button.hidden = false;
        button.addEventListener('click', () => {
            liveRegion.setAttribute('aria-live', 'polite');
            advance(Number(button.dataset.galleryStep));
            restartAutoplay();
        });
    }
    restartAutoplay();
}

for (const gallery of document.querySelectorAll('[data-gallery]')) {
    const dialog = gallery.querySelector('[data-gallery-viewer]');
    const links = Array.from(gallery.querySelectorAll('[data-gallery-photo]'));
    if (!dialog || typeof dialog.showModal !== 'function' || links.length === 0) continue;

    const image = dialog.querySelector('[data-gallery-full]');
    let current = 0;
    let opener;
    let pointerStartedOnBackdrop = false;

    const show = (index) => {
        current = (index + links.length) % links.length;
        const link = links[current];
        image.alt = link.querySelector('img').alt;
        image.src = link.dataset.galleryOriginal ?? link.href;
    };

    const isBackdrop = (event) => {
        if (event.target !== dialog) return false;

        const { left, right, top, bottom } = dialog.getBoundingClientRect();
        return event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom;
    };

    for (const [index, link] of links.entries()) {
        link.addEventListener('click', (event) => {
            if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            opener = link;
            show(index);
            dialog.showModal();
        });
    }
    for (const button of dialog.querySelectorAll('[data-gallery-step]')) {
        button.hidden = links.length < 2;
        button.addEventListener('click', () => show(current + Number(button.dataset.galleryStep)));
    }
    dialog.addEventListener('keydown', (event) => {
        if (links.length < 2 || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        show(current + (event.key === 'ArrowRight' ? 1 : -1));
    });
    dialog.addEventListener('pointerdown', (event) => {
        pointerStartedOnBackdrop = event.button === 0 && isBackdrop(event);
    });
    dialog.addEventListener('click', (event) => {
        const shouldClose = pointerStartedOnBackdrop && isBackdrop(event);
        pointerStartedOnBackdrop = false;
        if (shouldClose) dialog.close();
    });
    dialog.addEventListener('close', () => {
        pointerStartedOnBackdrop = false;
        image.removeAttribute('src');
        opener?.focus();
    });
}
