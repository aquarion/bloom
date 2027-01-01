import type { LucideIcon } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export interface ToggleTab<Value extends string> {
    value: Value;
    icon: LucideIcon;
    label: string;
}

interface ToggleTabsProps<Value extends string>
    extends Omit<HTMLAttributes<HTMLDivElement>, 'onChange'> {
    /** Names the group for screen readers. */
    label: string;
    tabs: ToggleTab<Value>[];
    value: Value;
    onChange: (value: Value) => void;
}

/** A row of icon buttons for picking one of a few options. */
export default function ToggleTabs<Value extends string>({
    label: groupLabel,
    tabs,
    value: selected,
    onChange,
    className,
    ...props
}: ToggleTabsProps<Value>) {
    return (
        // biome-ignore lint/a11y/useSemanticElements: a set of toggle buttons, not form fields
        <div
            role="group"
            aria-label={groupLabel}
            className={cn(
                'inline-flex gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800',
                className,
            )}
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label }) => (
                <button
                    key={value}
                    type="button"
                    aria-pressed={selected === value}
                    onClick={() => onChange(value)}
                    className={cn(
                        'flex items-center rounded-md px-3.5 py-1.5 transition-colors',
                        selected === value
                            ? 'bg-white shadow-xs dark:bg-neutral-700 dark:text-neutral-100'
                            : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                    )}
                >
                    <Icon className="-ml-1 h-4 w-4" />
                    <span className="ml-1.5 text-sm">{label}</span>
                </button>
            ))}
        </div>
    );
}
