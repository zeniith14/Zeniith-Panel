export interface CannedResponse {
    id: number;
    shortcut: string;
    title: string;
    body: string;
}

export interface Config {
    url: string;
    open: number | null;
    canReply: boolean;
    currentUser?: string;
    channels: Record<string, string>;
    statuses: Record<string, string>;
    users: { id: number; name: string }[];
    cannedResponses?: CannedResponse[];
}

export interface Summary {
    id: number;
    channel: string;
    subject: string;
    status: string;
    contact: string | null;
    customer: string | null;
    assignee: string | null;
    unread: boolean;
    at: string | null;
}

export interface Conversation extends Summary {
    address: string | null;
    assignee_id: number | null;
    customer_url: string | null;
    can_answer: boolean;
    ticket: number | null;
    can_open_ticket: boolean;
    messages: {
        id: number;
        channel: string;
        direction: 'inbound' | 'outbound' | 'internal';
        body: string;
        author: string | null;
        delivery: string;
        error: string | null;
        at: string;
    }[];
}
