import type { SVGAttributes } from 'react';

// A2 "Logo": a countdown ring that stops short of twelve, with a dot where the time runs out.
// fill="none" sits on the group, not the svg, because callers put fill-current on the svg itself.
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <g
                fill="none"
                stroke="currentColor"
                strokeWidth="2.25"
                strokeLinecap="round"
                strokeLinejoin="round"
            >
                <path d="M12 4a8 8 0 1 1-6.93 4" />
                <path d="M12 8.5V12l2.75 1.75" />
                <circle
                    cx="8"
                    cy="5.07"
                    r="1.25"
                    fill="currentColor"
                    stroke="none"
                />
            </g>
        </svg>
    );
}
