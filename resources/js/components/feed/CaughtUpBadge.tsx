import { BloomSpinner } from '@/components/feed/BloomSpinner';

// Shown over the last post when sequential mode has played everything and is
// waiting for more.
export function CaughtUpBadge({ unreachable }: { unreachable: boolean }) {
    return (
        <div
            role="status"
            className="flex items-center gap-2 rounded-full bg-black/60 py-1.5 pr-3 pl-2 text-xs text-white/70 transition-opacity duration-700 starting:opacity-0"
        >
            <span aria-hidden="true">
                <BloomSpinner className="size-4 animate-[spin_6s_linear_infinite] in-data-reduce-motion:animate-pulse" />
            </span>
            {unreachable
                ? 'Trying to reach your accounts…'
                : "You're up to date"}
        </div>
    );
}
