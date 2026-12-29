// Both layouts use the original forms, including any edits waiting for autosave.
export function setupScoreViews(root) {
    const grid = root.querySelector('#contestant-scores');
    if (!grid) return;

    const cards = [...grid.querySelectorAll('.contestant-scorecard')];
    const switcher = root.querySelector('.score-view-switch');
    const nav = root.querySelector('.score-navigation');
    const dots = [...nav.querySelectorAll('[data-index]')];
    const previous = nav.querySelector('[data-step="-1"]');
    const next = nav.querySelector('[data-step="1"]');
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let current = 0;
    let cardView = false;
    let expanded;

    function show(index) {
        if (!cardView || index < 0 || index >= cards.length) return;
        const direction = Math.sign(index - current);
        const focused = document.activeElement;
        current = index;
        const active = cards[current];
        cards.forEach(card => {
            card.hidden = card !== active;
            card.open = card === active;
        });
        previous.disabled = current === 0;
        next.disabled = current === cards.length - 1;
        nav.querySelector('output').textContent = (current + 1) + ' of ' + cards.length;
        // Keep the active contestant in a small window even for long rosters.
        const start = Math.max(0, Math.min(current - 2, cards.length - 5));
        dots.forEach((dot, i) => {
            dot.hidden = i < start || i >= start + 5;
            dot.setAttribute('aria-current', String(i === current));
        });
        if (nav.contains(focused) && (focused.disabled || focused.hidden)) {
            dots[current].focus({ preventScroll: true });
        }
        if (direction && grid.getBoundingClientRect().top < 0) {
            grid.scrollIntoView({ block: 'start' });
        }
        if (direction && !reducedMotion.matches) {
            active.animate([{ transform: 'translateX(' + direction * 28 + 'px)', opacity: .65 }, {}],
                { duration: 180, easing: 'ease-out' });
        }
    }

    switcher.hidden = false;
    switcher.addEventListener('click', event => {
        const button = event.target.closest('[data-score-view]');
        if (!button || button.getAttribute('aria-pressed') === 'true') return;
        cardView = button.dataset.scoreView === 'card';
        switcher.querySelectorAll('button').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
        root.classList.toggle('is-card-view', cardView);
        nav.hidden = !cardView;
        cards.forEach(card => {
            const summary = card.querySelector('summary');
            if (cardView) summary.tabIndex = -1;
            else summary.removeAttribute('tabindex');
        });
        if (cardView) {
            expanded = cards.map(card => card.open);
            show(current);
        } else {
            cards.forEach((card, i) => {
                card.hidden = false;
                card.open = expanded[i] || i === current;
            });
        }
    });

    grid.addEventListener('focusin', event => {
        const card = event.target.closest('.contestant-scorecard');
        if (!cardView && card) current = cards.indexOf(card);
    });
    grid.addEventListener('click', event => {
        const summary = event.target.closest('summary');
        if (!summary) return;
        if (cardView) event.preventDefault();
        else current = cards.indexOf(summary.parentElement);
    });
    nav.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (button) show(button.hasAttribute('data-step') ? current + Number(button.dataset.step) : Number(button.dataset.index));
    });
    root.addEventListener('keydown', event => {
        if (!cardView || event.target.closest('input, textarea, select') || event.altKey || event.ctrlKey || event.metaKey) return;
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        show(current + (event.key === 'ArrowRight' ? 1 : -1));
    });

    // Keep vertical scrolling, pinch zoom and native number-input gestures available.
    let drag;
    grid.addEventListener('pointerdown', event => {
        if (!cardView || !event.isPrimary || event.button !== 0 || event.target.closest('input')) return;
        drag = { id: event.pointerId, x: event.clientX, y: event.clientY };
        event.target.setPointerCapture(event.pointerId);
    });
    grid.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId || reducedMotion.matches) return;
        const dx = event.clientX - drag.x;
        if (Math.abs(dx) > Math.abs(event.clientY - drag.y)) {
            cards[current].style.translate = Math.max(-56, Math.min(56, dx / 3)) + 'px';
        }
    });
    grid.addEventListener('pointerup', event => {
        if (drag?.id !== event.pointerId) return;
        cards[current].style.removeProperty('translate');
        const dx = event.clientX - drag.x;
        const dy = event.clientY - drag.y;
        if (Math.abs(dx) >= 45 && Math.abs(dx) > 1.5 * Math.abs(dy)) show(current + (dx < 0 ? 1 : -1));
    });
    grid.addEventListener('lostpointercapture', event => {
        if (drag?.id === event.pointerId) {
            cards[current].style.removeProperty('translate');
            drag = null;
        }
    });
}
