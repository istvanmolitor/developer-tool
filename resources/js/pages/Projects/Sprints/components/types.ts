/** Shared types for the sprint detail views. */

export type ProjectRef = { id: number; name: string; path?: string };

export type SprintPayload = {
    id: number;
    name: string;
    goal: string | null;
    status: string;
    status_label: string;
    start_date: string | null;
    end_date: string | null;
};

export type StatusCount = { status: string; label: string; count: number };

export type SprintSummary = {
    task_count: number;
    done_count: number;
    done_pct: number;
    status_counts: StatusCount[];
    total_cost: number;
    run_count: number;
};

export type AgentRef = {
    id: number;
    name: string;
    avatar_url: string | null;
};
