import { Alert, Button, Card, PanelLink, Select } from '@pterodactyl/sdk';
import { useState, type CSSProperties, type KeyboardEvent } from 'react';
import { usePlace, useRegulars, type Regular, type Week } from './api';
import { Nothing, Problem, Waiting } from './Page';
import { listed } from './texts';
import { dayName, length, shortDay } from './when';
import { useWords } from './words';

const FIRST = 50;

/** The hours of the week as a table of colour: the stronger, the more were there. The full and the quiet hour are said in words. */
function Hours({ week }: { week: Week }) {
    const { t, locale, dir } = useWords();
    const [at, setAt] = useState<[number, number] | null>(null);
    // The fifth of January 1970 was a Monday.
    const day = (n: number, long = false) => new Intl.DateTimeFormat(locale, { weekday: long ? 'long' : 'short', timeZone: 'UTC' }).format(new Date((4 + n) * 86_400_000));
    const hour = (n: number) => `${String(n % 24).padStart(2, '0')}:00`;
    const number = (n: number) => n.toLocaleString(locale, { maximumFractionDigits: 1 });
    const all = week.mean.flatMap((row, d) => row.map((mean, h) => ({ d, h, mean })));
    const most = Math.max(...all.map((one) => one.mean), 0.1);
    const full = all.reduce((a, b) => (b.mean > a.mean ? b : a));
    const quiet = all.reduce((a, b) => (b.mean < a.mean ? b : a));
    const says = ([d, h]: [number, number]) => t('week_at', { day: day(d, true), from: hour(h), to: hour(h + 1), mean: number(week.mean[d]![h]!), most: number(week.most[d]![h]!) });
    const move = (event: KeyboardEvent) => {
        const side = dir === 'rtl' ? -1 : 1;
        const step = { ArrowDown: [1, 0], ArrowUp: [-1, 0], ArrowRight: [0, side], ArrowLeft: [0, -side] }[event.key];
        if (!step) return;
        event.preventDefault();
        const [d, h] = at ?? [full.d, full.h];
        setAt([(d + step[0]! + 7) % 7, (h + step[1]! + 24) % 24]);
    };

    return (
        <Card className='plrs-part plrs-week'>
            <h2 className='plrs-part-title'>{t('week_title')}</h2>
            <p className='plrs-week-full'>{t('week_full', { day: day(full.d, true), from: hour(full.h), to: hour(full.h + 1), mean: number(full.mean) })}</p>
            {quiet.mean < full.mean && <p className='plrs-quiet'>{t('week_quiet', { day: day(quiet.d, true), from: hour(quiet.h), to: hour(quiet.h + 1), mean: number(quiet.mean) })}</p>}
            <div className='plrs-week-grid' role='group' tabIndex={0} aria-label={t('week_title')} aria-describedby='plrs-week-says' onKeyDown={move} onPointerLeave={() => setAt(null)} onBlur={() => setAt(null)}>
                {week.mean.map((row, d) => (
                    <div key={d} className='plrs-week-day'>
                        <span className='plrs-week-name'>{day(d)}</span>
                        {row.map((mean, h) => (
                            <span key={h} className='plrs-week-hour' data-at={at?.[0] === d && at[1] === h ? '' : undefined} data-none={mean === 0 || undefined} style={{ '--full': `${Math.round(12 + (mean / most) * 88)}%` } as CSSProperties} onPointerEnter={() => setAt([d, h])} onPointerDown={() => setAt([d, h])} />
                        ))}
                    </div>
                ))}
                <div className='plrs-week-day plrs-week-clock' aria-hidden>
                    <span />
                    {[0, 6, 12, 18].map((h) => <span key={h} className='plrs-number'><bdi>{hour(h)}</bdi></span>)}
                </div>
            </div>
            <p id='plrs-week-says' className='plrs-quiet plrs-week-says' aria-live='polite'>{at ? says(at) : t('week_note', { count: week.days })}</p>
        </Card>
    );
}

type Order = 'visits' | 'days' | 'seconds' | 'last';

/** Who came how often, on how many days, and for how long. */
export default function Often() {
    const { t, locale } = useWords();
    const [place, go, to] = usePlace();
    const days = place.often ?? 30;
    const { data, error, isPending, isFetching, refetch } = useRegulars(days);
    const [order, setOrder] = useState<Order>('visits');
    const [all, setAll] = useState(false);
    if (isPending) return <Waiting />;
    if (!data) return <Problem error={error} again={() => void refetch()} />;
    const by = (a: Regular, b: Regular) => (order === 'last' ? b.last.localeCompare(a.last) : b[order] - a[order]);
    const people = [...data.people].sort(by);

    return (
        <>
            <div className='plrs-tools'>
                <div className='plrs-sort' role='group' aria-label={t('often_span')}>
                    <Select value={days} onChange={(value) => go({ tab: 'history', often: Number(value) as 7 | 30 | 90 }, true)} options={[7, 30, 90].map((one) => ({ value: one, label: t('last_days', { count: one }) }))} />
                </div>
                <div className='plrs-sort' role='group' aria-label={t('sort')}>
                    <Select value={order} onChange={(value) => setOrder(value as Order)} options={(['visits', 'days', 'seconds', 'last'] as const).map((one) => ({ value: one, label: t(`often_${one}`) }))} />
                </div>
            </div>
            {!data.whole && (
                <Alert type='info' className='plrs-cut'>
                    {t('often_part')} <Button.Text isLoading={isFetching} onClick={() => void refetch()}>{t('often_more')}</Button.Text>
                </Alert>
            )}
            {data.week && data.week.days >= 2 && <Hours week={data.week} />}
            {people.length === 0 ? (
                <Nothing title={t('day_empty')} text={t('often_none')} />
            ) : (
                <ul className='plrs-lines'>
                    {(all ? people : people.slice(0, FIRST)).map((one) => (
                        <li key={one.name} className='plrs-line'>
                            <div className='plrs-line-top'>
                                <PanelLink className='plrs-line-name' data-who={one.name} destination={to({ tab: 'history', often: days, who: one.name })}><bdi>{one.name}</bdi></PanelLink>
                                <span className='plrs-quiet plrs-number'>{length(one.seconds, locale)}</span>
                            </div>
                            <p className='plrs-quiet plrs-number'>{listed([t('often_visits_of', { count: one.visits }), t('often_days_of', { count: one.days }), t('often_last_of', { when: shortDay(one.last, locale) })], locale)}</p>
                        </li>
                    ))}
                </ul>
            )}
            {!all && people.length > FIRST && <button type='button' className='plrs-more plrs-more-start' onClick={() => setAll(true)}>{t('show_all_of', { count: people.length })}</button>}
            {data.from && <p className='plrs-quiet'>{t('often_from', { day: dayName(data.from, locale) })}</p>}
        </>
    );
}
