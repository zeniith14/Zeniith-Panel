export type StageCategory = 'open' | 'waiting' | 'done' | 'cancelled';
export type Priority = 'low' | 'medium' | 'high' | 'urgent';
export type MessageKind = 'reply' | 'customer' | 'note' | 'event';
export type QuickFilter = 'mine' | 'unassigned' | 'late';

export interface Option<T = number> {
    id: T;
    name: string;
}

export interface Stage extends Option {
    category: StageCategory;
}

export interface Team extends Option {
    active: boolean;
    members: number[];
}

export interface SlaTarget {
    due_at: string;
    done_at: string | null;
    paused: boolean;
    late: boolean;
}

export interface TicketSummary {
    id: number;
    number: string;
    title: string;
    priority: Priority;
    stage_id: number;
    team_id: number | null;
    type: string | null;
    customer: string | null;
    assignee: Option | null;
    sla: { first_response: SlaTarget | null; resolution: SlaTarget | null };
    next_activity: { summary: string; due_date: string } | null;
    created_at: string;
    updated_at: string;
}

export interface Message {
    id: number;
    kind: MessageKind;
    body: string;
    author: string | null;
    minutes: number | null;
    emailed_to: string | null;
    emailed_from: string | null;
    created_at: string;
    attachments: { id: number; name: string; size: number; url: string }[];
}

export interface Activity {
    id: number;
    type: string;
    summary: string;
    due_date: string;
    assigned_to: string | null;
    completed_at: string | null;
}

export interface WorkOrder {
    id: number;
    code: string;
    title: string;
    status: string;
    scheduled_start: string;
    technician: string | null;
    url: string | null;
}

export interface Ticket extends TicketSummary {
    description: string | null;
    channel: string;
    portal_url: string | null;
    type_id: number | null;
    intervention_mode: string | null;
    customer_id: number | null;
    customer_url: string | null;
    customer_site_id: number | null;
    site_assignment_id: number | null;
    site: string | null;
    service: string | null;
    contracts: { title: string; url: string }[];
    related: { title: string; url: string }[];
    contact_name: string | null;
    contact_email: string | null;
    contact_phone: string | null;
    logged_minutes: number;
    messages: Message[];
    activities: Activity[];
    work_orders: WorkOrder[];
}

/** Cliente come lo restituisce la ricerca, con quanto serve a scegliere sede e servizio. */
export interface CustomerMatch extends Option {
    email: string | null;
    phone: string | null;
    sites: (Option & { services: Option[] })[];
}

export interface Filters {
    q: string;
    filter: QuickFilter | '';
    team_id: string;
    assignee_id: string;
    type_id: string;
    priority: string;
    customer_id: string;
}

export type ListStatus = 'active' | 'closed' | 'all';
export type SortColumn = 'updated_at' | 'created_at' | 'priority' | 'resolution_due_at';

export interface ListPage {
    tickets: TicketSummary[];
    total: number;
    page: number;
    pages: number;
}

export interface HelpdeskConfig {
    baseUrl: string;
    ticketId: number | null;
    userId: number;
    can: { create: boolean; update: boolean; reply: boolean; workOrders: boolean; ai: boolean };
    stages: Stage[];
    teams: Team[];
    types: Option[];
    users: Option[];
    priorities: Option<Priority>[];
    interventionModes: Option<string>[];
    activityTypes: Option<string>[];
    /** Cliente da cui si arriva con ?customer_id=, per mostrarne il nome nel filtro. */
    filterCustomer: Option | null;
}

export const isActive = (stage: Stage | undefined): boolean => stage?.category === 'open' || stage?.category === 'waiting';

export interface AiAnswer {
    status: 'working' | 'done' | 'failed';
    text?: string;
    message?: string;
}
