import { useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { idOf, usual } from '../Ask';
import { useWords } from '../words';
import { bedrockOf } from './bedrock.ts';
import { oldThings } from './old.ts';
import { short, type Thing as Told } from './pack.ts';
import { useGame } from './state';
import { Thing } from './Thing';

const FIRST = 72;
const said = (id: string) => { const words = short(id).replaceAll('_', ' '); return words.charAt(0).toUpperCase() + words.slice(1); };

/** All things of this version to choose from, found by any part of their name. Without the game's pictures only the usual ones are known. */
export function Shelf({ value, onChange, bedrock = false }: { value: string; onChange: (id: string) => void; bedrock?: boolean }) {
    const { t, locale } = useWords();
    const game = useGame();
    const [at, setAt] = useState(0);
    const box = useRef<HTMLDivElement>(null);
    const pack = game.state === 'ready' ? game.pack : null;
    const all = useMemo((): (Told & { give: string })[] => {
        const every = !pack ? usual.map((id) => ({ id })) : pack.old ? [...new Map(oldThings(pack).reverse().map((one) => [short(one.id), one])).values()].reverse() : pack.things.filter((id) => id !== 'air').map((id) => ({ id }));
        return every.map((one) => ({ ...one, give: bedrock ? (bedrockOf(short(one.id)) ?? '') : short(one.id) })).filter((one) => one.give);
    }, [pack, bedrock]);
    const wanted = short(idOf(value));
    const found = useMemo(() => {
        const first = usual.map((id) => all.find((one) => short(one.id) === id)).filter((one) => one !== undefined);
        // Nothing typed yet, or one was just chosen: the usual ones and then everything.
        if (!wanted || all.some((one) => one.give === wanted)) return [...new Set([...all.filter((one) => one.give === wanted), ...first, ...all])];
        const parts = wanted.split('_').filter(Boolean);
        const fits = all.filter((one) => parts.every((part) => one.give.includes(part) || short(one.id).includes(part)));
        return fits.sort((a, b) => Number(b.give.startsWith(wanted)) - Number(a.give.startsWith(wanted)) || a.give.length - b.give.length);
    }, [all, wanted]);
    const [more, setMore] = useState(FIRST);
    const list = found.slice(0, more);
    if (found.length === 0) return <p className='plrs-quiet'>{t('shelf_none')}</p>;
    const step = (event: KeyboardEvent) => {
        const wide = getComputedStyle(box.current!).gridTemplateColumns.split(' ').length;
        const by = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: wide, ArrowUp: -wide, Home: -at, End: list.length - 1 - at }[event.key];
        if (by === undefined) return;
        event.preventDefault();
        const next = Math.min(list.length - 1, Math.max(0, at + by));
        setAt(next);
        (box.current?.children[next] as HTMLElement | undefined)?.focus();
    };
    return (
        <div className='plrs-shelf'>
            <div
                ref={box}
                className='plrs-shelf-grid'
                dir='ltr'
                role='group'
                aria-label={t('shelf')}
                onKeyDown={step}
                onScroll={({ currentTarget: { scrollTop, clientHeight, scrollHeight } }) => scrollTop + clientHeight > scrollHeight - 120 && more < found.length && setMore(more + FIRST)}
            >
                {list.map((one, n) => (
                    <button key={one.give} type='button' className='plrs-slot' tabIndex={n === Math.min(at, list.length - 1) ? 0 : -1} aria-pressed={one.give === wanted} aria-label={said(one.id)} title={said(one.id)} onFocus={() => setAt(n)} onClick={() => { setAt(0); box.current?.scrollTo({ top: 0 }); onChange(one.give); }}>
                        <Thing thing={one} slot />
                    </button>
                ))}
            </div>
            <p className='plrs-quiet plrs-number' role='status'>{t('shelf_count', { count: found.length.toLocaleString(locale) })}</p>
        </div>
    );
}
