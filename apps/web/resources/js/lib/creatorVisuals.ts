const SHOWCASE_COVERS = [
    '/images/showcase/cover-culinary.jpg',
    '/images/showcase/cover-beats.jpg',
    '/images/showcase/cover-atelier.jpg',
    '/images/showcase/cover-dev.jpg',
    '/images/showcase/cover-fitness.jpg',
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
    if (normalized.includes('fit') || normalized.includes('gym') || normalized.includes('train') || normalized.includes('well')) {
        return '/images/showcase/cover-fitness.jpg';
    }
    if (normalized.includes('dev') || normalized.includes('tech') || normalized.includes('code') || normalized.includes('game')) {
        return '/images/showcase/cover-dev.jpg';
    }
    if (normalized.includes('art') || normalized.includes('aria') || normalized.includes('atelier') || normalized.includes('fashion')) {
        return '/images/showcase/cover-atelier.jpg';
    }

    let hash = 0;
    for (let i = 0; i < normalized.length; i += 1) {
        hash = (hash * 31 + normalized.charCodeAt(i)) >>> 0;
    }
    return SHOWCASE_COVERS[hash % SHOWCASE_COVERS.length];
}

export function resolveCreatorAvatar(
    username: string,
    explicitAvatarUrl?: string | null,
    explicitCoverUrl?: string | null
): string {
    if (explicitAvatarUrl) {
        return explicitAvatarUrl;
    }

    const normalized = username.toLowerCase();
    if (normalized.includes('chef') || normalized.includes('maya') || normalized.includes('cook')) {
        return '/images/showcase/avatar-chef.jpg';
    }
    if (normalized.includes('fit') || normalized.includes('tariq') || normalized.includes('gym')) {
        return '/images/showcase/avatar-fitness.jpg';
    }
    if (normalized.includes('aria') || normalized.includes('art') || normalized.includes('atelier')) {
        return '/images/showcase/avatar-artist.jpg';
    }
    if (normalized.includes('beat') || normalized.includes('nabila') || normalized.includes('music')) {
        return '/images/showcase/avatar-producer.jpg';
    }
    if (normalized.includes('dev') || normalized.includes('sami')) {
        return '/images/showcase/hero-studio.jpg';
    }

    return resolveCreatorCover(username, explicitCoverUrl);
}
