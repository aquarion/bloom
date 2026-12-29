import { SkipBack } from 'lucide-react';
import { FeedSidebarPanel } from '@/components/feed/FeedSidebarPanel';
import { NavMenuIcon } from '@/components/feed/NavMenuIcon';

// Shown when sequential mode has played everything and is waiting for more.
// FeedChrome needs a post to describe, so this brings the controls that still
// make sense without one.
export function CaughtUpScreen({
    unreachable,
    canGoBack,
    onGoBack,
    panelOpen,
    onTogglePanel,
    onPanelOpenChange,
}: {
    unreachable: boolean;
    canGoBack: boolean;
    onGoBack: () => void;
    panelOpen: boolean;
    onTogglePanel: () => void;
    onPanelOpenChange: (open: boolean) => void;
}) {
    return (
        <>
            <button
                type="button"
                onClick={onTogglePanel}
                className="absolute top-5 left-5 flex h-7 w-7 items-center justify-center rounded-full bg-white/10 text-white/60 hover:bg-white/20 hover:text-white"
                aria-label="Open navigation"
                aria-expanded={panelOpen}
                aria-haspopup="dialog"
            >
                <NavMenuIcon />
            </button>
            <div role="status" className="px-6 text-center">
                {unreachable ? (
                    <p className="text-sm opacity-50">
                        Trying to reach your accounts…
                    </p>
                ) : (
                    <>
                        <p className="text-lg">You&apos;re up to date</p>
                        <p className="mt-1 text-sm opacity-50">
                            New posts will appear here as they arrive.
                        </p>
                    </>
                )}
            </div>
            <button
                type="button"
                onClick={onGoBack}
                disabled={!canGoBack}
                className="absolute right-5 bottom-5 flex h-8 w-8 items-center justify-center rounded-full bg-white/10 text-white/60 hover:bg-white/20 hover:text-white disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-white/10 disabled:hover:text-white/60"
                aria-label="Previous"
            >
                <SkipBack className="h-4 w-4" />
            </button>
            <FeedSidebarPanel
                open={panelOpen}
                onOpenChange={onPanelOpenChange}
            />
        </>
    );
}
