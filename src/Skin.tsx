import { useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { Card } from '@pterodactyl/sdk';
import { useSkin, type Card as About } from './api';
import { useWords } from './words';

/** One box of the figure: how large it is, where it hangs, and where its sides lie on the skin, for the body and for what is worn over it. */
interface Box {
    size: [number, number, number];
    /** From the middle of the figure to the middle of the box, in points of the skin; down is more. */
    at: [number, number, number];
    skin: [number, number];
    over: [number, number];
}
const figure = (slim: boolean): Box[] => {
    const arm = slim ? 3 : 4;
    return [
        { size: [8, 8, 8], at: [0, -12, 0], skin: [0, 0], over: [32, 0] },
        { size: [8, 12, 4], at: [0, -2, 0], skin: [16, 16], over: [16, 32] },
        { size: [arm, 12, 4], at: [-4 - arm / 2, -2, 0], skin: [40, 16], over: [40, 32] },
        { size: [arm, 12, 4], at: [4 + arm / 2, -2, 0], skin: [32, 48], over: [48, 48] },
        { size: [4, 12, 4], at: [-2, 10, 0], skin: [0, 16], over: [0, 32] },
        { size: [4, 12, 4], at: [2, 10, 0], skin: [16, 48], over: [0, 48] },
    ];
};
/** A little larger than a whole number, so that no line shows between two sides. */
const POINT = 6;

/** The six sides of a box, each a piece of the one picture. */
function Sides({ box: { size: [w, h, d], at }, from: [u, v], skin, more }: { box: Box; from: [number, number]; skin: string; more: number }) {
    const grow = (length: number) => (length + 2 * more) / length;
    const side = (key: string, wide: number, high: number, x: number, y: number, turn: string, out: number) => (
        <span
            key={key}
            style={{
                width: wide * POINT, height: high * POINT, marginLeft: (-wide * POINT) / 2, marginTop: (-high * POINT) / 2,
                backgroundImage: `url(${skin})`, backgroundSize: `${64 * POINT}px ${64 * POINT}px`, backgroundPosition: `${-(u + x) * POINT}px ${-(v + y) * POINT}px`,
                transform: `translate3d(${at[0] * POINT}px, ${at[1] * POINT}px, ${at[2] * POINT}px) ${turn} translateZ(${(out / 2 + more) * POINT}px) scale(${grow(wide)}, ${grow(high)})`,
            }}
        />
    );
    return (
        <>
            {side('front', w, h, d, d, '', d)}
            {side('back', w, h, 2 * d + w, d, 'rotateY(180deg)', d)}
            {side('right', d, h, 0, d, 'rotateY(-90deg)', w)}
            {side('left', d, h, d + w, d, 'rotateY(90deg)', w)}
            {side('top', w, d, d, 0, 'rotateX(90deg)', h)}
            {side('bottom', w, d, d + w, 0, 'rotateX(-90deg) scaleY(-1)', h)}
        </>
    );
}

/** The whole figure, to turn with the mouse, a finger or the arrow keys. No library: twelve boxes the browser itself draws. */
export default function Skin({ about, who }: { about: About; who: string }) {
    const { t } = useWords();
    const skin = useSkin(who, about.desk.skins === true);
    const [turn, setTurn] = useState(-28);
    const start = useRef<{ x: number; turn: number } | null>(null);
    if (!skin) return null;
    const down = (event: PointerEvent<HTMLDivElement>) => {
        start.current = { x: event.clientX, turn };
        event.currentTarget.setPointerCapture(event.pointerId);
    };
    const move = (event: PointerEvent<HTMLDivElement>) => start.current && setTurn(start.current.turn + (event.clientX - start.current.x) * 0.8);
    const key = (event: KeyboardEvent) => {
        const step = { ArrowLeft: -15, ArrowRight: 15 }[event.key];
        if (!step) return;
        event.preventDefault();
        setTurn(turn + step);
    };
    return (
        <Card className='plrs-part plrs-part-skin'>
            <h2 className='plrs-part-title'>{t('skin')}</h2>
            <div className='plrs-skin' dir='ltr' tabIndex={0} role='img' aria-label={t('skin_of', { name: about.person.name ?? '' })} onPointerDown={down} onPointerMove={move} onPointerUp={() => (start.current = null)} onPointerCancel={() => (start.current = null)} onKeyDown={key}>
                <div className='plrs-figure' style={{ transform: `rotateX(-10deg) rotateY(${turn}deg)` }}>
                    {figure(skin.slim).map((box, n) => (
                        <div key={n}>
                            <Sides box={box} from={box.skin} skin={skin.skin} more={0} />
                            <Sides box={box} from={box.over} skin={skin.skin} more={0.3} />
                        </div>
                    ))}
                </div>
            </div>
            <p className='plrs-quiet'>{t('skin_text')}</p>
        </Card>
    );
}
