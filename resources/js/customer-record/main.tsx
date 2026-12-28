import { MotionConfig } from 'motion/react';
import { createRoot } from 'react-dom/client';
import { CustomerRecord } from './CustomerRecord';
import type { RecordConfig } from './types';

const root = document.getElementById('customer-record');

if (root) {
    createRoot(root).render(
        <MotionConfig reducedMotion="user">
            <CustomerRecord config={JSON.parse(root.dataset.config!) as RecordConfig} />
        </MotionConfig>,
    );
}
