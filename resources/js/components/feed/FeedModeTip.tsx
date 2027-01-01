import { HelpBubble } from '@/components/feed/HelpBubble';
import { useFeedModeTip } from '@/hooks/useFeedModeTip';
import type { FeedMode } from '@/types/feed';

const MODE_TIPS: Record<FeedMode, { name: string; description: string }> = {
    standard: {
        name: 'Loop recent',
        description:
            'plays recent posts from all your accounts, then starts again.',
    },
    sequential: {
        name: 'Keep up',
        description:
            'plays recent posts in order, then new ones as they arrive.',
    },
};

// Says what a mode does when you switch to it. The menu only has room for names.
export function FeedModeTip({
    mode,
    savedMode,
}: {
    mode: FeedMode;
    savedMode: FeedMode | null;
}) {
    const { visible, dismiss } = useFeedModeTip(mode, savedMode);
    const { name, description } = MODE_TIPS[mode];

    return (
        <div className="pointer-events-none fixed inset-x-4 top-16 z-30 flex justify-center">
            <HelpBubble open={visible} onDismiss={dismiss}>
                <strong className="font-semibold">{name}:</strong> {description}
            </HelpBubble>
        </div>
    );
}
