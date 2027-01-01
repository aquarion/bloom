import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import type { ToggleTab } from '@/components/toggle-tabs';
import ToggleTabs from '@/components/toggle-tabs';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';

const tabs: ToggleTab<Appearance>[] = [
    { value: 'light', icon: Sun, label: 'Light' },
    { value: 'dark', icon: Moon, label: 'Dark' },
    { value: 'system', icon: Monitor, label: 'System' },
];

export default function AppearanceToggleTab(
    props: Omit<HTMLAttributes<HTMLDivElement>, 'onChange'>,
) {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <ToggleTabs
            label="Theme"
            tabs={tabs}
            value={appearance}
            onChange={updateAppearance}
            {...props}
        />
    );
}
