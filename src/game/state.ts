import { http, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useSyncExternalStore } from 'react';
import { address } from '../api';
import { FORMAT, open, type Pack, type Texture } from './pack.ts';

/** Why the signs of this extension stand there instead of the game's pictures. */
export type Why = 'switched' | 'eula' | 'away' | 'broken' | 'room' | 'unable';
export type Game = { state: 'waiting' } | { state: 'ready'; pack: Pack } | { state: 'off'; why: Why };
type Said = { state: 'ready'; version: string; format: number } | { state: 'waiting' } | { state: 'off'; why: Why };

/** Opened once for each version, however many servers and pages show it. */
const packs = new Map<string, Promise<Pack>>();

async function load(uuid: string, version: string): Promise<Pack> {
    const { data } = await http.get<ArrayBuffer>(`${address(uuid)}/pictures/pack`, { params: { version, format: FORMAT }, responseType: 'arraybuffer' });
    const whole = await new Response(new Blob([data]).stream().pipeThrough(new DecompressionStream('gzip'))).arrayBuffer();
    return open(new Uint8Array(whole));
}

/** Since when a server waits. A slow line gets a version in some goes of a minute. */
const since = new Map<string, number>();
const LONG = 150_000;

/** The game's pictures of this server's version, once the panel has them. */
export function useGame(): Game {
    const { uuid } = useCurrentServerRequired().attributes;
    const able = typeof DecompressionStream !== 'undefined';
    const said = useQuery({
        queryKey: ['players', uuid, 'pictures'],
        queryFn: async () => (await http.get<Said>(`${address(uuid)}/pictures`)).data,
        enabled: able,
        staleTime: 300_000,
        retry: 1,
        // The panel is getting them: a few seconds the first time a version is seen, and never again.
        refetchInterval: ({ state: { data, dataUpdateCount } }) => (data?.state === 'waiting' ? (dataUpdateCount < 20 ? 1500 : 10_000) : false),
    });
    const version = said.data?.state === 'ready' && said.data.format === FORMAT ? said.data.version : null;
    const pack = useQuery({
        queryKey: ['players', 'pack', version],
        queryFn: async () => {
            const known = packs.get(version!) ?? load(uuid, version!);
            packs.set(version!, known);
            try {
                return await known;
            } catch (error) {
                packs.delete(version!);
                throw error;
            }
        },
        enabled: version !== null,
        staleTime: Infinity,
        gcTime: Infinity,
        retry: 1,
        structuralSharing: false,
    });
    if (!able) return { state: 'off', why: 'unable' };
    if (pack.data) return { state: 'ready', pack: pack.data };
    if (said.data?.state === 'off') return said.data;
    // Nobody does the panel's work in the queue, or the pictures lie on another machine: an empty bag for ever would be worse than our signs.
    if (said.data?.state === 'waiting') {
        const from = since.get(uuid) ?? Date.now();
        since.set(uuid, from);
        if (Date.now() - from > LONG) return { state: 'off', why: 'away' };
    } else if (said.data) since.delete(uuid);
    return said.isError || pack.isError || (said.data?.state === 'ready' && version === null) ? { state: 'off', why: 'away' } : { state: 'waiting' };
}

/** Heads with a skin of their own: asked for when one is drawn, and drawn again when it is there. */
const heads = new Map<string, Texture | null>();
const told = new Set<() => void>();
let count = 0;
const listen = (tell: () => void) => { told.add(tell); return () => { told.delete(tell); }; };
export const useHeads = () => useSyncExternalStore(listen, () => count);

export function head(uuid: string, key: string): Texture | null {
    const known = heads.get(key);
    if (known !== undefined) return known;
    heads.set(key, null);
    void http.get<{ head: string | null }>(`${address(uuid)}/pictures/skin`, { params: key.includes('-') ? { who: key } : { skin: key } }).then(({ data }) => {
        if (!data.head) return;
        // Only the upper quarter comes: there are the head and its hat.
        const at = new Uint8Array(64 * 64 * 4);
        at.set(Uint8Array.from(atob(data.head), (one) => one.charCodeAt(0)));
        heads.set(key, { w: 64, h: 64, at });
        count++;
        told.forEach((tell) => tell());
    }, () => undefined);
    return null;
}
