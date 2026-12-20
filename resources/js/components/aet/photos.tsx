/**
 * Real photographs of Mazar-i-Sharif used in place of the drawn aircraft.
 * The files live in public/images/places and are served as plain static images.
 */

/** Every photo we ship, with the alt text a screen reader should announce. */
const PHOTOS = {
    pool: {
        src: '/images/places/blue-mosque-pool.jpg',
        alt: 'The Blue Mosque of Mazar-i-Sharif reflected in its pool',
    },
    square: {
        src: '/images/places/blue-mosque-square.jpg',
        alt: 'The Blue Mosque courtyard and minaret on a clear day',
    },
    tiles: {
        src: '/images/places/blue-mosque-tiles.jpg',
        alt: 'Tiled walls of the Blue Mosque at sunset',
    },
    citadel: {
        src: '/images/places/herat-citadel.jpg',
        alt: 'The ancient citadel of Herat',
    },
    green: {
        src: '/images/places/balkh-green-mosque.jpg',
        alt: 'The Green Mosque of Balkh with its tiled facade',
    },
    musalla: {
        src: '/images/places/herat-musalla.jpg',
        alt: 'The historic courtyard of Herat',
    },
} as const;

export type PhotoName = keyof typeof PHOTOS;

/**
 * A rounded, softly shadowed photo. `className` controls size and position;
 * object-cover keeps the picture from stretching whatever box it is placed in.
 */
export function PlacePhoto({
    name,
    className = '',
}: {
    name: PhotoName;
    className?: string;
}) {
    const photo = PHOTOS[name];

    return (
        <img
            src={photo.src}
            alt={photo.alt}
            loading="lazy"
            className={`rounded-3xl border-4 border-white object-cover shadow-xl shadow-blue-900/15 ${className}`}
        />
    );
}
