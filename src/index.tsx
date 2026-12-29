import './styles.css';
import { definePterodactylExtension, http, useCurrentServerRequired, type ScreenContext } from '@pterodactyl/sdk';
import { useQuery, useSuspenseQuery } from '@tanstack/react-query';
import { askHere, hereKey, type Here } from './here';
import { Strip, Tile } from './On';
import { useOpen, useSaid } from './plans';
import { named } from './named';

/** The menu shows Players only for servers that look like Minecraft. */
function useIsHere({ server, user }: ScreenContext): boolean {
    const uuid = server?.attributes.uuid;
    // Where Plans has closed Players, its own question would be refused: it is not asked.
    const open = useOpen('players', server);
    // Mostly the panel has said it with the server. The two questions below are for where it has not.
    const said = useSaid<Here>('players', uuid);

    // Where the owner described the game and Plans keeps it closed, an administrator still sees the page: it says where to open it.
    const told = useSuspenseQuery({
        queryKey: ['players', uuid, 'closed', !said && !open && user.rootAdmin],
        queryFn: async () => (uuid && !said && !open && user.rootAdmin ? (await http.get<{ here: boolean }>(`/api/client/extensions/players/closed/${uuid}`)).data.here : false),
        staleTime: 600_000,
        retry: false,
    }).data;

    const here = useSuspenseQuery({
        queryKey: hereKey(uuid, open && !said),
        queryFn: async () => (uuid && open && !said ? await askHere(uuid) : { here: false }),
        staleTime: 600_000,
        retry: false,
    }).data.here;

    return said ? said.here : here || told;
}

/** The owner can switch off that the number stands in other pages. Then nothing is asked. */
const shown = () => (window as unknown as { SiteConfiguration?: { extensions?: { id: string; config?: { strip?: boolean } }[] } }).SiteConfiguration?.extensions?.find((one) => one.id === 'players')?.config?.strip !== false;

/** Only where Players is in the menu, which was worked out already. */
function Above() {
    const { uuid } = useCurrentServerRequired().attributes;
    const open = useOpen('players', uuid);
    const said = useSaid<Here>('players', uuid);
    const asked = useQuery({ queryKey: hereKey(uuid, true), queryFn: () => askHere(uuid), enabled: open && !said, staleTime: 600_000, retry: false });
    return open && (said ?? asked.data)?.here ? <Strip /> : null;
}

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('main', named(() => import('./Page')), { visible: useIsHere });
        if (!shown()) return;
        slots.register('server.console.before', Above);
        slots.register('dashboard.serverRow.name.after', ({ data }) => (data ? <Tile uuid={data.attributes.uuid} /> : null));
    },
});
