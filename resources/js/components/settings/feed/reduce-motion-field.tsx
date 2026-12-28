import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ReduceMotionPreference } from '@/hooks/use-reduce-motion';
import type { FeedSettingsFieldProps } from './types';

export default function ReduceMotionField({
    data,
    setData,
    errors,
}: FeedSettingsFieldProps) {
    return (
        <div className="space-y-2">
            <Label htmlFor="reduce_motion">Reduce motion</Label>
            <Select
                value={data.reduce_motion}
                onValueChange={(v) =>
                    setData('reduce_motion', v as ReduceMotionPreference)
                }
            >
                <SelectTrigger id="reduce_motion" className="w-48">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="system">Follow my device</SelectItem>
                    <SelectItem value="on">Always reduce</SelectItem>
                    <SelectItem value="off">Never reduce</SelectItem>
                </SelectContent>
            </Select>
            <p className="text-muted-foreground text-xs">
                Reduced motion fades posts between each other instead of
                tilting, spinning, or flipping in, and keeps animated
                backgrounds still.
            </p>
            {errors.reduce_motion && (
                <p className="text-destructive text-sm">
                    {errors.reduce_motion}
                </p>
            )}
        </div>
    );
}
