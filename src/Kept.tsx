import { Button, Card, Dialog } from '@pterodactyl/sdk';
import { useId, useState } from 'react';
import { useKept, type Card as About, type Copy } from './api';
import { useDo } from './Ask';
import { mark } from './mark';
import { exactly } from './when';
import { useWords } from './words';

const PARTS = ['body', 'statistics', 'advancements'] as const;

/** Lets somebody begin anew. What they had is put away and can come back. */
export default function Kept({ about, who }: { about: About; who: string }) {
    const { t, dir, locale } = useWords();
    const { doing, busy } = useDo();
    const { person, can, state, game } = about;
    const on = game === 'java' && can.actions.includes('wipe') && person.id !== null;
    const { data } = useKept(who, on);
    const [asks, setAsks] = useState<{ what: 'wipe' } | { what: 'unwipe' | 'unkeep'; copy: Copy } | null>(null);
    const [parts, setParts] = useState<string[]>([...PARTS]);
    const [problem, setProblem] = useState('');
    const form = useId();
    if (!on || (!person.played && !data?.copies.length)) return null;
    const name = person.name ?? person.id ?? '';
    const there = person.online && state === 'running';
    const ready = !there && (state === 'running' || state === 'offline');
    const ask = (next: typeof asks) => { setProblem(''); setParts([...PARTS]); setAsks(next); };
    const names = (copy: Copy) => new Intl.ListFormat(locale, { style: 'short', type: 'unit' }).format(copy.parts.map((one) => t(`part_${one}`)));

    return (
        <Card className='plrs-part plrs-part-kept'>
            <h2 className='plrs-part-title'>{t('anew')}</h2>
            <p className='plrs-quiet'>{t('anew_text')}</p>
            {there && <p className='plrs-quiet'>{t('stop.is_on')}</p>}
            {person.played && <div><Button.Danger isSecondary disabled={!ready || busy} onClick={() => ask({ what: 'wipe' })}>{t('do_wipe')}</Button.Danger></div>}
            {data && data.copies.length > 0 && (
                <ul className='plrs-standing' aria-label={t('copies')}>
                    {data.copies.map((copy) => (
                        <li key={copy.id} className='plrs-line-of'>
                            <div>
                                <p className='plrs-label'>{exactly(copy.at, locale)}</p>
                                <p className='plrs-quiet'>{names(copy)}</p>
                            </div>
                            <div className='plrs-gauge-do'>
                                <Button isSecondary disabled={!ready || busy} onClick={() => ask({ what: 'unwipe', copy })}>{t('do_unwipe')}</Button>
                                <Button.Text disabled={busy} onClick={() => ask({ what: 'unkeep', copy })}>{t('do_unkeep')}</Button.Text>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {asks && (
                <Dialog open onClose={() => setAsks(null)} preventExternalClose={busy} title={t(`ask_${asks.what}`, { name })} description={t(`ask_${asks.what}_text`)}>
                    <form
                        id={form}
                        ref={mark}
                        className='plrs-ask'
                        dir={dir}
                        onSubmit={async (event) => {
                            event.preventDefault();
                            if (busy || (asks.what === 'wipe' && !parts.length)) return;
                            setProblem('');
                            const what = asks.what === 'wipe' ? { action: 'wipe' as const, parts } : { action: asks.what, copy: asks.copy.id };
                            if (await doing({ ...what, name, id: person.id ?? undefined }, setProblem)) setAsks(null);
                        }}
                    >
                        {asks.what === 'wipe' ? (
                            <fieldset className='plrs-choice'>
                                <legend>{t('wipe_what')}</legend>
                                {PARTS.map((one) => (
                                    <label key={one} className='plrs-option'>
                                        <input type='checkbox' checked={parts.includes(one)} onChange={(event) => setParts(event.currentTarget.checked ? [...parts, one] : parts.filter((other) => other !== one))} />
                                        <span><strong>{t(`part_${one}`)}</strong> <small>{t(`part_${one}_text`)}</small></span>
                                    </label>
                                ))}
                            </fieldset>
                        ) : (
                            <p className='plrs-quiet'>{exactly(asks.copy.at, locale)}: {names(asks.copy)}</p>
                        )}
                        {problem && <p className='plrs-wrong' role='alert'>{problem}</p>}
                    </form>
                    <Dialog.Footer>
                        <Button.Text disabled={busy} onClick={() => setAsks(null)}>{t('cancel')}</Button.Text>
                        <Button type='submit' form={form} color={asks.what === 'unwipe' ? undefined : 'red'} disabled={asks.what === 'wipe' && !parts.length} isLoading={busy}>{t(asks.what === 'wipe' ? 'do_wipe_yes' : `do_${asks.what}`)}</Button>
                    </Dialog.Footer>
                </Dialog>
            )}
        </Card>
    );
}
