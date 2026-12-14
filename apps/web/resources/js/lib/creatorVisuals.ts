const SHOWCASE_COVERS = [
    '/images/showcase/cover-culinary.jpg',
    '/images/showcase/cover-beats.jpg',
    '/images/showcase/cover-atelier.jpg',
    '/images/showcase/hero-studio.jpg',
];

export function resolveCreatorCover(username: string, explicitCoverUrl?: string | null): string {
    if (explicitCoverUrl) {
        return explicitCoverUrl;
    }

    const normalized = username.toLowerCase();
    if (normalized.includes('chef') || normalized.includes('cook') || normalized.includes('food')) {
        return '/images/showcase/cover-culinary.jpg';
    }
    if (normalized.includes('beat') || normalized.includes('music') || normalized.includes('audio') || normalized.includes('dj')) {
        return '/images/showcase/cover-beats.jpg';
    }
    if (normalized.includes('dev') || normalized.includes('tech') || normalized.includes('studio')) {
        return '/images/showcase/hero-studio.jpg';
    }
    if (normalized.includes('art') || normalized.includes('atelier') || normalized.includes('fashion')) {
        return '/images/showcase/cover-atelier.jpg';
    }

    let hash = 0;
    for (let i = 0; i < normalized.length; i += 1) {
        hash = (hash * 31 + normalized.charCodeAt(i)) >>> 0;
    }
    return SHOWCASE_COVERS[hash % SHOWCASE_COVERS.length];
}
