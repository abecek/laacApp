const openMobileMenu = () => document.querySelector('#public-mobile-navigation[open]');
const harborDropdownSelector = '[data-harbor-dropdown]';
const openedByHover = new WeakSet();

const openHarborDropdowns = () => document.querySelectorAll(harborDropdownSelector + '[open]');

const closeHarborDropdowns = (except = null) => {
    for (const dropdown of openHarborDropdowns()) {
        if (dropdown !== except) dropdown.open = false;
    }
};

document.addEventListener('pointerover', (event) => {
    const target = event.target;
    if (event.pointerType !== 'mouse' || !(target instanceof Element)) return;

    const dropdown = target.closest(harborDropdownSelector);
    if (!dropdown || dropdown.contains(event.relatedTarget)) return;

    const focused = document.activeElement;
    const focusedDropdown = focused?.closest(harborDropdownSelector);
    if (focusedDropdown?.open && focusedDropdown !== dropdown && !focused.matches('summary')) return;

    closeHarborDropdowns(dropdown);
    if (!dropdown.open) {
        openedByHover.add(dropdown);
        dropdown.open = true;
    }
});

document.addEventListener('pointerout', (event) => {
    const target = event.target;
    if (event.pointerType !== 'mouse' || !(target instanceof Element)) return;

    const dropdown = target.closest(harborDropdownSelector);
    if (dropdown?.open && !dropdown.contains(event.relatedTarget) && !dropdown.contains(document.activeElement)) {
        dropdown.open = false;
    }
});

document.addEventListener('focusout', (event) => {
    const dropdown = event.target instanceof Element && event.target.closest(harborDropdownSelector);
    if (dropdown?.open && !dropdown.contains(event.relatedTarget) && !dropdown.matches(':hover')) {
        dropdown.open = false;
    }
});

document.addEventListener('toggle', (event) => {
    const dropdown = event.target;
    if (!(dropdown instanceof HTMLDetailsElement) || !dropdown.matches(harborDropdownSelector)) return;

    dropdown.removeAttribute('data-align-end');
    if (!dropdown.open) {
        openedByHover.delete(dropdown);
        return;
    }

    closeHarborDropdowns(dropdown);
    const panel = dropdown.querySelector('.harbor-dropdown');
    if (panel && panel.getBoundingClientRect().right > document.documentElement.clientWidth - 8) {
        dropdown.setAttribute('data-align-end', '');
    }
}, true);

document.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;

    const link = target.closest('a[href]');
    const menu = openMobileMenu();
    if (menu && (!menu.contains(target) || link)) menu.open = false;

    const dropdown = target.closest(harborDropdownSelector);
    const summary = target.closest('summary');
    if (dropdown?.open && summary?.parentElement === dropdown && event.detail > 0 && openedByHover.has(dropdown)) {
        openedByHover.delete(dropdown);
        event.preventDefault();
    }
    closeHarborDropdowns(link ? null : dropdown);
});

document.addEventListener('keydown', (event) => {
    if (event.defaultPrevented || event.key !== 'Escape') return;

    const focused = document.activeElement;
    const mobileMenu = openMobileMenu();
    const dropdown = focused?.closest(harborDropdownSelector + '[open]');
    const focusedMenu = mobileMenu?.contains(focused) ? mobileMenu : dropdown;

    closeHarborDropdowns();
    if (focusedMenu) {
        focusedMenu.open = false;
        focusedMenu.querySelector('summary')?.focus();
        event.preventDefault();
    }
});

document.addEventListener('livewire:navigating', () => {
    closeHarborDropdowns();
    const menu = openMobileMenu();
    if (menu) menu.open = false;
});
