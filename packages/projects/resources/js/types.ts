export interface Task {
    id: number;
    title: string;
    description: string | null;
    comments: { id: number; author: string | null; body: string; at: string }[];
    status: string;
    priority: string;
    parent_id: number | null;
    milestone_id: number | null;
    assignee_id: number | null;
    assignee: string | null;
    start_date: string | null;
    end_date: string | null;
    estimated_hours: number | null;
    logged_hours: number;
    progress: number;
    repeat_unit: string | null;
    repeat_interval: number | null;
    repeat_until: string | null;
    depends_on: number[];
    linked_type: string | null;
    link: { title: string; url: string | null } | null;
}

export interface State {
    canEdit: boolean;
    tasks: Task[];
    milestones: { id: number; name: string; due_date: string | null }[];
    users: { id: number; name: string }[];
    statuses: Record<string, string>;
    priorities: Record<string, string>;
    repeatUnits: Record<string, string>;
    linkTypes: Record<string, string>;
}

/** Le attività in ordine di albero, con la profondità di ciascuna. */
export function tree(tasks: Task[]): { task: Task; depth: number }[] {
    const rows: { task: Task; depth: number }[] = [];
    const walk = (parent: number | null, depth: number) => {
        for (const task of tasks.filter((item) => item.parent_id === parent)) {
            rows.push({ task, depth });
            walk(task.id, depth + 1);
        }
    };
    walk(null, 0);

    return rows;
}

/** Comincia prima che finisca qualcosa da cui dipende. */
export function isEarly(task: Task, tasks: Task[]): boolean {
    return (
        task.start_date !== null &&
        tasks.some((other) => task.depends_on.includes(other.id) && other.end_date !== null && other.end_date >= task.start_date!)
    );
}
