export function revealRecentRecognition(badge, window) {
    if (!badge || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const earnedAt = Date.parse(badge.dataset.earnedAt);
    const age = Date.now() - earnedAt;
    if (!Number.isFinite(age) || age < 0 || age > 5 * 60 * 1000) {
        return;
    }

    const storageKey = 'maximo.experience.recognition';
    const recognition = `${badge.dataset.experienceNewAchievement}:${earnedAt}`;

    try {
        if (window.sessionStorage.getItem(storageKey) === recognition) {
            return;
        }
        window.sessionStorage.setItem(storageKey, recognition);
    } catch {
        return;
    }

    badge.classList.add('experience-achievement--celebrated');
}
