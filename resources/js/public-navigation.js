const openMobileMenu = () => document.querySelector('#public-mobile-navigation[open]');

document.addEventListener('click', (event) => {
    const menu = openMobileMenu();
    const target = event.target;

    if (menu && target instanceof Element && (!menu.contains(target) || target.closest('a[href]'))) {
        menu.open = false;
    }
});

document.addEventListener('keydown', (event) => {
    const menu = openMobileMenu();

    if (!menu || event.defaultPrevented || event.key !== 'Escape' || !menu.contains(document.activeElement)) {
        return;
    }

    menu.open = false;
    menu.querySelector('summary')?.focus();
    event.preventDefault();
});

document.addEventListener('livewire:navigating', () => {
    const menu = openMobileMenu();
    if (menu) {
        menu.open = false;
    }
});
