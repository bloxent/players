import { Alert, Button, Dialog, Input, Select, useDebouncedCallback } from '@pterodactyl/sdk';
import { useId, useState } from 'react';
import { useAddresses, type Known } from './api';
import { Field, lengths, useDo } from './Ask';
import { mark } from './mark';
import { Nothing, Problem, Waiting } from './Page';
import { exactly, written } from './when';
import { useWords } from './words';

const four = /^(?:(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)(?:\.|$)){4}$/;

/** The addresses the server keeps out. Only for people with the right to see addresses. */
export default function Addresses({ known }: { known: Known }) {
    const { t, locale } = useWords();
    const { doing, busy } = useDo();
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [asks, setAsks] = useState(false);
    const later = useDebouncedCallback((text: string) => { setSearch(text.trim()); setPage(1); }, 300);
    const { data, error, isPending, isPlaceholderData, refetch } = useAddresses(search, page);
    const may = known.can.actions.includes('ban-ip');
    const ready = known.state === 'running' || known.state === 'offline';
    if (isPending) return <Waiting />;
    if (!data) return <Problem error={error} again={() => void refetch()} />;

    return (
        <>
            <div className='plrs-tools'>
                <Input className='plrs-search' type='search' maxLength={64} placeholder={t('ip_search')} aria-label={t('ip_search')} onChange={(event) => later(event.currentTarget.value)} />
                {may && <Button disabled={!ready} onClick={() => setAsks(true)}>{t('ip_add')}</Button>}
            </div>
            {data.problem && <Alert type='warning' className='plrs-broken'>{t(`file_${data.problem}`, { file: 'banned-ips.json' })}</Alert>}
            {data.list.length === 0 ? (
                data.problem ? null : <Nothing title={t(data.all ? 'none' : 'ip_none')} text={t(data.all ? 'ip_not_found' : 'ip_none_text')} />
            ) : (
                <ul className='plrs-list' aria-busy={isPlaceholderData}>
                    {data.list.map((one) => (
                        <li key={one.ip} className='plrs-row plrs-ip'>
                            <span className='plrs-row-text'>
                                <span className='plrs-name plrs-number' dir='ltr'>{one.ip}</span>
                                {one.reason && <span className='plrs-quiet'><bdi>{one.reason}</bdi></span>}
                                <span className='plrs-quiet'>{one.expires && one.expires !== 'forever' ? t('ban_until', { date: written(one.expires, locale) }) : t('ban_since', { date: written(one.created, locale), name: `\u2068${one.source}\u2069` })}</span>
                            </span>
                            {may && <Button isSecondary disabled={!ready || busy} onClick={() => void doing({ action: 'pardon-ip', ip: one.ip })}>{t('unban')}</Button>}
                        </li>
                    ))}
                </ul>
            )}
            {data.pages > 1 && (
                <div className='plrs-pages'>
                    <Button isSecondary disabled={data.page <= 1} onClick={() => setPage(data.page - 1)}>{t('before')}</Button>
                    <span className='plrs-number'>{t('page', { page: data.page, pages: data.pages })}</span>
                    <Button isSecondary disabled={data.page >= data.pages} onClick={() => setPage(data.page + 1)}>{t('next')}</Button>
                </div>
            )}
            <p className='plrs-quiet'>{t('ip_about')}</p>
            {asks && <AskAddress off={known.state === 'offline'} onClose={() => setAsks(false)} />}
        </>
    );
}

/** With a name: the address this person plays from now. The server knows it, the page never shows it. */
export function AskAddress({ name, off, onClose }: { name?: string; off: boolean; onClose: () => void }) {
    const { t, dir, locale } = useWords();
    const { doing, busy } = useDo();
    const form = useId();
    const [ip, setIp] = useState('');
    const [text, setText] = useState('');
    const [hours, setHours] = useState(0);
    const [problem, setProblem] = useState('');
    const bad = name === undefined && !four.test(ip.trim());

    return (
        <Dialog open onClose={onClose} preventExternalClose={busy} title={name ? t('ip_of', { name }) : t('ip_add')} description={t(name ? 'ip_of_text' : 'ip_add_text')}>
            <form
                id={form}
                ref={mark}
                className='plrs-ask'
                dir={dir}
                onSubmit={async (event) => {
                    event.preventDefault();
                    if (busy || bad) return;
                    setProblem('');
                    if (await doing({ action: 'ban-ip', ...(name ? { name } : { ip: ip.trim() }), text: text.trim() || undefined, hours: hours || undefined }, setProblem)) onClose();
                }}
            >
                {!name && (
                    <Field label={t('ip')} note={t('ip_note')}>
                        {(id, note) => <Input id={id} aria-describedby={note} value={ip} maxLength={15} dir='ltr' inputMode='decimal' autoComplete='off' spellCheck={false} onChange={(event) => { setIp(event.currentTarget.value); setProblem(''); }} />}
                    </Field>
                )}
                <Field label={t('reason')}>{(id) => <Input id={id} value={text} maxLength={200} onChange={(event) => setText(event.currentTarget.value)} />}</Field>
                <Field label={t('length')} note={hours ? t('length_note', { date: exactly(Date.now() / 1000 + hours * 3600, locale) }) : undefined}>
                    {(id) => <Select id={id} value={hours} onChange={(value) => setHours(Number(value))} options={[{ value: 0, label: t('forever') }, ...lengths.map(([count, unit, times]) => ({ value: count * times, label: new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'long' }).format(count) }))]} />}
                </Field>
                {off && <p className='plrs-quiet'>{t('next_start')}</p>}
                {problem && <p className='plrs-wrong' role='alert'>{problem}</p>}
            </form>
            <Dialog.Footer>
                <Button.Text onClick={onClose} disabled={busy}>{t('cancel')}</Button.Text>
                <Button type='submit' form={form} color='red' disabled={bad} isLoading={busy}>{t('do_ban_ip')}</Button>
            </Dialog.Footer>
        </Dialog>
    );
}
