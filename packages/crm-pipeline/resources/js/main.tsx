import { MotionConfig } from 'motion/react';
import { createRoot } from 'react-dom/client';
import { PipelineApp } from './PipelineApp';
import type { PipelineConfig } from './types';

const root = document.getElementById('crm-pipeline');

if (root) {
    createRoot(root).render(
        <MotionConfig reducedMotion="user">
            <PipelineApp config={JSON.parse(root.dataset.config!) as PipelineConfig} />
        </MotionConfig>,
    );
}
