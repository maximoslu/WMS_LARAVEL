import assert from 'node:assert/strict';
import test from 'node:test';
import { revealRecentRecognition } from '../../../resources/js/client-experience.js';

const scenario = (earnedAt, reduceMotion = false) => {
    const stored = new Map();
    const applied = new Set();
    const badge = {
        dataset: { experienceNewAchievement: 'primer-paso', earnedAt },
        classList: { add: value => applied.add(value) },
    };
    const browser = {
        matchMedia: () => ({ matches: reduceMotion }),
        sessionStorage: { getItem: key => stored.get(key), setItem: (key, value) => stored.set(key, value) },
    };

    return { badge, browser, applied, stored };
};

test('only celebrates a recent recognition once per tab', () => {
    const { badge, browser, applied, stored } = scenario(new Date(Date.now() - 1000).toISOString());
    revealRecentRecognition(badge, browser);
    assert.deepEqual([...applied], ['experience-achievement--celebrated']);
    assert.equal(stored.size, 1);

    applied.clear();
    revealRecentRecognition(badge, browser);
    assert.equal(applied.size, 0);
});

test('skips reduced motion, old recognitions and unavailable storage', () => {
    for (const [timestamp, reduceMotion] of [[new Date().toISOString(), true], [new Date(0).toISOString(), false]]) {
        const { badge, browser, applied, stored } = scenario(timestamp, reduceMotion);
        revealRecentRecognition(badge, browser);
        assert.equal(applied.size, 0);
        assert.equal(stored.size, 0);
    }

    const { badge, browser, applied } = scenario(new Date().toISOString());
    browser.sessionStorage.getItem = () => { throw new Error('Storage disabled'); };
    revealRecentRecognition(badge, browser);
    assert.equal(applied.size, 0);
});
