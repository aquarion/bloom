import type { CwCategory } from '@/types/post';

export type ContentBehavior = 'skip' | 'blur' | 'show';

export interface FeedPreferences {
    max_age_days: number | null;
    mute_words: string[];
    cw_behavior: ContentBehavior;
    sensitive_media_behavior: ContentBehavior;
    cw_label_whitelist: CwCategory[];
    cw_author_whitelist: string[];
    /** Null until the user chooses, which means following their device's setting. */
    reduce_motion: boolean | null;
}
