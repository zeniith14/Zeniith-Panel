import type { Activity } from '../shared/ActivityList';

export interface TimelineItem {
    key: string;
    at: string;
    author: string | null;
    body: string | null;
    note_id: number | null;
    can_delete?: boolean;
    // Solo per gli eventi (note_id nullo).
    icon?: string;
    title?: string;
    text?: string | null;
    url?: string | null;
}

export interface RecordState {
    timeline: TimelineItem[];
    has_more: boolean;
    notes: TimelineItem[];
    notes_count: number;
    activities: Activity[];
}

export interface RecordConfig {
    baseUrl: string;
    canWrite: boolean;
    userId: number;
    users: { id: number; name: string }[];
    activityTypes: Record<string, string>;
    icons: Record<string, string>;
}

export interface ActivityInput {
    type: string;
    summary: string;
    due_date: string;
    assigned_to_id: number | null;
}
