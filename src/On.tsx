import { http, PanelLink, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { address } from './api';
import { useWords } from './words';

interface Found {
    count: number;
    max: number | null;
    names?: string[];
}

/** A line above the console: who is on. It never writes into the console it stands above. */
export function Strip() {
    const { t, dir, loaded } = useWords();
    const { uuid, identifier } = useCurrentServerRequired().attributes;
    const { data } = useQuery({
        queryKey: ['players', uuid, 'on'],
        queryFn: async () => (await http.get<{ on: Found | null }>(`${address(uuid)}/on`)).data.on,
        refetchInterval: 60_000,
        retry: false,
    });
    if (!loaded || !data) return null;
    const names = data.names ?? [];
    const to = (who?: string) => ({ extension: 'players', screen: 'main', params: { id: identifier }, search: who ? { who } : {} });
    return (
        <div className='plrs-strip' dir={dir}>
            <span className='plrs-dot' data-on aria-hidden />
            <PanelLink className='plrs-strip-count' destination={to()}>{data.max ? t('now_of', { count: data.count, max: data.max }) : t('now', { count: data.count })}</PanelLink>
            {names.length > 0 && (
                <ul>
                    {names.slice(0, 8).map((name) => <li key={name}><PanelLink destination={to(name)}><bdi>{name}</bdi></PanelLink></li>)}
                    {data.count > Math.min(8, names.length) && <li className='plrs-quiet'>{t('and_more', { count: data.count - Math.min(8, names.length) })}</li>}
                </ul>
            )}
        </div>
    );
}

let waiting: Map<string, ((found: Found | null) => void)[]> | null = null;

/** Every server of the list asks at the same moment. They go out together, as one question. */
function together(uuid: string): Promise<Found | null> {
    return new Promise((done) => {
        if (!waiting) {
            const mine = (waiting = new Map<string, ((found: Found | null) => void)[]>());
            setTimeout(async () => {
                waiting = null;
                const all = [...mine.keys()];
                for (let n = 0; n < all.length; n += 100) {
                    const servers = all.slice(n, n + 100);
                    const roost = (window as unknown as { SiteConfiguration?: { extensions?: { id: string }[] } }).SiteConfiguration?.extensions?.some((one) => one.id === 'roost') ? 1 : 0;
                    const said = await http.get<{ on: Record<string, Found> }>('/api/client/extensions/players/on', { params: { servers, roost } }).then(({ data }) => data.on, () => ({}) as Record<string, Found>);
                    for (const one of servers) mine.get(one)?.forEach((tell) => tell(said[one] ?? null));
                }
            }, 40);
        }
        waiting.set(uuid, [...(waiting.get(uuid) ?? []), done]);
    });
}

/** Beside the name of a server in the list. */
export function Tile({ uuid }: { uuid: string }) {
    const { t, dir, loaded } = useWords();
    const { data } = useQuery({ queryKey: ['players', uuid, 'tile'], queryFn: () => together(uuid), refetchInterval: 60_000, staleTime: 50_000, retry: false });
    if (!loaded || !data) return null;
    return <span className='plrs-aside' dir={dir}>{data.max ? t('now_of', { count: data.count, max: data.max }) : t('now', { count: data.count })}</span>;
}
