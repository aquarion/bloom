import { FeedSidebarPanel } from '@/components/feed/FeedSidebarPanel';
import { NavMenuIcon } from '@/components/feed/NavMenuIcon';

// Shown when sequential mode has nothing to play yet, so there's no post to keep
// on screen. FeedChrome needs one to describe, so this brings its own navigation.
export function CaughtUpScreen({
    unreachable,
    panelOpen,
    onTogglePanel,
    onPanelOpenChange,
}: {
    unreachable: boolean;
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
            <FeedSidebarPanel
                open={panelOpen}
                onOpenChange={onPanelOpenChange}
            />
        </>
    );
}
