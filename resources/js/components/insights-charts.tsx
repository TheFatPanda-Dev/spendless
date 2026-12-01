import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Small SVG charts for the Insights page, drawn in the kit's tokens so they follow
 * light and dark mode: thin marks, a hairline grid, a tooltip on hover.
 */

/** The width of an element, kept up to date as it resizes. */
export function useWidth<T extends HTMLElement>(): [
    React.RefObject<T | null>,
    number,
] {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(0);

    useEffect(() => {
        const element = ref.current;

        if (!element) {
            return;
        }

        setWidth(element.clientWidth);

        const observer = new ResizeObserver(([entry]) =>
            setWidth(Math.round(entry.contentRect.width)),
        );
        observer.observe(element);

        return () => observer.disconnect();
    }, []);

    return [ref, width];
}

/** "€1.2k" style axis labels. */
export function compactMoney(
    amount: number,
    currency: string,
    locale: string,
): string {
    try {
        return new Intl.NumberFormat(locale, {
            style: 'currency',
            currency,
            notation: 'compact',
            maximumFractionDigits:
                amount !== 0 && Math.abs(amount) < 10 ? 1 : 0,
        }).format(amount);
    } catch {
        return String(Math.round(amount));
    }
}

/** A round number just above the largest value, and the grid lines up to it. */
export function niceScale(max: number, steps = 4): number[] {
    if (max <= 0) {
        return [0, 1];
    }

    const raw = max / steps;
    const magnitude = 10 ** Math.floor(Math.log10(raw));
    const step =
        [1, 2, 2.5, 5, 10]
            .map((factor) => factor * magnitude)
            .find((candidate) => candidate >= raw) ?? raw;

    return Array.from(
        { length: Math.ceil(max / step) + 1 },
        (_, index) => index * step,
    );
}

/** The hover card that follows a chart's marks. */
export function ChartTooltip({
    x,
    y,
    width,
    children,
}: {
    x: number;
    y: number;
    width: number;
    children: ReactNode;
}) {
    const flip = x > width * 0.62;

    return (
        <div
            role="status"
            className="pointer-events-none absolute z-10 min-w-36 rounded-xl border border-border bg-popover px-3 py-2 text-sm text-popover-foreground shadow-[0_8px_24px_-12px_rgb(0_0_0/0.35)]"
            style={{
                left: flip ? undefined : x + 12,
                right: flip ? width - x + 12 : undefined,
                top: Math.max(y - 12, 0),
            }}
        >
            {children}
        </div>
    );
}

export function TooltipRow({
    color,
    label,
    value,
    dashed = false,
}: {
    color?: string;
    label: string;
    value: string;
    dashed?: boolean;
}) {
    return (
        <div className="flex items-center justify-between gap-4">
            <span className="flex items-center gap-2 text-muted-foreground">
                {color ? (
                    <span
                        className={cn(
                            'inline-block w-3 shrink-0',
                            dashed
                                ? 'border-t-2 border-dashed'
                                : 'h-2.5 rounded-[3px]',
                        )}
                        style={
                            dashed
                                ? { borderColor: color }
                                : { backgroundColor: color }
                        }
                        aria-hidden
                    />
                ) : null}
                {label}
            </span>
            <span className="text-foreground amount">{value}</span>
        </div>
    );
}

/** One legend entry: a swatch (or a dashed line) and its name. */
export function LegendKey({
    color,
    label,
    dashed = false,
}: {
    color: string;
    label: string;
    dashed?: boolean;
}) {
    return (
        <span className="inline-flex items-center gap-2 text-sm text-muted-foreground">
            {dashed ? (
                <span
                    className="inline-block w-4 border-t-2 border-dashed"
                    style={{ borderColor: color }}
                    aria-hidden
                />
            ) : (
                <span
                    className="inline-block size-2.5 rounded-[3px]"
                    style={{ backgroundColor: color }}
                    aria-hidden
                />
            )}
            {label}
        </span>
    );
}

/**
 * A donut of parts of a whole. The centre shows the total, or the hovered part.
 */
export function Donut({
    parts,
    active,
    onActive,
    centre,
    size = 220,
}: {
    parts: Array<{ key: string; amount: number; color: string; label: string }>;
    active: string | null;
    onActive: (key: string | null) => void;
    centre: ReactNode;
    size?: number;
}) {
    const stroke = size * 0.12;
    const radius = (size - stroke * 1.4) / 2;
    const circumference = 2 * Math.PI * radius;
    const total = parts.reduce(
        (sum, part) => sum + Math.max(part.amount, 0),
        0,
    );
    const gap = parts.length > 1 ? 3 : 0;
    let offset = 0;

    return (
        <div
            className="relative mx-auto aspect-square w-full"
            style={{ maxWidth: size }}
        >
            <svg
                viewBox={`0 0 ${size} ${size}`}
                className="size-full -rotate-90"
                role="img"
                aria-label={parts.map((part) => part.label).join(', ')}
                onMouseLeave={() => onActive(null)}
            >
                {total <= 0 ? (
                    <circle
                        cx={size / 2}
                        cy={size / 2}
                        r={radius}
                        fill="none"
                        stroke="var(--muted)"
                        strokeWidth={stroke}
                    />
                ) : (
                    parts.map((part) => {
                        const length =
                            (Math.max(part.amount, 0) / total) * circumference;
                        const drawn = Math.max(length - gap, 1.5);
                        const dashOffset = -offset;
                        offset += length;
                        const isActive = active === part.key;
                        const dimmed = active !== null && !isActive;

                        return (
                            <circle
                                key={part.key}
                                cx={size / 2}
                                cy={size / 2}
                                r={radius}
                                fill="none"
                                stroke={part.color}
                                strokeWidth={isActive ? stroke * 1.3 : stroke}
                                strokeDasharray={`${drawn} ${circumference - drawn}`}
                                strokeDashoffset={dashOffset}
                                opacity={dimmed ? 0.35 : 1}
                                className="cursor-pointer transition-[stroke-width,opacity] duration-150 outline-none focus:outline-none"
                                onMouseEnter={() => onActive(part.key)}
                                onFocus={() => onActive(part.key)}
                                onBlur={() => onActive(null)}
                                tabIndex={0}
                            >
                                <title>{part.label}</title>
                            </circle>
                        );
                    })
                )}
            </svg>
            <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-[18%] text-center">
                {centre}
            </div>
        </div>
    );
}

type LinePoint = { x: number; label: string; values: Array<number | null> };

/**
 * Running totals over the days of a month. Series share one y-axis; the first is drawn
 * solid, the others dashed and quieter.
 */
export function LineChart({
    points,
    series,
    formatAxis,
    formatValue,
    height = 240,
}: {
    points: LinePoint[];
    series: Array<{ name: string; color: string; dashed?: boolean }>;
    formatAxis: (value: number) => string;
    formatValue: (value: number) => string;
    height?: number;
}) {
    const [ref, width] = useWidth<HTMLDivElement>();
    const [hover, setHover] = useState<number | null>(null);
    const left = 56;
    const right = 12;
    const top = 12;
    const bottom = 28;
    const max = Math.max(
        0,
        ...points.flatMap((point) => point.values.map((value) => value ?? 0)),
    );
    const ticks = niceScale(max);
    const top_ = ticks[ticks.length - 1] || 1;
    const plotWidth = Math.max(width - left - right, 1);
    const plotHeight = height - top - bottom;
    const lastX = points.length > 1 ? points.length - 1 : 1;
    const x = (index: number) => left + (index / lastX) * plotWidth;
    const y = (value: number) => top + plotHeight - (value / top_) * plotHeight;
    const labelEvery = Math.max(
        1,
        Math.ceil(points.length / Math.max(Math.floor(plotWidth / 56), 1)),
    );

    const path = (seriesIndex: number): string => {
        let d = '';
        let pen = false;

        points.forEach((point, index) => {
            const value = point.values[seriesIndex];

            if (value === null || value === undefined) {
                pen = false;

                return;
            }

            d += `${pen ? 'L' : 'M'}${x(index).toFixed(1)},${y(value).toFixed(1)}`;
            pen = true;
        });

        return d;
    };

    const onMove = (event: React.PointerEvent<SVGSVGElement>): void => {
        const box = event.currentTarget.getBoundingClientRect();
        const relative = event.clientX - box.left - left;
        const index = Math.round((relative / plotWidth) * lastX);
        setHover(Math.min(Math.max(index, 0), points.length - 1));
    };

    const hovered = hover !== null ? points[hover] : null;

    return (
        <div ref={ref} className="relative w-full" style={{ height }}>
            {width > 0 ? (
                <svg
                    width={width}
                    height={height}
                    className="block touch-pan-y"
                    onPointerMove={onMove}
                    onPointerDown={onMove}
                    onPointerLeave={() => setHover(null)}
                    role="img"
                    aria-label={series.map((item) => item.name).join(' and ')}
                >
                    {ticks.map((tick) => (
                        <g key={tick}>
                            <line
                                x1={left}
                                x2={width - right}
                                y1={y(tick)}
                                y2={y(tick)}
                                stroke="var(--border)"
                                strokeWidth={1}
                            />
                            <text
                                x={left - 8}
                                y={y(tick)}
                                dy="0.32em"
                                textAnchor="end"
                                className="fill-muted-foreground text-xs amount"
                            >
                                {formatAxis(tick)}
                            </text>
                        </g>
                    ))}
                    {points.map((point, index) =>
                        index % labelEvery === 0 ||
                        index === points.length - 1 ? (
                            <text
                                key={point.x}
                                x={x(index)}
                                y={height - 8}
                                textAnchor={
                                    index === 0
                                        ? 'start'
                                        : index === points.length - 1
                                          ? 'end'
                                          : 'middle'
                                }
                                className="fill-muted-foreground text-xs amount"
                            >
                                {point.x}
                            </text>
                        ) : null,
                    )}
                    {series
                        .map((item, index) => ({ item, index }))
                        .reverse()
                        .map(({ item, index }) => (
                            <path
                                key={item.name}
                                d={path(index)}
                                fill="none"
                                stroke={item.color}
                                strokeWidth={2}
                                strokeLinejoin="round"
                                strokeLinecap="round"
                                strokeDasharray={
                                    item.dashed ? '5 5' : undefined
                                }
                            />
                        ))}
                    {hovered && hover !== null ? (
                        <g>
                            <line
                                x1={x(hover)}
                                x2={x(hover)}
                                y1={top}
                                y2={top + plotHeight}
                                stroke="var(--control)"
                                strokeWidth={1}
                            />
                            {series.map((item, index) => {
                                const value = hovered.values[index];

                                return value === null ||
                                    value === undefined ? null : (
                                    <circle
                                        key={item.name}
                                        cx={x(hover)}
                                        cy={y(value)}
                                        r={4.5}
                                        fill={item.color}
                                        stroke="var(--card)"
                                        strokeWidth={2}
                                    />
                                );
                            })}
                        </g>
                    ) : null}
                </svg>
            ) : null}
            {hovered && hover !== null ? (
                <ChartTooltip x={x(hover)} y={top} width={width}>
                    <p className="mb-1 font-medium text-foreground">
                        {hovered.label}
                    </p>
                    {series.map((item, index) => {
                        const value = hovered.values[index];

                        return value === null || value === undefined ? null : (
                            <TooltipRow
                                key={item.name}
                                color={item.color}
                                dashed={item.dashed}
                                label={item.name}
                                value={formatValue(value)}
                            />
                        );
                    })}
                </ChartTooltip>
            ) : null}
        </div>
    );
}

/**
 * Bars per group (months, weekdays) on one y-axis, side by side when there is more
 * than one series.
 */
export function BarChart({
    groups,
    series,
    formatAxis,
    formatValue,
    highlight,
    height = 240,
    detail,
}: {
    groups: Array<{
        key: string;
        label: string;
        title: string;
        values: number[];
    }>;
    series: Array<{ name: string; color: string }>;
    formatAxis: (value: number) => string;
    formatValue: (value: number) => string;
    /** The group to keep at full strength (e.g. the month shown). */
    highlight?: string;
    height?: number;
    /** Extra lines for a group's tooltip. */
    detail?: (groupIndex: number) => ReactNode;
}) {
    const [ref, width] = useWidth<HTMLDivElement>();
    const [hover, setHover] = useState<number | null>(null);
    const left = 56;
    const right = 8;
    const top = 12;
    const bottom = 28;
    const max = Math.max(0, ...groups.flatMap((group) => group.values));
    const ticks = niceScale(max);
    const top_ = ticks[ticks.length - 1] || 1;
    const plotWidth = Math.max(width - left - right, 1);
    const plotHeight = height - top - bottom;
    const band = plotWidth / Math.max(groups.length, 1);
    const inner = Math.min(band * 0.64, series.length * 28);
    const barGap = 2;
    const barWidth = Math.max(
        (inner - barGap * (series.length - 1)) / series.length,
        3,
    );
    const y = (value: number) =>
        top + plotHeight - (Math.max(value, 0) / top_) * plotHeight;

    return (
        <div ref={ref} className="relative w-full" style={{ height }}>
            {width > 0 ? (
                <svg
                    width={width}
                    height={height}
                    className="block"
                    onPointerLeave={() => setHover(null)}
                    role="img"
                    aria-label={groups
                        .map(
                            (group) =>
                                `${group.title}: ${group.values.map((value, index) => `${series[index]?.name} ${formatValue(value)}`).join(', ')}`,
                        )
                        .join('; ')}
                >
                    {ticks.map((tick) => (
                        <g key={tick}>
                            <line
                                x1={left}
                                x2={width - right}
                                y1={y(tick)}
                                y2={y(tick)}
                                stroke="var(--border)"
                                strokeWidth={1}
                            />
                            <text
                                x={left - 8}
                                y={y(tick)}
                                dy="0.32em"
                                textAnchor="end"
                                className="fill-muted-foreground text-xs amount"
                            >
                                {formatAxis(tick)}
                            </text>
                        </g>
                    ))}
                    {groups.map((group, groupIndex) => {
                        const start =
                            left + band * groupIndex + (band - inner) / 2;
                        const quiet =
                            (highlight !== undefined &&
                                group.key !== highlight &&
                                hover === null) ||
                            (hover !== null && hover !== groupIndex);

                        return (
                            <g
                                key={group.key}
                                onPointerEnter={() => setHover(groupIndex)}
                                onPointerDown={() => setHover(groupIndex)}
                            >
                                <rect
                                    x={left + band * groupIndex}
                                    y={top}
                                    width={band}
                                    height={plotHeight + bottom}
                                    fill={
                                        hover === groupIndex
                                            ? 'var(--muted)'
                                            : 'transparent'
                                    }
                                    opacity={0.6}
                                />
                                {group.values.map((value, index) => {
                                    const barHeight = Math.max(
                                        top + plotHeight - y(value),
                                        value > 0 ? 2 : 0,
                                    );
                                    const radius = Math.min(
                                        4,
                                        barWidth / 2,
                                        barHeight,
                                    );

                                    return barHeight > 0 ? (
                                        <path
                                            key={series[index]?.name ?? index}
                                            d={roundedTop(
                                                start +
                                                    index * (barWidth + barGap),
                                                top + plotHeight - barHeight,
                                                barWidth,
                                                barHeight,
                                                radius,
                                            )}
                                            fill={series[index]?.color}
                                            opacity={quiet ? 0.45 : 1}
                                            className="transition-opacity duration-150"
                                        />
                                    ) : null;
                                })}
                                <text
                                    x={left + band * groupIndex + band / 2}
                                    y={height - 8}
                                    textAnchor="middle"
                                    className={cn(
                                        'text-xs',
                                        group.key === highlight
                                            ? 'fill-foreground font-medium'
                                            : 'fill-muted-foreground',
                                    )}
                                >
                                    {group.label}
                                </text>
                            </g>
                        );
                    })}
                </svg>
            ) : null}
            {hover !== null && groups[hover] ? (
                <ChartTooltip
                    x={left + band * hover + band / 2}
                    y={top}
                    width={width}
                >
                    <p className="mb-1 font-medium text-foreground">
                        {groups[hover].title}
                    </p>
                    {series.map((item, index) => (
                        <TooltipRow
                            key={item.name}
                            color={series.length > 1 ? item.color : undefined}
                            label={item.name}
                            value={formatValue(
                                groups[hover].values[index] ?? 0,
                            )}
                        />
                    ))}
                    {detail ? detail(hover) : null}
                </ChartTooltip>
            ) : null}
        </div>
    );
}

/** A bar shape with rounded top corners, anchored square on the baseline. */
function roundedTop(
    x: number,
    y: number,
    width: number,
    height: number,
    radius: number,
): string {
    return [
        `M${x},${y + height}`,
        `V${y + radius}`,
        `Q${x},${y} ${x + radius},${y}`,
        `H${x + width - radius}`,
        `Q${x + width},${y} ${x + width},${y + radius}`,
        `V${y + height}`,
        'Z',
    ].join(' ');
}
