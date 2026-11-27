import { highscoreLocaleTarget } from './highscore-locale-target.js';
import { characterImageDialog } from './character-image-dialog.js';
import { boundedItemList } from './bounded-item-list.js';
import './public-navigation.js';
import './gallery.js';
import { initializeBackScroll } from './public-back-scroll.js';

initializeBackScroll(window, document);

window.highscoreLocaleTarget = (target) => highscoreLocaleTarget(target, window.location.href);
window.characterImageDialog = characterImageDialog;
window.boundedItemList = boundedItemList;

let turnstileScriptPromise;

window.normalizeNicknameInput = (input, trim = false) => {
    const value = trim ? input.value.trim() : input.value;
    const characters = Array.from(value);

    if (characters.length > 0) {
        characters[0] = characters[0].toLocaleUpperCase();
    }

    input.value = characters.join('');
};

const loadTurnstile = () => {
    if (window.turnstile) {
        return Promise.resolve(window.turnstile);
    }

    if (turnstileScriptPromise) {
        return turnstileScriptPromise;
    }

    turnstileScriptPromise = new Promise((resolve, reject) => {
        const existingScript = document.querySelector('script[data-laac-turnstile]');
        const script = existingScript ?? document.createElement('script');

        script.addEventListener('load', () => resolve(window.turnstile), { once: true });
        script.addEventListener('error', () => reject(new Error('Turnstile could not be loaded.')), { once: true });

        if (! existingScript) {
            script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
            script.async = true;
            script.defer = true;
            script.dataset.laacTurnstile = 'true';
            document.head.appendChild(script);
        }
    });

    return turnstileScriptPromise;
};

window.humanChallengeWidget = ({ siteKey, action, language }) => ({
    action,
    loadFailed: false,
    widgetId: null,

    async init() {
        try {
            const turnstile = await loadTurnstile();

            this.widgetId = turnstile.render(this.$refs.widget, {
                sitekey: siteKey,
                action,
                language,
                theme: 'auto',
                size: 'flexible',
                callback: (token) => this.writeToken(token),
                'expired-callback': () => this.writeToken(''),
                'error-callback': () => this.writeToken(''),
            });
        } catch {
            this.loadFailed = true;
            this.writeToken('');
        }
    },

    destroy() {
        if (this.widgetId !== null && window.turnstile) {
            window.turnstile.remove(this.widgetId);
        }
    },

    resetFor(purpose) {
        if (purpose !== this.action || this.widgetId === null || ! window.turnstile) {
            return;
        }

        this.writeToken('');
        window.turnstile.reset(this.widgetId);
    },

    writeToken(token) {
        this.$refs.token.value = token;
        this.$refs.token.dispatchEvent(new Event('input', { bubbles: true }));
    },
});
