/** Chiave di una fase: quelle aperte si configurano, "won" e "lost" sono fisse. */
export type Stage = string;

export interface StageDef {
    id: number;
    key: Stage;
    name: string;
    probability: number;
    kind: 'open' | 'won' | 'lost';
}

export interface Person {
    id: number;
    name: string;
}

export interface Lead {
    id: number;
    company_name: string;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    source: string | null;
    stage: Stage;
    priority: number;
    stage_changed_at: string | null;
    estimated_value: number | null;
    expected_close_date: string | null;
    notes: string | null;
    lost_reason: string | null;
    owner: Person | null;
    customer_url: string | null;
    converted: boolean;
    activities_count: number;
    next_todo: { type: string; summary: string; due_date: string } | null;
}

export interface Duplicate {
    id: number;
    company_name: string;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    converted: boolean;
}

export interface AgendaItem {
    id: number;
    type: string;
    summary: string;
    due_date: string;
    assigned_to: Person | null;
    lead: { id: number; company_name: string; contact_name: string | null; phone: string | null; email: string | null };
}

export interface Activity {
    id: number;
    type: string;
    content: string;
    author: string | null;
    created_at: string;
}

export interface Permissions {
    create: boolean;
    edit: boolean;
    convert: boolean;
    delete: boolean;
    configure: boolean;
    quote: boolean;
    unassigned: boolean;
}

export interface PipelineConfig {
    baseUrl: string;
    userId: number;
    owners: Person[];
    activityTypes: Record<string, string>;
    can: Permissions;
}

export type LeadInput = Record<
    'company_name' | 'contact_name' | 'email' | 'phone' | 'source' | 'estimated_value' | 'expected_close_date' | 'notes' | 'owner_id' | 'priority',
    string
>;

export const isOpen = (lead: Lead): boolean => lead.stage !== 'won' && lead.stage !== 'lost';
