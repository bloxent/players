import { Button, Card, Dialog, Input, NumberInput, Select } from '@pterodactyl/sdk';
import { useId, useState } from 'react';
import type { Action, Body, Card as About } from './api';
import { Field, useDo } from './Ask';
import { EffectSign } from './game/Signs';
import { mark } from './mark';
import { useWords } from './words';

/** What works on somebody now, and any other effect of the game. A Bedrock server tells nobody what is on, so there it can only be given and taken. */
export default function Effects({ about, body, why }: { about: About; body: Body | null; why: string | null }) {
    const { t, locale } = useWords();
    const { doing, busy } = useDo();
    const [asks, setAsks] = useState(false);
    const [takes, setTakes] = useState(about.desk.effects[0] ?? '');
    const name = about.person.name ?? '';
    const has = (action: Action) => about.can.actions.includes(action);
    const on = body?.effects ?? [];
    const off = why !== null || busy;
    const called = (id: string) => (about.desk.effects.includes(id) ? t(`effect.${id}`) : id);
    if (!has('effect') && on.length === 0) return null;
    const time = (seconds: number | null) => (seconds === null ? t('effect_forever') : t('effect_left', { time: `${Math.floor(seconds / 60).toLocaleString(locale)}:${String(seconds % 60).padStart(2, '0')}` }));

    return (
        <Card className='plrs-part plrs-part-effects'>
            <div className='plrs-part-top'>
                <h2 className='plrs-part-title'>{t('effects')}</h2>
                {has('effect') && <Button isSecondary disabled={off} onClick={() => setAsks(true)}>{t('do_effect')}</Button>}
            </div>
            {body === null ? (
                has('cure') && (
                    <div className='plrs-effect-take'>
                        <Field label={t('effect_which')}>
                            {(id) => <Select id={id} value={takes} onChange={(value) => setTakes(String(value))} options={[...about.desk.effects].map((one) => ({ value: one, label: called(one) })).sort((a, b) => a.label.localeCompare(b.label, locale))} />}
                        </Field>
                        <Button isSecondary disabled={off} onClick={() => void doing({ action: 'cure', name, effect: takes })}>{t('do_take')}</Button>
                    </div>
                )
            ) : on.length === 0 ? (
                <p className='plrs-quiet'>{t('effects_none')}</p>
            ) : (
                <ul className='plrs-effects'>
                    {on.map((one) => (
                        <li key={one.id} className='plrs-line-of'>
                            <EffectSign id={one.id} />
                            <div>
                                <p className='plrs-label'><bdi>{called(one.id)}</bdi> <span className='plrs-number'>{one.level.toLocaleString(locale)}</span></p>
                                <p className='plrs-quiet plrs-number'>{time(one.seconds)}</p>
                            </div>
                            {has('cure') && <Button isSecondary disabled={off} aria-label={t('effect_take', { effect: called(one.id) })} onClick={() => void doing({ action: 'cure', name, effect: one.id })}>{t('do_take')}</Button>}
                        </li>
                    ))}
                </ul>
            )}
            {has('cure') && (body === null || on.length > 1) && <Button.Text disabled={off} onClick={() => void doing({ action: 'cure', name, effect: '*' })}>{t('effect_take_all')}</Button.Text>}
            {asks && <AskEffect name={name} effects={about.desk.effects} infinite={about.desk.forever} onClose={() => setAsks(false)} />}
        </Card>
    );
}

const spans: [number, 'second' | 'minute' | 'hour', number][] = [[30, 'second', 1], [1, 'minute', 60], [5, 'minute', 60], [30, 'minute', 60], [2, 'hour', 3600]];

/** Any effect of this version, or one of a mod by its id. */
function AskEffect({ name, effects, infinite, onClose }: { name: string; effects: string[]; infinite: boolean; onClose: () => void }) {
    const { t, dir, locale } = useWords();
    const { doing, busy } = useDo();
    const form = useId();
    const [effect, setEffect] = useState(effects[0] ?? 'speed');
    const [typed, setTyped] = useState('');
    const [level, setLevel] = useState<number | null>(1);
    const [span, setSpan] = useState(30);
    const [own, setOwn] = useState<number | null>(60);
    const [seen, setSeen] = useState(true);
    const [problem, setProblem] = useState('');
    const words = (id: string) => t(`effect.${id}`);
    const all = [...effects].sort((a, b) => words(a).localeCompare(words(b), locale));
    const id = effect === '' ? typed.trim().toLowerCase() : effect;
    const seconds = span === -1 ? own : span;

    return (
        <Dialog open onClose={onClose} preventExternalClose={busy} title={t('effect_of', { name })} description={t('effect_of_text')}>
            <form
                id={form}
                ref={mark}
                className='plrs-ask'
                dir={dir}
                onSubmit={async (event) => {
                    event.preventDefault();
                    if (busy || !id || level === null || seconds === null) return;
                    setProblem('');
                    if (await doing({ action: 'effect', name, effect: id, level, seconds, on: seen }, setProblem)) onClose();
                }}
            >
                <Field label={t('effect_which')}>
                    {(field) => <div className='plrs-effect-pick'><EffectSign id={id} /><Select id={field} value={effect} onChange={(value) => { setEffect(String(value)); setProblem(''); }} options={[...all.map((one) => ({ value: one, label: words(one) })), { value: '', label: t('effect_other') }]} /></div>}
                </Field>
                {effect === '' && <Field label={t('effect_id')} note={t('effect_id_note')}>{(field, note) => <Input id={field} aria-describedby={note} value={typed} maxLength={200} dir='ltr' autoComplete='off' spellCheck={false} onChange={(event) => { setTyped(event.currentTarget.value); setProblem(''); }} />}</Field>}
                <div className='plrs-give plrs-give-even'>
                    <Field label={t('effect_level')}>{(field) => <NumberInput id={field} value={level} min={1} max={256} onValueChange={(value) => { setLevel(value); setProblem(''); }} />}</Field>
                    <Field label={t('length')} note={span === 0 && !infinite ? t('effect_long') : undefined}>
                        {(field) => <Select id={field} value={span} onChange={(value) => setSpan(Number(value))} options={[...spans.map(([count, unit, times]) => ({ value: count * times, label: new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'long' }).format(count) })), { value: 0, label: t('effect_forever') }, { value: -1, label: t('effect_seconds') }]} />}
                    </Field>
                </div>
                {span === -1 && <Field label={t('seconds')}>{(field) => <NumberInput id={field} value={own} min={1} max={1_000_000} onValueChange={setOwn} />}</Field>}
                <label className='plrs-check'>
                    <input type='checkbox' checked={seen} onChange={(event) => setSeen(event.currentTarget.checked)} />
                    <span>{t('effect_seen')}</span>
                </label>
                {problem && <p className='plrs-wrong' role='alert'>{problem}</p>}
            </form>
            <Dialog.Footer>
                <Button.Text onClick={onClose} disabled={busy}>{t('cancel')}</Button.Text>
                <Button type='submit' form={form} disabled={!id || level === null || seconds === null} isLoading={busy}>{t('do_effect')}</Button>
            </Dialog.Footer>
        </Dialog>
    );
}
