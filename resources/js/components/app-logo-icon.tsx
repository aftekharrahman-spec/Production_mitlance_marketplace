import { SVGAttributes, useId } from 'react';

/**
 * Official Mitlance geometric M/X interlocking ribbon mark with speed trails and data nodes.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    const uid = useId().replace(/:/g, '');
    const mainGrad = `mitlance-grad-${uid}`;
    const accentGrad = `mitlance-acc-${uid}`;

    return (
        <svg viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" {...props}>
            <defs>
                <linearGradient id={mainGrad} x1="6" y1="43" x2="43" y2="6" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stopColor="#1b6ef3" />
                    <stop offset="52%" stopColor="#00b4ff" />
                    <stop offset="100%" stopColor="#00efc4" />
                </linearGradient>
                <linearGradient id={accentGrad} x1="8" y1="40" x2="42" y2="8" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stopColor="#0f8bff" />
                    <stop offset="100%" stopColor="#00f5d4" />
                </linearGradient>
            </defs>

            {/* Left pillar & upper M chevron */}
            <path
                d="M9 34V10.5C9 9.67 9.67 9 10.5 9H15.8C16.4 9 16.98 9.24 17.4 9.66L24.5 16.75L32.8 8.45V14.2L24.5 22.5L13.5 11.5V30.2L9 34Z"
                fill={`url(#${mainGrad})`}
            />

            {/* Inner left vertical & diagonal */}
            <path d="M15.2 30.8V17.4L22.6 24.8L19.4 28L15.2 23.8V30.8Z" fill={`url(#${accentGrad})`} opacity="0.9" />

            {/* Right pillar & lower M chevron */}
            <path
                d="M39 16.5V37.5C39 38.33 38.33 39 37.5 39H32.2C31.6 39 31.02 38.76 30.6 38.34L24.2 31.95L16.2 39.95V34.2L24.2 26.2L34.5 36.5V21L39 16.5Z"
                fill={`url(#${mainGrad})`}
            />

            {/* Primary diagonal speed slash (bottom-left to top-right) */}
            <path d="M8.8 39.4L39.4 8.8" stroke={`url(#${mainGrad})`} strokeWidth="3.3" strokeLinecap="round" />
            <path d="M12.2 42.2L22.5 31.9M28.2 26.2L42.2 12.2" stroke={`url(#${accentGrad})`} strokeWidth="2.4" strokeLinecap="round" />

            {/* Top-right data nodes */}
            <circle cx="42.5" cy="5.7" r="1.75" fill="#00efc4" />
            <circle cx="44.8" cy="9.4" r="1.4" fill="#00efc4" />
            <circle cx="36.2" cy="6.6" r="1.15" fill="#00d2ff" />

            {/* Bottom-left data nodes */}
            <circle cx="5.6" cy="42.4" r="1.75" fill="#1b6ef3" />
            <circle cx="8.9" cy="45.1" r="1.4" fill="#1b6ef3" />
            <circle cx="4.8" cy="36.8" r="1.15" fill="#00a8ff" />
        </svg>
    );
}
