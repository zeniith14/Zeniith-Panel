import { AnimatePresence, motion } from 'motion/react';
import { RowButton } from '../shared/ActivityList';
import { formatWhen } from '../shared/dates';
import { FAST } from '../shared/motion';
import { FOCUS } from '../shared/ui';
import type { TimelineItem } from './types';

const initials = (name: string): string =>
    name
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase() ?? '')
        .join('');

export function Timeline({ items, icons, canWrite, onDeleteNote }: { items: TimelineItem[]; icons: Record<string, string>; canWrite: boolean; onDeleteNote: (id: number) => void }) {
    return (
        <ol>
            <AnimatePresence initial={false}>
                {items.map((item) => (
                    <motion.li
                        key={item.key}
                        initial={{ opacity: 0, y: -4 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0 }}
                        transition={FAST}
                        className="group relative flex gap-3 py-2.5 before:absolute before:-bottom-2.5 before:left-4 before:top-11 before:w-px before:bg-ink-200 last:before:hidden"
                    >
                        {item.note_id !== null ? (
                            <span aria-hidden="true" className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-500 text-xs font-semibold text-white">
                                {initials(item.author ?? '?')}
                            </span>
                        ) : (
                            <span aria-hidden="true" className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-ink-100 text-ink-600">
                                <svg viewBox="0 0 24 24" fill="none" className="h-4 w-4">
                                    <path d={icons[item.icon ?? ''] ?? icons.info} stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" />
                                </svg>
                            </span>
                        )}
                        <div className="min-w-0 flex-1 pt-0.5">
                            {item.note_id !== null ? (
                                <p className="text-sm text-ink-700">
                                    <strong className="font-semibold text-ink-900">{item.author ?? 'Utente eliminato'}</strong> ha scritto una nota
                                </p>
                            ) : (
                                <>
                                    <p className="text-sm text-ink-700 [overflow-wrap:anywhere]">
                                        {item.url ? (
                                            <a href={item.url} className={`font-semibold text-ink-900 hover:text-brand-600 hover:underline ${FOCUS}`}>
                                                {item.title}
                                            </a>
                                        ) : (
                                            <strong className="font-semibold text-ink-900">{item.title}</strong>
                                        )}
                                        {item.text && <span className="ml-1.5">{item.text}</span>}
                                    </p>
                                    {item.author && <p className="text-xs text-ink-600">{item.author}</p>}
                                </>
                            )}
                            {item.body && <p className="mt-1.5 whitespace-pre-line rounded-md bg-brand-50 px-3 py-2 text-sm text-ink-800 [overflow-wrap:anywhere]">{item.body}</p>}
                        </div>
                        <div className="flex shrink-0 items-start gap-1 pt-0.5">
                            {canWrite && item.note_id !== null && item.can_delete && <RowButton icon="trash" label="Elimina nota" onClick={() => onDeleteNote(item.note_id!)} />}
                            <time dateTime={item.at} title={new Date(item.at).toLocaleString('it-IT')} className="whitespace-nowrap py-1 text-xs text-ink-600">
                                {formatWhen(item.at)}
                            </time>
                        </div>
                    </motion.li>
                ))}
            </AnimatePresence>
        </ol>
    );
}
