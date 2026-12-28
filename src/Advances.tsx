import { Button, Card, Dialog, Input } from '@pterodactyl/sdk';
import { useId, useState } from 'react';
import { useAdvances, why as wrong, type Advance, type Card as About } from './api';
import { useDo } from './Ask';
import { AdvanceSign } from './game/Signs';
import { mark } from './mark';
import { Waiting } from './Page';
import { exactly } from './when';
import { useWords } from './words';

const own = ['story', 'nether', 'end', 'adventure', 'husbandry'];

/** What somebody has reached. Read only when somebody asks for it. */
export default function Advances({ about, who }: { about: About; who: string }) {
    const { t, locale } = useWords();
    const { doing, busy } = useDo();
    const [open, setOpen] = useState(false);
    const [group, setGroup] = useState<string>();
    const [search, setSearch] = useState('');
    const [all, setAll] = useState(false);
    const { data, error, isPending } = useAdvances(who, open);
    const field = useId();
    const { person, can, state } = about;
    const name = person.name ?? '';
    if (!person.id || !about.desk.advancements || (!person.played && !person.online)) return null;
    const there = person.online && state === 'running';
    const may = (action: 'grant' | 'revoke') => can.actions.includes(action) && name !== '' && (there || (action === 'revoke' && (state === 'running' || state === 'offline')));
    const had = data && data.why === undefined ? data : undefined;
    const groups = had ? [...new Set(had.list.map((one) => one.group))] : [];
    const called = (one: string) => (own.includes(one) ? t(`adv_${one}`) : one);
    const chosen = group && groups.includes(group) ? group : groups[0];
    const wanted = search.trim().toLowerCase();
    const list = (had?.list ?? []).filter((one) => (wanted ? `${one.name ?? ''} ${one.id}`.toLowerCase().includes(wanted) : one.group === chosen));
    const total = had?.list.filter((one) => one.done).length ?? 0;

    return (
        <Card className='plrs-part plrs-part-advances'>
            <div className='plrs-part-top'>
                <h2 className='plrs-part-title'>{t('advances')}</h2>
                {open ? had && total > 0 && may('revoke') && <Button.Text disabled={busy} onClick={() => setAll(true)}>{t('adv_reset')}</Button.Text> : <Button isSecondary onClick={() => setOpen(true)}>{t('adv_show')}</Button>}
            </div>
            {!open ? (
                <p className='plrs-quiet'>{t('adv_text')}</p>
            ) : isPending ? (
                <Waiting />
            ) : !data ? (
                <p className='plrs-wrong' role='alert'>{wrong(error, t)}</p>
            ) : data.why !== undefined ? (
                <p className='plrs-quiet'>{t(`stop.${data.why}`, { about: '' })}</p>
            ) : (
                <>
                    <p className='plrs-quiet'>{t('adv_total', { count: total.toLocaleString(locale), all: data.list.length.toLocaleString(locale) })} {there && t('adv_saved')}</p>
                    <div className='plrs-field'>
                        <label htmlFor={field}>{t('find')}</label>
                        <Input id={field} value={search} maxLength={60} autoComplete='off' spellCheck={false} onChange={(event) => setSearch(event.currentTarget.value)} />
                    </div>
                    {!wanted && (
                        <div className='plrs-kinds' role='group' aria-label={t('advances')}>
                            {groups.map((one) => (
                                <button key={one} type='button' className='plrs-kind' aria-pressed={one === chosen} onClick={() => setGroup(one)}>
                                    <bdi>{called(one)}</bdi> <span className='plrs-number'>{data.groups[one] ?? 0}/{data.list.filter((other) => other.group === one).length}</span>
                                </button>
                            ))}
                        </div>
                    )}
                    {list.length === 0 ? <p className='plrs-quiet'>{t('none')}</p> : <ul className='plrs-advances' aria-busy={busy}>{list.map((one) => <One key={one.id} one={one} />)}</ul>}
                    {data.cut && <p className='plrs-quiet'>{t('adv_cut')}</p>}
                    {!there && can.actions.includes('grant') && <p className='plrs-quiet'>{t('adv_away')}</p>}
                </>
            )}
            {all && (
                <Dialog open onClose={() => setAll(false)} preventExternalClose={busy} title={t('adv_reset_ask', { name })} description={t('adv_reset_text')}>
                    <div ref={mark} className='plrs-ask' />
                    <Dialog.Footer>
                        <Button.Text disabled={busy} onClick={() => setAll(false)}>{t('cancel')}</Button.Text>
                        <Button color='red' isLoading={busy} onClick={async () => (await doing({ action: 'revoke', name, id: person.id ?? undefined, advancement: '*' })) && setAll(false)}>{t('adv_reset')}</Button>
                    </Dialog.Footer>
                </Dialog>
            )}
        </Card>
    );

    function One({ one }: { one: Advance }) {
        const action = one.done || (one.steps > 0 && !may('grant')) ? 'revoke' : 'grant';
        return (
            <li className='plrs-advance'>
                <span className='plrs-dot' data-on={one.done} aria-hidden />
                <AdvanceSign id={one.id} done={one.done} />
                <span className='plrs-row-text'>
                    <span className='plrs-label'><bdi>{one.name ?? one.id}</bdi></span>
                    <span className='plrs-quiet plrs-number' title={one.done && one.at ? exactly(moment(one.at), locale) : undefined}>{one.done ? (one.at ? t('adv_at', { when: new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(moment(one.at) * 1000) }) : t('adv_done')) : one.steps ? t('adv_steps', { count: one.steps }) : t('adv_open')}</span>
                </span>
                {may(action) && <Button isSecondary disabled={busy} aria-label={`${t(action === 'grant' ? 'do_grant' : 'do_revoke')}: ${one.name ?? one.id}`} onClick={() => void doing({ action, name, id: person.id ?? undefined, advancement: one.id })}>{t(action === 'grant' ? 'do_grant' : 'do_revoke')}</Button>}
            </li>
        );
    }
}

/** "2026-12-18 19:42:10 +0000" in seconds. */
const moment = (text: string) => Date.parse(text.replace(' ', 'T').replace(/ ([+-]\d\d)(\d\d)$/, '$1:$2')) / 1000;
