/**
 * Airplane artwork used across the public site, the agency home and the login page.
 *
 * Everything here is drawn with inline SVG, so:
 *  - there is nothing to download (fast, and works offline),
 *  - the pictures stay sharp on every screen size,
 *  - the colours come from the brand palette (light and airy, never dark).
 *
 * The shapes are original drawings, not copies of any airline's livery or photograph.
 */
import { useId } from 'react';
import { cn } from '@/lib/utils';

/**
 * A modern passenger jet seen from the side, flying to the right and climbing slightly.
 *
 * Layers are drawn back to front so the overlaps look natural:
 * far wing -> tail fin -> fuselage -> stripe -> windows -> near wing -> engine.
 */
export function Jetliner({ className }: { className?: string }) {
    // useId gives every copy of the SVG its own gradient ids, so several jets can share a page.
    const id = useId();
    const body = `${id}-body`;
    const wing = `${id}-wing`;

    return (
        <svg
            viewBox="0 0 440 150"
            role="img"
            aria-label="Passenger aircraft in flight"
            className={cn('h-auto w-full', className)}
        >
            <defs>
                {/* White-to-soft-blue shading makes the fuselage look rounded. */}
                <linearGradient id={body} x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor="#ffffff" />
                    <stop offset="0.65" stopColor="#f1f5fb" />
                    <stop offset="1" stopColor="#d6e2f3" />
                </linearGradient>
                {/* The wing is a little darker than the body so it reads as being in front. */}
                <linearGradient id={wing} x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" stopColor="#e8f0fb" />
                    <stop offset="1" stopColor="#b9cde8" />
                </linearGradient>
            </defs>

            {/* Soft shadow under the aircraft. */}
            <ellipse
                cx="225"
                cy="140"
                rx="150"
                ry="6"
                fill="#2563eb"
                opacity="0.1"
            />

            {/* Far wing (the one behind the fuselage). */}
            <path d="M205 62 L168 22 L196 22 L262 62Z" fill="#c4d6ee" />

            {/* Vertical tail fin in brand blue. */}
            <path d="M52 56 L34 10 L72 10 L112 52Z" fill="#2563eb" />
            {/* Small horizontal stabiliser. */}
            <path d="M60 62 L26 40 L50 40 L96 62Z" fill="#c4d6ee" />

            {/* Fuselage: tapered tail on the left, rounded nose on the right. */}
            <path
                d="M24 58 C24 48 54 40 100 40 L330 40 C378 40 412 54 418 70 C412 86 378 98 330 98 L100 98 C54 98 24 82 24 58Z"
                fill={`url(#${body})`}
                stroke="#c9d7ea"
                strokeWidth="1.2"
            />

            {/* Brand-coloured cheat line running along the cabin. */}
            <path
                d="M36 72 L410 74"
                stroke="#2563eb"
                strokeWidth="5"
                strokeLinecap="round"
            />
            <path
                d="M36 80 L396 82"
                stroke="#60a5fa"
                strokeWidth="2.5"
                strokeLinecap="round"
            />

            {/* Cockpit windows. */}
            <path
                d="M366 56 L396 61 L390 68 L362 66Z"
                fill="#60a5fa"
                opacity="0.9"
            />

            {/* A row of cabin windows, generated so the spacing is exact. */}
            {Array.from({ length: 17 }, (_, i) => (
                <rect
                    key={i}
                    x={96 + i * 15}
                    y="54"
                    width="7"
                    height="9"
                    rx="3.5"
                    fill="#93c5fd"
                />
            ))}

            {/* Near wing, swept back, with a blue winglet at the tip. */}
            <path
                d="M212 70 L150 128 L184 128 L296 74Z"
                fill={`url(#${wing})`}
                stroke="#b4c7e2"
                strokeWidth="1"
            />
            <path d="M150 128 L144 112 L158 124Z" fill="#2563eb" />

            {/* Engine hanging under the wing, with a bright intake ring. */}
            <rect
                x="196"
                y="98"
                width="46"
                height="20"
                rx="10"
                fill="#dbe6f5"
                stroke="#b4c7e2"
                strokeWidth="1"
            />
            <ellipse
                cx="240"
                cy="108"
                rx="4.5"
                ry="9"
                fill="#2563eb"
                opacity="0.85"
            />
        </svg>
    );
}

/**
 * Soft cloud made from overlapping circles. Used as decoration behind the aircraft.
 * `opacity` lets each cloud sit at a different depth.
 */
export function Cloud({
    className,
    opacity = 1,
}: {
    className?: string;
    opacity?: number;
}) {
    return (
        <svg
            viewBox="0 0 220 80"
            aria-hidden
            className={cn('h-auto', className)}
            style={{ opacity }}
        >
            {/* Four circles and a flat base give a puffy cloud outline. */}
            <g fill="#ffffff">
                <circle cx="62" cy="46" r="26" />
                <circle cx="104" cy="34" r="32" />
                <circle cx="150" cy="44" r="28" />
                <circle cx="182" cy="52" r="18" />
                <rect x="40" y="46" width="160" height="24" rx="12" />
            </g>
        </svg>
    );
}

/**
 * The full light-blue sky used behind hero sections:
 * a gradient, drifting clouds, a dotted flight path and a few small aircraft icons.
 * It fills its (relatively positioned) parent and ignores the mouse.
 */
export function SkyBackdrop({ className }: { className?: string }) {
    return (
        <div
            aria-hidden
            className={cn(
                'pointer-events-none absolute inset-0 -z-10 overflow-hidden',
                className,
            )}
        >
            {/* Base sky: pale blue at the top fading to white near the content. */}
            <div className="absolute inset-0 bg-gradient-to-b from-[#dcebff] via-[#eef5ff] to-white" />

            {/* A soft sun-like glow behind the aircraft on the right. */}
            <div className="absolute -top-24 right-[-6%] size-[34rem] rounded-full bg-[#93c5fd]/40 blur-3xl" />
            <div className="absolute top-40 left-[-8%] size-[26rem] rounded-full bg-[#bfdbfe]/50 blur-3xl" />

            {/* Clouds at different sizes and depths give the scene a sense of distance. */}
            <Cloud className="absolute top-16 left-[6%] w-56" opacity={0.9} />
            <Cloud className="absolute top-44 right-[30%] w-40" opacity={0.7} />
            <Cloud
                className="absolute right-[4%] bottom-16 w-64"
                opacity={0.95}
            />
            <Cloud
                className="absolute bottom-28 left-[34%] w-48"
                opacity={0.8}
            />

            {/* A dotted flight path sweeping up to the right, like a route on a map. */}
            <svg
                viewBox="0 0 1440 600"
                preserveAspectRatio="xMidYMid slice"
                className="absolute inset-0 size-full"
                fill="none"
            >
                <path
                    d="M-20 520 C360 470 780 330 1240 90"
                    stroke="#2563eb"
                    strokeWidth="2"
                    strokeDasharray="2 12"
                    strokeLinecap="round"
                    opacity="0.35"
                />
                {/* Waypoint dots along the route. */}
                <circle cx="420" cy="450" r="5" fill="#2563eb" opacity="0.5" />
                <circle cx="820" cy="320" r="5" fill="#2563eb" opacity="0.5" />
            </svg>
        </div>
    );
}

/**
 * A rounded aircraft cabin window looking out at clouds and a wing tip.
 * A calm, premium picture that suits a travel brand without needing a photograph.
 */
export function AirplaneWindow({ className }: { className?: string }) {
    const id = useId();
    const sky = `${id}-sky`;
    const clip = `${id}-clip`;

    return (
        <svg
            viewBox="0 0 240 320"
            role="img"
            aria-label="View from an aircraft window"
            className={cn('h-auto w-full', className)}
        >
            <defs>
                {/* The sky seen through the glass: deeper blue at the top, pale near the horizon. */}
                <linearGradient id={sky} x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor="#60a5fa" />
                    <stop offset="0.6" stopColor="#bfdbfe" />
                    <stop offset="1" stopColor="#eff6ff" />
                </linearGradient>
                {/* Everything seen "through" the window is clipped to the glass shape. */}
                <clipPath id={clip}>
                    <rect x="38" y="42" width="164" height="236" rx="82" />
                </clipPath>
            </defs>

            {/* Outer cabin-wall panel and window frame. */}
            <rect
                x="8"
                y="8"
                width="224"
                height="304"
                rx="44"
                fill="#f3f7fd"
                stroke="#dbe5f3"
                strokeWidth="2"
            />
            <rect
                x="24"
                y="28"
                width="192"
                height="264"
                rx="96"
                fill="#e3ecf8"
                stroke="#cdd9ec"
                strokeWidth="2"
            />

            {/* The scene outside, clipped to the glass. */}
            <g clipPath={`url(#${clip})`}>
                <rect
                    x="38"
                    y="42"
                    width="164"
                    height="236"
                    fill={`url(#${sky})`}
                />
                {/* Clouds drifting past. */}
                <g fill="#ffffff" opacity="0.95">
                    <circle cx="80" cy="210" r="30" />
                    <circle cx="124" cy="196" r="38" />
                    <circle cx="170" cy="214" r="30" />
                    <rect x="50" y="214" width="150" height="40" rx="20" />
                </g>
                <g fill="#ffffff" opacity="0.7">
                    <circle cx="70" cy="120" r="16" />
                    <circle cx="94" cy="112" r="20" />
                    <circle cx="120" cy="122" r="14" />
                    <rect x="54" y="122" width="76" height="14" rx="7" />
                </g>
                {/* Wing tip entering from the right, with a blue winglet. */}
                <path
                    d="M202 150 L120 176 L202 186Z"
                    fill="#dbe6f5"
                    stroke="#b4c7e2"
                    strokeWidth="1.5"
                />
                <path d="M202 150 L190 126 L202 134Z" fill="#2563eb" />
            </g>

            {/* A glass highlight to make the window feel like real glass. */}
            <path
                d="M62 80 C62 62 82 52 98 52"
                stroke="#ffffff"
                strokeWidth="5"
                strokeLinecap="round"
                opacity="0.7"
                fill="none"
            />

            {/* The sliding shade handle at the bottom of the frame. */}
            <rect x="96" y="290" width="48" height="8" rx="4" fill="#cdd9ec" />
        </svg>
    );
}
