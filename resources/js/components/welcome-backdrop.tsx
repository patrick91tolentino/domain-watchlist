const LINE_WIDTH = 2400;
const LINE_HEIGHT = 160;
const LINE_STEP = 24;

const STRIP_WIDTH = 2400;
const DAY_PITCH = 8;
const DAYS_PER_WEEK = 7;
const STRIP_HEIGHT = 28;

const WASH_ID = 'welcome-backdrop-wash';

// Fixed expiry markers: the pattern must not change between renders (A2, "Landing page").
const MARKER_DAYS = new Set([19, 61, 88, 131, 170, 214, 247, 286]);

function round(value: number): number {
    return Math.round(value * 10) / 10;
}

function lineY(index: number): number {
    return 70 + 14 * Math.sin(index / 9) + 6 * Math.sin(index / 3.3 + 1.1);
}

const LINE_POINTS = Array.from(
    { length: LINE_WIDTH / LINE_STEP + 1 },
    (_, index) => `${index * LINE_STEP} ${round(lineY(index))}`,
);

const LINE = `M${LINE_POINTS.join(' L')}`;
const AREA = `${LINE} L${LINE_WIDTH} ${LINE_HEIGHT} L0 ${LINE_HEIGHT} Z`;

type Tick = { x: number; height: number; tint: string; marker: boolean };

function tick(day: number): Tick {
    const x = day * DAY_PITCH;

    if (MARKER_DAYS.has(day)) {
        return { x, height: 22, tint: 'fill-brand-ring', marker: true };
    }

    return day % DAYS_PER_WEEK === 0
        ? { x, height: 14, tint: 'fill-line-strong', marker: false }
        : { x, height: 8, tint: 'fill-line', marker: false };
}

const TICKS = Array.from({ length: STRIP_WIDTH / DAY_PITCH }, (_, day) =>
    tick(day),
);

// Decoration only: brand and neutral tints, never a status colour, so it can't be read as a status.
export default function WelcomeBackdrop() {
    return (
        <div
            aria-hidden="true"
            className="pointer-events-none relative h-44 shrink-0 [mask-image:linear-gradient(to_right,transparent,black_18%,black_82%,transparent)] select-none sm:h-56 lg:h-64"
        >
            <svg
                className="absolute inset-x-0 top-0 h-[calc(100%-3rem)] w-full"
                viewBox={`0 0 ${LINE_WIDTH} ${LINE_HEIGHT}`}
                preserveAspectRatio="xMidYMax slice"
            >
                <defs>
                    <linearGradient id={WASH_ID} x1="0" y1="0" x2="0" y2="1">
                        <stop
                            offset="0"
                            stopOpacity="0.08"
                            className="[stop-color:var(--color-brand)]"
                        />
                        <stop
                            offset="1"
                            stopOpacity="0"
                            className="[stop-color:var(--color-brand)]"
                        />
                    </linearGradient>
                </defs>
                <path d={AREA} fill={`url(#${WASH_ID})`} />
                <path
                    d={LINE}
                    className="fill-none stroke-brand/40"
                    strokeWidth="1.5"
                    strokeLinejoin="round"
                    vectorEffect="non-scaling-stroke"
                />
            </svg>
            <svg
                className="absolute inset-x-0 bottom-6 h-7 w-full"
                viewBox={`0 0 ${STRIP_WIDTH} ${STRIP_HEIGHT}`}
                preserveAspectRatio="xMidYMax slice"
            >
                {TICKS.map((day) => (
                    <g key={day.x}>
                        <rect
                            x={day.x}
                            y={STRIP_HEIGHT - day.height}
                            width="2"
                            height={day.height}
                            rx="1"
                            className={day.tint}
                        />
                        {day.marker && (
                            <circle
                                cx={day.x + 1}
                                cy="2.5"
                                r="2.5"
                                className="fill-brand/30"
                            />
                        )}
                    </g>
                ))}
            </svg>
        </div>
    );
}
