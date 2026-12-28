import { Alert, Button, PanelLink, Select } from '@pterodactyl/sdk';
import { useState } from 'react';
import { usePlace, useRegulars, type Regular } from './api';
import { Nothing, Problem, Waiting } from './Page';
import { dayName, length, shortDay } from './when';
import { useWords } from './words';

const FIRST = 50;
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
                            <p className='plrs-quiet plrs-number'>{t('often_visits_of', { count: one.visits })}, {t('often_days_of', { count: one.days })}, {t('often_last_of', { when: shortDay(one.last, locale) })}</p>
                        </li>
                    ))}
                </ul>
            )}
            {!all && people.length > FIRST && <button type='button' className='plrs-more plrs-more-start' onClick={() => setAll(true)}>{t('show_all_of', { count: people.length })}</button>}
            {data.from && <p className='plrs-quiet'>{t('often_from', { day: dayName(data.from, locale) })}</p>}
        </>
    );
}
