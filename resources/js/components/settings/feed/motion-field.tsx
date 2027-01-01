import { Image, Monitor, Send } from 'lucide-react';
import type { ToggleTab } from '@/components/toggle-tabs';
import ToggleTabs from '@/components/toggle-tabs';
import { Label } from '@/components/ui/label';
import { usePrefersReducedMotion } from '@/hooks/usePrefersReducedMotion';
import type { FeedPreferences } from '@/types/preferences';
import type { FeedSettingsFieldProps } from './types';

type Motion = 'low' | 'high' | 'system';

const tabs: ToggleTab<Motion>[] = [
    { value: 'low', icon: Image, label: 'Low' },
    { value: 'high', icon: Send, label: 'High' },
    { value: 'system', icon: Monitor, label: 'System' },
];

const reduceMotionFor: Record<Motion, FeedPreferences['reduce_motion']> = {
    low: true,
    high: false,
    system: null,
};

function motionFor(reduceMotion: FeedPreferences['reduce_motion']): Motion {
    if (reduceMotion === null) {
        return 'system';
    }

    return reduceMotion ? 'low' : 'high';
}

export default function MotionField({ data, setData }: FeedSettingsFieldProps) {
    const deviceReducesMotion = usePrefersReducedMotion();
    const motion = motionFor(data.reduce_motion);

    const descriptions: Record<Motion, string> = {
        low: 'Posts fade between each other, and animated backgrounds and avatars stay still.',
        high: 'Posts tilt, spin and flip in, and backgrounds and avatars can be animated.',
        system: `Follows your device's setting, which is ${deviceReducesMotion ? 'Low' : 'High'} at the moment.`,
    };

    return (
        <div className="space-y-2">
            <Label asChild>
                <span>Motion</span>
            </Label>
            <div>
                <ToggleTabs
                    label="Motion"
                    tabs={tabs}
                    value={motion}
                    onChange={(next) =>
                        setData('reduce_motion', reduceMotionFor[next])
                    }
                />
            </div>
            <p className="text-muted-foreground text-xs">
                {descriptions[motion]}
            </p>
        </div>
    );
}
