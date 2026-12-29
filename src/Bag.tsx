import { Button, Card, Dialog, NumberInput } from '@pterodactyl/sdk';
import { useEffect, useId, useRef, useState, type KeyboardEvent, type PointerEvent as Pressed } from 'react';
import type { Action, Body, Card as About, Item } from './api';
import { Field, idOf, ItemField, useDo } from './Ask';
import { known, Outline, Thing, unknown, WhySigns } from './game/Thing';
import { useGame } from './game/state';
import { mark } from './mark';
import { listed } from './texts';
import { useWords } from './words';

/** How much wear a thing takes until it breaks, where the game's numbers are the same in every version. */
const lasts: Record<string, number> = { bow: 384, crossbow: 465, trident: 250, shield: 336, elytra: 432, fishing_rod: 64, flint_and_steel: 64, shears: 238, mace: 500, brush: 64, turtle_helmet: 275, carrot_on_a_stick: 25, warped_fungus_on_a_stick: 100 };
const tools: Record<string, number> = { wooden: 59, stone: 131, copper: 190, iron: 250, golden: 32, diamond: 1561, netherite: 2031 };
const armour: Record<string, number> = { leather: 5, copper: 11, chainmail: 15, iron: 15, golden: 7, diamond: 33, netherite: 37 };
const parts: Record<string, number> = { helmet: 11, chestplate: 16, leggings: 15, boots: 13 };
function most(id: string): number | undefined {
    const name = id.replace(/^minecraft:/, '');
    const [, of, kind] = /^([a-z]+)_([a-z]+)$/.exec(name) ?? [];
    return lasts[name] ?? (parts[kind] && armour[of] ? parts[kind] * armour[of] : /^(sword|pickaxe|axe|shovel|hoe|spear)$/.test(kind ?? '') ? tools[of] : undefined);
}

const range = (count: number, from = 0) => Array.from({ length: count }, (_, n) => n + from);
const worn = ['armor.head', 'armor.chest', 'armor.legs', 'armor.feet', 'weapon.offhand'];
const parted = { 'armor.head': 'on_head', 'armor.chest': 'on_chest', 'armor.legs': 'on_legs', 'armor.feet': 'on_feet', 'weapon.offhand': 'on_offhand' } as Record<string, string>;

/** "container.5/12" is the place 12 of the box at container.5. Its sign is the one of the whole box. */
type Open = { at: string; item?: Item; box?: Item };

const isBox = (item?: Item) => !!item && item.count === 1 && !!item.mark && /^minecraft:(\w+_)?shulker_box$/.test(item.id);
const isBundle = (item?: Item) => !!item && item.count === 1 && !!item.mark && /^minecraft:(\w+_)?bundle$/.test(item.id);
const holds = (item?: Item) => isBox(item) || isBundle(item);
const signOf = (open: Open) => open.box?.mark ?? open.item?.mark;

/** What somebody carries, laid out as in the game. */
export default function Bag({ about, body, why }: { about: About; body: Body; why: string | null }) {
    const { t } = useWords();
    const [open, setOpen] = useState<Open | null>(null);
    const [list, setList] = useState(false);
    const all = [...(body.worn ?? []), ...(body.hotbar ?? []), ...(body.pack ?? []), ...(body.ender ?? [])];
    const by = new Map(all.map((item) => [item.at, item]));
    // Mods add places the game's own grid does not have.
    const shown = new Set([...worn, ...range(36).map((n) => `container.${n}`), ...range(27).map((n) => `enderchest.${n}`)]);
    const more = all.filter((item) => !item.at || !shown.has(item.at));
    const has = (action: Action) => about.can.actions.includes(action);
    const { doing, busy } = useDo();
    const moves = why === null && about.desk.moves && has('move');
    // Picked up in the box of a thing, for fingers and the keyboard: the next place that is pressed gets it.
    const [held, setHeld] = useState<Open | null>(null);
    const put = async (from: Open, at: string, box?: Item) => {
        setHeld(null);
        setOpen(null);
        const sign = signOf(from);
        if (from.at !== at && !busy && sign) await doing({ action: 'move', name: about.person.name ?? '', slot: from.at, mark: sign, goal: at, goal_mark: (box ?? by.get(at))?.mark });
    };
    // On a box or a bundle the question is where in it, unless the thing cannot go in there.
    const drop = (from: Open, at: string) => {
        const goal = by.get(at);
        if (isBundle(goal) && from.at.split('/')[0] === at) return setHeld(null); // it is in there already
        if (from.at !== at && holds(goal) && !isBox(from.item)) {
            setHeld(from);
            setOpen({ at, item: goal });
        } else if (from.box && goal) {
            setHeld(from);
        } else void put(from, at);
    };
    const drag = useDrag((from, at) => drop({ at: from, item: by.get(from) }, at));
    useEffect(() => {
        if (!held) return;
        const leave = (event: globalThis.KeyboardEvent) => event.key === 'Escape' && setHeld(null);
        window.addEventListener('keydown', leave);
        return () => window.removeEventListener('keydown', leave);
    }, [held]);
    const field = (places: string[], label: string, name: string) => <Grid places={places} by={by} label={label} name={name} puts={held !== null || (why === null && has('put'))} onOpen={(one) => (held ? drop(held, one.at) : setOpen(one))} />;

    return (
        <Card className='plrs-part plrs-part-carries'>
            <div className='plrs-part-top'>
                <h2 className='plrs-part-title'>{t('carries')}</h2>
                <Button.Text onClick={() => { setList(!list); setHeld(null); }}>{t(list ? 'as_grid' : 'as_list')}</Button.Text>
            </div>
            {held && (
                <div className='plrs-held' role='status'>
                    <p>{t(held.box ? 'box_out_where' : 'move_where', { item: held.item?.called ?? held.item?.name ?? held.item?.id ?? '' })}</p>
                    <Button.Text onClick={() => setHeld(null)}>{t('cancel')}</Button.Text>
                </div>
            )}
            {moves && !list && !held && all.length > 0 && <p className='plrs-quiet plrs-drag-note'>{t('move_note')}</p>}
            {list ? (
                <>
                    <List title={t('worn')} items={body.worn} onOpen={setOpen} />
                    <List title={t('hotbar')} items={body.hotbar} onOpen={setOpen} />
                    <List title={t('pack')} items={body.pack} onOpen={setOpen} />
                    <List title={t('ender')} items={body.ender} onOpen={setOpen} />
                </>
            ) : (
                <div className='plrs-bags' data-more={more.length > 0 || undefined} data-moves={moves || undefined} data-held={held ? '' : undefined} aria-busy={busy} {...(moves && !held && !busy ? drag.on : {})}>
                    <div className='plrs-bag-worn'>
                        <h3>{t('worn')}</h3>
                        {field(worn, t('worn'), 'worn')}
                    </div>
                    <div className='plrs-bag'>
                        <h3>{t('pack')}</h3>
                        {field(range(27, 9).map((n) => `container.${n}`), t('pack'), 'pack')}
                        <h3>{t('hotbar')}</h3>
                        {field(range(9).map((n) => `container.${n}`), t('hotbar'), 'hotbar')}
                    </div>
                    <div className='plrs-bag'>
                        <h3>{t('ender')}</h3>
                        {field(range(27).map((n) => `enderchest.${n}`), t('ender'), 'ender')}
                    </div>
                    {more.length > 0 && <List title={t('elsewhere')} items={more} onOpen={setOpen} />}
                </div>
            )}
            <WhySigns things={all} />
            {drag.at && <Carried at={drag.at} item={by.get(drag.from)} />}
            {open && (
                <Look
                    key={open.at}
                    open={open}
                    held={held}
                    about={about}
                    why={why}
                    boxes={moves}
                    onMove={moves && !list && signOf(open) && open.at && open.item ? () => { setHeld(open); setOpen(null); } : undefined}
                    onInside={(one) => (held ? void put(held, one.at, one.box) : setOpen(one))}
                    onSwap={held && !held.box ? () => void put(held, open.at) : undefined}
                    onBack={() => setOpen({ at: open.at.split('/')[0]!, item: open.box })}
                    onClose={() => { setOpen(null); setHeld(null); }}
                />
            )}
        </Card>
    );
}

/** Dragging with a mouse or a pen. A finger scrolls the page, so for fingers there is the button in the box of a thing. */
function useDrag(drop: (from: string, to: string) => void) {
    const [at, setAt] = useState<{ x: number; y: number } | null>(null);
    const from = useRef('');
    const end = useRef<(() => void) | null>(null);
    useEffect(() => () => end.current?.(), []);
    const down = (event: Pressed<HTMLElement>) => {
        const slot = (event.target as HTMLElement).closest<HTMLElement>('[data-at]');
        if (event.button !== 0 || event.pointerType === 'touch' || !slot || slot.dataset.empty !== undefined || end.current) return;
        const start = { x: event.clientX, y: event.clientY };
        let over: HTMLElement | null = null;
        let going = false;
        const mark = (next: HTMLElement | null) => {
            if (next === over) return;
            over?.removeAttribute('data-over');
            next?.setAttribute('data-over', '');
            over = next;
        };
        const move = (now: PointerEvent) => {
            if (!going && Math.hypot(now.clientX - start.x, now.clientY - start.y) < 6) return;
            going = true;
            from.current = slot.dataset.at!;
            setAt({ x: now.clientX, y: now.clientY });
            mark(document.elementFromPoint(now.clientX, now.clientY)?.closest<HTMLElement>('.plrs-slot[data-at]') ?? null);
        };
        const stop = () => {
            mark(null);
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', up);
            window.removeEventListener('pointercancel', stop);
            window.removeEventListener('keydown', key);
            end.current = null;
            setAt(null);
        };
        const up = () => {
            const to = over?.dataset.at;
            const was = going;
            stop();
            if (!was) return;
            // Letting go is not pressing: the box of the thing stays closed.
            const quiet = (click: MouseEvent) => { click.stopPropagation(); click.preventDefault(); };
            window.addEventListener('click', quiet, { capture: true, once: true });
            setTimeout(() => window.removeEventListener('click', quiet, { capture: true }), 0);
            if (to && to !== slot.dataset.at) drop(slot.dataset.at!, to);
        };
        const key = (pressed: globalThis.KeyboardEvent) => pressed.key === 'Escape' && stop();
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', up);
        window.addEventListener('pointercancel', stop);
        window.addEventListener('keydown', key);
        end.current = stop;
    };
    return { at, from: from.current, on: { onPointerDown: down, onDragStart: (event: { preventDefault: () => void }) => event.preventDefault() } };
}

const Carried = ({ at, item }: { at: { x: number; y: number }; item?: Item }) =>
    item ? <span className='plrs-carried' style={{ transform: `translate(${at.x}px, ${at.y}px)` }} aria-hidden><Thing thing={item} /></span> : null;

type Beside = { place: string; top: number; left?: number; right?: number; above?: boolean };

/**
 * What is known about the thing under the mouse, beside the whole bag and at the height of the thing: over the thing it would cover its neighbours
 * and the headings. Only where there is no room on either side does it stand above the thing.
 */
function beside(slot: HTMLElement): Beside {
    const place = slot.dataset.at!;
    const own = slot.getBoundingClientRect();
    const grids = [...(slot.closest('.plrs-bags') ?? slot.closest('.plrs-grid')!.parentElement!).querySelectorAll('.plrs-grid')].map((one) => one.getBoundingClientRect());
    const [first, last] = [Math.min(...grids.map((one) => one.left)), Math.max(...grids.map((one) => one.right))];
    const wide = document.documentElement.clientWidth;
    const top = Math.max(8, Math.min(own.top, window.innerHeight - 280));
    if (wide - last >= 250) return { place, top, left: last + 12 };
    if (first >= 250) return { place, top, right: wide - first + 12 };
    const left = Math.max(8, Math.min(own.left, wide - 260));
    return own.top > 240 ? { place, top: own.top - 8, left, above: true } : { place, top: own.bottom + 8, left };
}

/** One stop for the Tab key, and arrows inside, as in the game's own grid. */
function Grid({ places, by, label, name, puts, onOpen }: { places: string[]; by: Map<string | undefined, Item>; label: string; name: string; puts: boolean; onOpen: (open: Open) => void }) {
    const { t, dir } = useWords();
    const box = useRef<HTMLDivElement>(null);
    const about = useId();
    const game = useGame();
    const drawn = (item: Item) => game.state === 'waiting' || (game.state === 'ready' && known(game.pack, item));
    const [at, setAt] = useState(0);
    const [tip, setTip] = useState<Beside | null>(null);
    const told = tip && by.get(tip.place);
    useEffect(() => {
        if (!tip) return;
        // The place is one of the window, so it is only right until something moves.
        const away = (event: Event) => (!(event instanceof KeyboardEvent) || event.key === 'Escape') && setTip(null);
        for (const what of ['scroll', 'resize', 'keydown', 'pointerdown'] as const) window.addEventListener(what, away, { capture: true });
        return () => { for (const what of ['scroll', 'resize', 'keydown', 'pointerdown'] as const) window.removeEventListener(what, away, { capture: true }); };
    }, [tip]);
    const show = (slot: HTMLElement) => setTip(beside(slot));
    const move = (event: KeyboardEvent) => {
        const line = name === 'worn' ? 1 : 9;
        const wide = getComputedStyle(box.current!).gridTemplateColumns.split(' ').length;
        const side = dir === 'rtl' && name === 'worn' ? -1 : 1;
        const step = { ArrowRight: side, ArrowLeft: -side, ArrowDown: Math.min(wide, line === 1 ? wide : 9), ArrowUp: -Math.min(wide, line === 1 ? wide : 9), Home: -at, End: places.length - 1 - at }[event.key];
        if (step === undefined) return;
        event.preventDefault();
        const next = Math.min(places.length - 1, Math.max(0, at + step));
        setAt(next);
        (box.current?.children[next] as HTMLElement | undefined)?.focus();
    };
    return (
        // The game's grid reads from the left in every language.
        <div ref={box} className='plrs-grid' data-name={name} dir={name === 'worn' ? undefined : 'ltr'} role='group' aria-label={label} onKeyDown={move} onPointerLeave={() => setTip(null)}>
            {places.map((place, n) => {
                const item = by.get(place);
                const spoken = parted[place] ? t(parted[place]) : t('slot', { number: n + 1 });
                const common = { className: 'plrs-slot', 'data-at': place, tabIndex: n === at ? 0 : -1, onFocus: () => setAt(n) };
                if (!item) {
                    return (
                        <button key={place} type='button' {...common} data-empty aria-disabled={!puts} aria-label={`${spoken}: ${t(puts ? 'slot_put' : 'slot_empty')}`} onClick={() => puts && onOpen({ at: place })}>
                            {parted[place] && <Outline place={place} />}
                        </button>
                    );
                }
                return (
                    <button
                        key={place}
                        type='button'
                        {...common}
                        aria-label={`${spoken}: ${item.called ?? item.name ?? item.id}, ${item.count}`}
                        aria-describedby={tip?.place === place ? about : undefined}
                        onPointerEnter={(event) => event.pointerType !== 'touch' && !event.buttons && show(event.currentTarget)}
                        onPointerLeave={() => setTip(null)}
                        onFocus={(event) => { setAt(n); if (event.currentTarget.matches(':focus-visible')) show(event.currentTarget); }}
                        onBlur={() => setTip(null)}
                        onClick={() => { setTip(null); onOpen({ at: place, item }); }}
                    >
                        <Thing thing={item} slot most={most(item.id)} />
                        {!drawn(item) && <Marks item={item} />}
                    </button>
                );
            })}
            {told && <div id={about} role='tooltip' className='plrs-beside' data-above={tip.above} style={{ top: tip.top, left: tip.left, right: tip.right }}><Facts item={told} /></div>}
        </div>
    );
}

/** What stands over a drawn sign. Over the game's own picture the game's own digits and bar are drawn with it. */
const Marks = ({ item }: { item: Item }) => (
    <>
        {unknown(item.id) && <span className='plrs-slot-name'>{item.name ?? item.id}</span>}
        {item.enchantments && <span className='plrs-slot-magic' aria-hidden />}
        {item.count > 1 && <span className='plrs-slot-count' aria-hidden>{item.count}</span>}
        <Wear item={item} />
    </>
);

function Wear({ item }: { item: Item }) {
    const whole = most(item.id);
    if (!item.damage || !whole) return null;
    const left = Math.min(1, Math.max(0.03, 1 - item.damage / whole));
    return (
        <span className='plrs-slot-wear' data-tone={left > 0.5 ? 'good' : left > 0.2 ? 'some' : 'bad'} aria-hidden>
            <span style={{ transform: `scaleX(${left})` }} />
        </span>
    );
}

/** Everything known about a thing. In the tooltip and, for fingers, in the box that opens. */
function Facts({ item, bare, counted }: { item: Item; bare?: boolean; counted?: boolean }) {
    const { t, locale, dir } = useWords();
    const named = (one: Item) => one.name ?? t('item_unknown', { id: one.id });
    const whole = most(item.id);
    return (
        <div className='plrs-thing-facts' dir={dir}>
            {!bare && <strong><bdi>{item.called ?? named(item)}</bdi></strong>}
            {item.called && <span><bdi>{named(item)}</bdi></span>}
            {!counted && <span>{t('how_many', { count: item.count.toLocaleString(locale) })}</span>}
            {item.enchantments?.map((one) => (
                <span key={one.id}><bdi>{one.name ?? t('enchantment_unknown', { id: one.id })} {one.level}</bdi></span>
            ))}
            {item.damage ? <span>{whole ? t('left_of', { left: Math.max(0, whole - item.damage).toLocaleString(locale), most: whole.toLocaleString(locale) }) : t('used', { count: item.damage.toLocaleString(locale) })}</span> : null}
            {item.inside && item.inside.length > 0 && (
                <span>
                    {t('inside', { count: item.inside.length })}
                    {!bare && <bdi>: {item.inside.slice(0, 4).map((one) => one.called ?? named(one)).join(', ')}{item.inside.length > 4 ? ' …' : ''}</bdi>}
                </span>
            )}
            {!bare && <small dir='ltr'>{item.id}</small>}
        </div>
    );
}

function List({ title, items = [], onOpen }: { title: string; items?: Item[]; onOpen: (open: Open) => void }) {
    const { t, locale } = useWords();
    return (
        <section className='plrs-things'>
            <h3>{title}</h3>
            {items.length === 0 ? (
                <p className='plrs-quiet'>{t('nothing')}</p>
            ) : (
                <ul>
                    {items.map((item, n) => (
                        <li key={item.at ?? n}>
                            <button type='button' className='plrs-tile' onClick={() => onOpen({ at: item.at ?? '', item })}>
                                <Thing thing={item} />
                                <span className='plrs-tile-text'>
                                    <bdi className='plrs-tile-name'>{item.called ?? item.name ?? t('item_unknown', { id: item.id })}</bdi>
                                    <small>{listed([item.on ? t(`on_${item.on}`) : '', item.enchantments ? t('enchanted') : '', item.inside?.length ? t('inside', { count: item.inside.length }) : ''].filter(Boolean), locale)}</small>
                                </span>
                                {item.count > 1 && <span className='plrs-tile-count'>{item.count.toLocaleString(locale)}</span>}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** The places of a shulker box, or the row of a bundle with one free place at its end. */
function Contents({ box, at, puts, onOpen }: { box: Item; at: string; puts: boolean; onOpen: (open: Open) => void }) {
    const { t } = useWords();
    const inside = (box.inside ?? []).map((one) => ({ ...one, at: `${at}/${one.slot}` }));
    const places = range(isBox(box) ? 27 : Math.min(64, inside.length + (puts ? 1 : 0))).map((n) => `${at}/${n}`);
    return places.length === 0 ? <p className='plrs-quiet'>{t('box_empty')}</p> : (
        <div className='plrs-contents'>
            <Grid places={places} by={new Map(inside.map((one) => [one.at, one]))} label={t('box_inside', { box: box.called ?? box.name ?? box.id })} name='box' puts={puts} onOpen={(one) => onOpen({ ...one, box })} />
        </div>
    );
}

/** Something is picked up and a box was pressed: where in it does it go? */
function Where({ held, box, at, onInside, onSwap, onClose }: { held: Open; box: Item; at: string; onInside: (open: Open) => void; onSwap?: () => void; onClose: () => void }) {
    const { t, dir } = useWords();
    const from = held.item?.called ?? held.item?.name ?? held.item?.id ?? '';
    return (
        <Dialog open onClose={onClose} title={t('box_where', { item: from })} description={t(isBox(box) ? 'box_where_text' : 'bundle_where_text')}>
            <div ref={mark} dir={dir} className='plrs-ask'>
                <Contents box={box} at={at} puts onOpen={(one) => (one.item && (isBundle(box) || held.at.split('/')[0] !== at) ? undefined : onInside(one))} />
            </div>
            <Dialog.Footer>
                {onSwap && <Button.Text className='plrs-first' onClick={onSwap}>{t('box_swap')}</Button.Text>}
                <Button.Text onClick={onClose}>{t('cancel')}</Button.Text>
            </Dialog.Footer>
        </Dialog>
    );
}

/** One place: what lies there, and what can be done with it. */
function Look({ open: { at, item, box }, held, about, why, boxes, onMove, onInside, onSwap, onBack, onClose }: { open: Open; held: Open | null; about: About; why: string | null; boxes: boolean; onMove?: () => void; onInside: (open: Open) => void; onSwap?: () => void; onBack: () => void; onClose: () => void }) {
    const { t, dir, locale } = useWords();
    const { doing, busy } = useDo();
    const form = useId();
    const [sure, setSure] = useState(false);
    const [typed, setTyped] = useState('');
    const [count, setCount] = useState<number | null>(item?.count ?? 1);
    const [problem, setProblem] = useState('');
    const name = about.person.name ?? '';
    const has = (action: Action) => why === null && at !== '' && about.can.actions.includes(action);
    // Older versions can only put a new one there, which would lose what makes this one special.
    const plain = about.desk.counts || !!box || !item || !(item.called || item.enchantments || item.damage || item.inside);
    const run = async (action: 'take' | 'amount' | 'put') => {
        setProblem('');
        const about = { action, name, slot: at, mark: (box ?? item)?.mark, ...(action === 'take' ? {} : { count: count ?? 1 }), ...(action === 'put' ? { item: idOf(typed) } : {}) };
        if (await doing(about, setProblem)) onClose();
    };
    const can = item ? has('take') || has('amount') : has('put');
    // What is in it is laid out as in the game, and each thing can be pressed.
    const lies = !box && boxes && at !== '' && item && holds(item) ? item : null;
    if (held && lies) return <Where held={held} box={lies} at={at} onInside={onInside} onSwap={onSwap} onClose={onClose} />;
    const title = sure ? t('ask_take', { item: item?.called ?? item?.name ?? '' }) : item ? <span className='plrs-look-title'><Thing thing={item} /><bdi>{item.called ?? item.name ?? t('item_unknown', { id: item.id })}</bdi></span> : t('ask_put');

    return (
        <Dialog open onClose={onClose} preventExternalClose={busy} title={title} description={sure ? t('ask_take_text') : item ? undefined : t('ask_put_text')}>
            <form
                id={form}
                ref={mark}
                className='plrs-ask'
                dir={dir}
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!busy) void run(sure ? 'take' : item ? 'amount' : 'put');
                }}
            >
                {item && !sure && (
                    <>
                        <Facts item={item} bare counted={has('amount') && plain} />
                        <code className='plrs-id' dir='ltr'>{item.id}</code>
                        {lies ? (
                            <Contents box={lies} at={at} puts={has('put')} onOpen={onInside} />
                        ) : item.inside && item.inside.length > 0 && (
                            <ul className='plrs-inside'>
                                {item.inside.map((one, n) => (
                                    <li key={n}>
                                        <Thing thing={one} />
                                        <bdi>{one.called ?? one.name ?? one.id}</bdi>
                                        <span className='plrs-number'>{one.count.toLocaleString(locale)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {has('amount') && (plain ? <Field label={t('count')}>{(id) => <NumberInput id={id} value={count} min={1} max={99} onValueChange={(value) => { setCount(value); setProblem(''); }} />}</Field> : <p className='plrs-quiet'>{t('stop.special')}</p>)}
                    </>
                )}
                {!item && (
                    <div className='plrs-give'>
                        <ItemField value={typed} onChange={(value) => { setTyped(value); setProblem(''); }} />
                        <Field label={t('count')}>{(id) => <NumberInput id={id} value={count} min={1} max={64} onValueChange={(value) => { setCount(value); setProblem(''); }} />}</Field>
                    </div>
                )}
                {!can && <p className='plrs-quiet'>{why ?? t('only_look')}</p>}
                {box && !sure && <Button.Text className='plrs-back' disabled={busy} onClick={onBack}>{t('box_back', { box: box.called ?? box.name ?? box.id })}</Button.Text>}
                {onMove && !sure && <Button isSecondary className='plrs-move' onClick={onMove}>{t('do_move')}</Button>}
                {problem && <p className='plrs-wrong' role='alert'>{problem}</p>}
            </form>
            <Dialog.Footer>
                {item && !sure && has('take') && <Button.Danger isSecondary className='plrs-first' disabled={busy} onClick={() => { setSure(true); setProblem(''); }}>{t('do_take')}</Button.Danger>}
                <Button.Text onClick={sure ? () => { setSure(false); setProblem(''); } : onClose} disabled={busy}>{t(can ? 'cancel' : 'close')}</Button.Text>
                {sure ? (
                    <Button type='submit' form={form} color='red' isLoading={busy}>{t('do_take')}</Button>
                ) : item ? (
                    has('amount') && plain && <Button type='submit' form={form} disabled={count === null || count === item.count} isLoading={busy}>{t('do_amount')}</Button>
                ) : (
                    has('put') && <Button type='submit' form={form} disabled={typed.trim() === '' || count === null} isLoading={busy}>{t('do_put')}</Button>
                )}
            </Dialog.Footer>
        </Dialog>
    );
}
