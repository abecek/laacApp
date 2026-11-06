/** Read live URL state at submission time, since Livewire does not rerender the surrounding language menu. */
export const highscoreLocaleTarget = (target, currentHref) => {
    const current = new URL(currentHref);
    const destination = new URL(target, current.origin);

    if (destination.origin !== current.origin
        || !current.pathname.endsWith('/highscores')
        || !destination.pathname.endsWith('/highscores')) {
        return target;
    }

    destination.search = '';
    const patterns = {
        category: /^[a-z][a-z0-9_]{0,63}$/,
        vocation: /^[a-zA-Z0-9._-]{1,64}$/,
        page: /^[1-9][0-9]{0,5}$/,
        per_page: /^(25|50|100)$/,
    };

    for (const [key, pattern] of Object.entries(patterns)) {
        const value = current.searchParams.get(key);
        if (value !== null && pattern.test(value)) {
            destination.searchParams.set(key, value);
        }
    }

    return destination.pathname + destination.search;
};
