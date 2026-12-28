import { PanelLink, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useAround, type Body } from './api';
import { exactly } from './when';
import { useWords } from './words';

/** The world around somebody, out of what the extension Worlds has read. */
export default function Around({ body, name }: { body: Body; name: string }) {
    const { t, locale } = useWords();
    const { identifier } = useCurrentServerRequired().attributes;
    const [open, setOpen] = useState(false);
    const [wide, setWide] = useState(512);
    const spot = body.place;
    const { data } = useAround(spot ?? { world: 'minecraft:overworld', x: 0, y: 0, z: 0 }, wide, open && spot !== null);
    if (!spot) return null;
    const worlds = <PanelLink className='plrs-link' destination={{ extension: 'worlds', screen: 'main', params: { id: identifier } } as never}>{t('map_open')}</PanelLink>;
    if (!open) return <button type='button' className='plrs-more plrs-more-start' onClick={() => setOpen(true)}>{t('map_show')}</button>;
    if (!data) return <p className='plrs-quiet'>{t('map_wait')}</p>;
    if (data.why) return <p className='plrs-quiet'>{t(`map_${data.why}`)} {data.why === 'unread' && worlds}</p>;
    // Where the picture was cut and where somebody is now can differ by a few steps.
    const at = (x: number, z: number) => ({ left: `${((x + 0.5 - data.left) / data.wide) * 100}%`, top: `${((z + 0.5 - data.top) / data.wide) * 100}%` });
    const inside = (one: { x: number; z: number }) => one.x >= data.left && one.x < data.left + data.wide && one.z >= data.top && one.z < data.top + data.wide;
    const died = body.died && body.died.world === spot.world && inside(body.died) ? body.died : null;

    return (
        <div className='plrs-map'>
            <div className='plrs-map-field' dir='ltr' role='img' aria-label={t('map_of', { name, x: spot.x, z: spot.z })}>
                <img src={data.picture ?? ''} alt='' draggable={false} />
                {died && <span className='plrs-map-died' style={at(died.x, died.z)} />}
                {inside(spot) && <span className='plrs-map-here' style={at(spot.x, spot.z)} />}
            </div>
            <ul className='plrs-map-key plrs-quiet'>
                <li><span className='plrs-map-here' aria-hidden /><bdi>{name}</bdi></li>
                {died && <li><span className='plrs-map-died' aria-hidden />{t('died')}</li>}
            </ul>
            <div className='plrs-kinds' role='group' aria-label={t('map_wide')}>
                {[256, 512, 1024].map((one) => (
                    <button key={one} type='button' className='plrs-kind plrs-number' aria-pressed={wide === one} onClick={() => setWide(one)}>{t('map_blocks', { count: one })}</button>
                ))}
            </div>
            <p className='plrs-quiet'>{data.at ? t('map_from', { when: exactly(data.at, locale) }) : ''} {worlds}</p>
        </div>
    );
}
