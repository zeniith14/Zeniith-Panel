import { createContext, useContext } from 'react';
import type { Stage, StageDef } from './types';

const OPEN_FILLS = ['bg-ink-400', 'bg-brand-500', 'bg-warning-400', 'bg-brand-300', 'bg-ink-600'];

export function describeStages(stages: StageDef[]) {
    const open = stages.filter((stage) => stage.kind === 'open');
    const find = (key: Stage) => stages.find((stage) => stage.key === key);

    return {
        all: stages,
        open,
        label: (key: Stage): string => find(key)?.name ?? key,
        probability: (key: Stage): number => find(key)?.probability ?? 0,
        order: (key: Stage): number => stages.findIndex((stage) => stage.key === key),
        fill: (key: Stage): string => {
            if (key === 'won') return 'bg-success-500';
            if (key === 'lost') return 'bg-critical-400';

            return OPEN_FILLS[Math.max(0, open.findIndex((stage) => stage.key === key)) % OPEN_FILLS.length];
        },
    };
}

export type Stages = ReturnType<typeof describeStages>;

export const StagesContext = createContext<Stages>(describeStages([]));

export const useStages = (): Stages => useContext(StagesContext);
