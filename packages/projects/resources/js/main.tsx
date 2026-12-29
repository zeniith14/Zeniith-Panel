import { MotionConfig } from 'motion/react';
import { createRoot } from 'react-dom/client';
import { ProjectBoard } from './ProjectBoard';

const root = document.getElementById('project-board');

if (root) {
    createRoot(root).render(
        <MotionConfig reducedMotion="user">
            <ProjectBoard url={root.dataset.url!} />
        </MotionConfig>,
    );
}
