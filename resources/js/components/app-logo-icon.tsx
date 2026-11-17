import { SVGAttributes } from 'react';

/** Hirely mark: an abstract "H" formed by two connected people/nodes. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" {...props}>
            <path d="M8 6.5a2.5 2.5 0 0 1 5 0V13h6V6.5a2.5 2.5 0 0 1 5 0v19a2.5 2.5 0 0 1-5 0V18h-6v7.5a2.5 2.5 0 0 1-5 0v-19Z" fill="currentColor" />
            <circle cx="16" cy="15.5" r="2.2" fill="currentColor" opacity="0.55" />
        </svg>
    );
}
