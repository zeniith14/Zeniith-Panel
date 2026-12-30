import { useState, type FormEvent } from 'react';
import { ApiError, type Api } from './api';
import { useStages } from './stages';
import type { Lead, StageDef } from './types';
import { Button, FIELD, Icon, Overlay } from './ui';

interface Props {
    api: Api;
    leads: Lead[];
    onChange: (stages: StageDef[], moved: boolean) => void;
    onClose: () => void;
}

/** Le fasi di vendita: nomi, probabilità e ordine. */
export function StageSettings({ api, leads, onChange, onClose }: Props) {
    const stages = useStages();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [removing, setRemoving] = useState<number | null>(null);

    const run = async (request: () => Promise<StageDef[]>, moved = false): Promise<boolean> => {
        setBusy(true);
        setError(null);
        try {
            onChange(await request(), moved);

            return true;
        } catch (cause) {
            const failure = cause as ApiError;
            setError(Object.values(failure.fields)[0]?.[0] ?? failure.message);

            return false;
        } finally {
            setBusy(false);
        }
    };

    const read = (form: HTMLFormElement) => {
        const data = new FormData(form);

        return { name: String(data.get('name')).trim(), probability: Number(data.get('probability') ?? 0) };
    };

    const move = (index: number, step: number) => {
        const ids = stages.open.map((stage) => stage.id);
        [ids[index], ids[index + step]] = [ids[index + step], ids[index]];
        void run(() => api.orderStages(ids));
    };

    const add = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = event.currentTarget;
        if (await run(() => api.addStage(read(form)))) form.reset();
    };

    const row = (stage: StageDef, index: number) => {
        const open = stage.kind === 'open';
        const count = leads.filter((lead) => lead.stage === stage.key).length;

        return (
            <li key={stage.id} className="py-2">
                <form
                    // La chiave cambia dopo un salvataggio, così i campi ripartono dai valori del server.
                    key={`${stage.name}-${stage.probability}`}
                    onSubmit={(event) => {
                        event.preventDefault();
                        const form = event.currentTarget;
                        void run(() => api.saveStage(stage.id, read(form)));
                    }}
                    className="flex items-center gap-2"
                >
                    <input name="name" defaultValue={stage.name} required maxLength={60} aria-label={`Nome della fase ${stage.name}`} className={`${FIELD} min-w-0 flex-1`} />
                    {open ? (
                        <label className="flex items-center gap-1 text-xs text-ink-600">
                            <input name="probability" type="number" min={0} max={100} required defaultValue={stage.probability} aria-label={`Probabilità di ${stage.name}`} className={`${FIELD} w-20`} />%
                        </label>
                    ) : (
                        <input type="hidden" name="probability" value={stage.probability} />
                    )}
                    <Button type="submit" disabled={busy}>Salva</Button>
                </form>
                {open && (
                    <div className="mt-1 flex items-center gap-3 text-xs">
                        <span className="mr-auto text-ink-500">{count} lead</span>
                        <Button variant="ghost" disabled={busy || index === 0} onClick={() => move(index, -1)} aria-label={`Sposta ${stage.name} prima`}>
                            Su
                        </Button>
                        <Button variant="ghost" disabled={busy || index === stages.open.length - 1} onClick={() => move(index, 1)} aria-label={`Sposta ${stage.name} dopo`}>
                            Giù
                        </Button>
                        {stages.open.length > 1 && (
                            <Button variant="ghost" disabled={busy} onClick={() => setRemoving(removing === stage.id ? null : stage.id)} aria-label={`Elimina ${stage.name}`}>
                                <Icon name="trash" />
                            </Button>
                        )}
                    </div>
                )}
                {removing === stage.id && (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            const target = String(new FormData(event.currentTarget).get('move_to'));
                            void run(() => api.removeStage(stage.id, target), true);
                        }}
                        className="mt-1 flex items-center justify-end gap-2 text-sm"
                    >
                        <label className="flex items-center gap-2">
                            Sposta i lead in
                            <select name="move_to" className={FIELD}>
                                {stages.open.filter((other) => other.id !== stage.id).map((other) => (
                                    <option key={other.id} value={other.key}>{other.name}</option>
                                ))}
                            </select>
                        </label>
                        <Button type="submit" variant="danger" disabled={busy}>Elimina fase</Button>
                    </form>
                )}
            </li>
        );
    };

    return (
        <Overlay kind="modal" label="Fasi di vendita" onClose={onClose}>
            <header className="flex items-center justify-between border-b border-ink-100 px-5 py-3">
                <h2 className="text-base font-semibold text-ink-900">Fasi di vendita</h2>
                <Button variant="ghost" onClick={onClose} aria-label="Chiudi">
                    <Icon name="x" />
                </Button>
            </header>
            <div className="min-h-0 overflow-y-auto px-5 py-2">
                {error && <p role="alert" className="py-1 text-sm text-critical-600">{error}</p>}
                <ul className="divide-y divide-ink-100">
                    {stages.open.map(row)}
                    {stages.all.filter((stage) => stage.kind !== 'open').map((stage) => row(stage, 0))}
                </ul>
            </div>
            <form onSubmit={add} className="flex items-center gap-2 border-t border-ink-100 px-5 py-3">
                <input name="name" required maxLength={60} placeholder="Nuova fase" aria-label="Nome della nuova fase" className={`${FIELD} min-w-0 flex-1`} />
                <label className="flex items-center gap-1 text-xs text-ink-600">
                    <input name="probability" type="number" min={0} max={100} required defaultValue={50} aria-label="Probabilità della nuova fase" className={`${FIELD} w-20`} />%
                </label>
                <Button type="submit" variant="primary" disabled={busy}>Aggiungi</Button>
            </form>
        </Overlay>
    );
}
