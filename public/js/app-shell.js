(() => {
    const dismissNotice = document.getElementById('app-dismiss-notice');
    dismissNotice?.addEventListener('click', () => {
        document.getElementById('app-success-notice')?.remove();
        document.getElementById('main-content')?.focus({preventScroll: true});
    });
    const toggle = document.getElementById('app-menu-toggle');
    const nav = document.getElementById('app-navigation');
    const overlay = document.getElementById('app-nav-overlay');
    if (!toggle || !nav || !overlay) return;
    const mobile = matchMedia('(max-width: 900px)');
    let opened = false;
    const closeButton = nav.querySelector('.app-nav-close');
    function setOpen(value, focus = true) {
        opened = value;
        nav.classList.toggle('is-open', value);
        overlay.hidden = !value;
        toggle.setAttribute('aria-expanded', String(value));
        nav.inert = mobile.matches && !value;
        document.body.classList.toggle('app-menu-open', value);
        if (focus) (value ? closeButton : toggle).focus();
    }
    toggle.addEventListener('click', () => setOpen(!opened));
    closeButton.addEventListener('click', () => setOpen(false));
    overlay.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', event => {
        if (!opened) return;
        if (event.key === 'Escape') { event.preventDefault(); setOpen(false); }
        if (event.key === 'Tab') {
            const links = [...nav.querySelectorAll('a, button')];
            const first = links[0], last = links[links.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    mobile.addEventListener('change', () => setOpen(false, false));
    setOpen(false, false);
})();
