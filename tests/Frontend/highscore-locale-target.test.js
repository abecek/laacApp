import assert from 'node:assert/strict';
import test from 'node:test';
import { highscoreLocaleTarget } from '../../resources/js/highscore-locale-target.js';

test('language submission uses current Livewire URL filters rather than the initial page URL', () => {
    assert.equal(
        highscoreLocaleTarget('/pl/highscores',
            'https://laac.test/highscores?category=sword&vocation=0&page=2&per_page=25'),
        '/pl/highscores?category=sword&vocation=0&page=2&per_page=25',
    );
    assert.equal(highscoreLocaleTarget('/highscores?category=sword', 'https://laac.test/pl/highscores'), '/highscores');
});

test('unsafe or unrelated parameters are not copied and other route types remain unchanged', () => {
    assert.equal(
        highscoreLocaleTarget('/br/highscores',
            'https://laac.test/highscores?category=bad%27&page=-2&per_page=999&vocation=0&redirect_to=evil'),
        '/br/highscores?vocation=0',
    );
    assert.equal(highscoreLocaleTarget('/pl/characters/Alpha', 'https://laac.test/characters/Alpha'),
        '/pl/characters/Alpha');
    assert.equal(highscoreLocaleTarget('https://other.test/highscores', 'https://laac.test/highscores?category=sword'),
        'https://other.test/highscores');
});
