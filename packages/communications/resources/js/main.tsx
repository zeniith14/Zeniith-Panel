import { MotionConfig } from 'motion/react';
import { createRoot } from 'react-dom/client';
import { InboxApp } from './InboxApp';
import type { Config } from './types';

const root = document.getElementById('communications-inbox');

if (root) {
    createRoot(root).render(
        <MotionConfig reducedMotion="user">
            <InboxApp config={JSON.parse(root.dataset.config!) as Config} />
        </MotionConfig>,
    );
}
