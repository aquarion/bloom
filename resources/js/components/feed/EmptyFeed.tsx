import { AccountFailureBanner } from '@/components/feed/AccountFailureBanner';
import { BloomSpinner } from '@/components/feed/BloomSpinner';
import { CaughtUpScreen } from '@/components/feed/CaughtUpScreen';

// What the feed shows when there's no post to put on screen.
export function EmptyFeed({
    waitsForPosts,
    loadedAccounts,
    totalAccounts,
    failedAccounts,
    panelOpen,
    onTogglePanel,
    onPanelOpenChange,
}: {
    waitsForPosts: boolean;
    loadedAccounts: number;
    totalAccounts: number;
    failedAccounts: number;
    panelOpen: boolean;
    onTogglePanel: () => void;
    onPanelOpenChange: (open: boolean) => void;
}) {
    // Still waiting on one or more accounts' initial fetch — show real
    // progress rather than an indefinite spinner. Once every account has
    // reported in with nothing to show, this is a genuinely empty feed.
    if (totalAccounts > 0 && loadedAccounts < totalAccounts) {
        return (
            <div className="relative flex h-screen w-screen flex-col items-center justify-center gap-4 bg-black text-white">
                <AccountFailureBanner failedAccounts={failedAccounts} />
                <BloomSpinner className="size-8 text-white/70" />
                <p className="text-sm opacity-50">
                    Loading posts… ({loadedAccounts} of {totalAccounts})
                </p>
            </div>
        );
    }

    return (
        <div className="relative flex h-screen w-screen items-center justify-center bg-black text-white">
            <AccountFailureBanner failedAccounts={failedAccounts} />
            {waitsForPosts && totalAccounts > 0 ? (
                <CaughtUpScreen
                    unreachable={failedAccounts === totalAccounts}
                    panelOpen={panelOpen}
                    onTogglePanel={onTogglePanel}
                    onPanelOpenChange={onPanelOpenChange}
                />
            ) : (
                <p className="text-sm opacity-50">
                    No posts — connect an account under Accounts.
                </p>
            )}
        </div>
    );
}
