export type Stage = 'new' | 'qualified' | 'proposal' | 'won' | 'lost';

export interface Lead {
    id: number;
    company_name: string;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    source: string | null;
    stage: Stage;
    stage_changed_at: string | null;
    estimated_value: number | null;
    expected_close_date: string | null;
    notes: string | null;
    lost_reason: string | null;
    owner: { id: number; name: string } | null;
    customer_url: string | null;
    activities_count: number;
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
}

export interface PipelineConfig {
    baseUrl: string;
    can: Permissions;
}

export type LeadInput = Record<
    'company_name' | 'contact_name' | 'email' | 'phone' | 'source' | 'estimated_value' | 'expected_close_date' | 'notes',
    string
>;

export const OPEN_STAGES: Stage[] = ['new', 'qualified', 'proposal'];
export const STAGES: Stage[] = [...OPEN_STAGES, 'won', 'lost'];

export const STAGE_LABEL: Record<Stage, string> = {
    new: 'Nuovo',
    qualified: 'Qualificato',
    proposal: 'Proposta',
    won: 'Vinto',
    lost: 'Perso',
};

export const STAGE_FILL: Record<Stage, string> = {
    new: 'bg-ink-400',
    qualified: 'bg-brand-500',
    proposal: 'bg-warning-400',
    won: 'bg-success-500',
    lost: 'bg-critical-400',
};

export const isOpen = (lead: Lead): boolean => OPEN_STAGES.includes(lead.stage);
