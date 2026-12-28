import { MotionConfig } from 'motion/react';
import { createRoot } from 'react-dom/client';
import { HelpdeskApp } from './HelpdeskApp';
import type { HelpdeskConfig } from './types';

const root = document.getElementById('helpdesk');

if (root) {
    createRoot(root).render(
        <MotionConfig reducedMotion="user">
            <HelpdeskApp config={JSON.parse(root.dataset.config!) as HelpdeskConfig} />
        </MotionConfig>,
    );
}
