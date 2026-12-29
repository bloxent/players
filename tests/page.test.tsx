import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { type ReactElement, Suspense } from 'react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import type { Body, Card } from '../src/api';
import Bag from '../src/Bag';
import Often from '../src/Often';
import { answers, calls, go, speaks } from './sdk';

const at = '/api/client/servers/server-uuid/extensions/players';
const box = { id: 'minecraft:shulker_box', name: 'Shulker Box', count: 1, at: 'container.0', mark: 'b'.repeat(16), inside: [{ id: 'minecraft:diamond', name: 'Diamond', count: 12, slot: 4 }] };
const bread = { id: 'minecraft:bread', name: 'Bread', count: 3, at: 'container.1', mark: 'c'.repeat(16) };
const bundle = { id: 'minecraft:bundle', name: 'Bundle', count: 1, at: 'container.2', mark: 'd'.repeat(16), inside: [{ id: 'minecraft:dirt', name: 'Dirt', count: 9, slot: 0 }] };
const body = { worn: [], hotbar: [box, bread, bundle], pack: [], ender: [] } as unknown as Body;
const about = { game: 'java', state: 'running', person: { name: 'Ada', id: null }, desk: { moves: true, counts: true, effects: [] }, can: { actions: ['take', 'amount', 'put', 'move'] } } as unknown as Card;

beforeEach(() => {
    calls.length = 0;
    speaks.locale = 'en';
    Object.keys(answers).forEach((key) => delete answers[key]);
    answers[`post ${at}/do`] = { how: 'command', ok: true, said: null };
    (window as any).matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
    HTMLElement.prototype.scrollIntoView = () => {};
});
afterEach(cleanup);
const show = (what: ReactElement) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><Suspense>{what}</Suspense></QueryClientProvider>);
const slot = (place: string, root: ParentNode = document) => root.querySelector<HTMLElement>(`[data-at="${place}"]`)!;
const sent = () => calls.filter((one) => one.method === 'post').map((one) => one.data);

describe('a box', () => {
    it('is laid out with its 27 places, and what lies in it can be taken', async () => {
        show(<Bag about={about} body={body} why={null} />);
        fireEvent.click(slot('container.0'));
        const dialog = await screen.findByRole('dialog');
        expect(dialog.querySelectorAll('[data-at^="container.0/"]')).toHaveLength(27);
        fireEvent.click(slot('container.0/4', dialog));
        fireEvent.click(await screen.findByRole('button', { name: /Take/ }));
        const sure = screen.queryAllByRole('button', { name: /Take/ });
        if (sent().length === 0) fireEvent.click(sure[sure.length - 1]!);
        await waitFor(() => expect(sent()).toHaveLength(1));
        expect(sent()[0]).toMatchObject({ action: 'take', name: 'Ada', slot: 'container.0/4', mark: box.mark });
    });
    it('says what a thing in it is, under the mouse', async () => {
        show(<Bag about={about} body={body} why={null} />);
        fireEvent.click(slot('container.0'));
        const dialog = await screen.findByRole('dialog');
        fireEvent.pointerEnter(slot('container.0/4', dialog), { pointerType: 'mouse' });
        expect((await within(dialog).findByRole('tooltip')).textContent).toContain('Diamond');
    });
    it('gets a thing that was picked up, with the signs of both', async () => {
        show(<Bag about={about} body={body} why={null} />);
        fireEvent.click(slot('container.1'));
        fireEvent.click(await screen.findByRole('button', { name: 'Move' }));
        fireEvent.click(slot('container.0'));
        const dialog = await screen.findByRole('dialog');
        expect(dialog.textContent).toContain('Where in it should Bread go?');
        fireEvent.click(slot('container.0/7', dialog));
        await waitFor(() => expect(sent()).toHaveLength(1));
        expect(sent()[0]).toMatchObject({ action: 'move', slot: 'container.1', mark: bread.mark, goal: 'container.0/7', goal_mark: box.mark });
    });
    it('gives a thing back to an empty place of the pack', async () => {
        show(<Bag about={about} body={body} why={null} />);
        fireEvent.click(slot('container.0'));
        fireEvent.click(slot('container.0/4', await screen.findByRole('dialog')));
        fireEvent.click(await screen.findByRole('button', { name: 'Move' }));
        fireEvent.click(slot('container.20'));
        await waitFor(() => expect(sent()).toHaveLength(1));
        expect(sent()[0]).toMatchObject({ slot: 'container.0/4', mark: box.mark, goal: 'container.20' });
    });
    it('shows a bundle with one place more than it holds', async () => {
        show(<Bag about={about} body={body} why={null} />);
        fireEvent.click(slot('container.2'));
        expect((await screen.findByRole('dialog')).querySelectorAll('[data-at^="container.2/"]')).toHaveLength(2);
    });
    it('is only looked at by somebody who may not change it', async () => {
        show(<Bag about={{ ...about, can: { actions: [] } } as unknown as Card} body={body} why='no' />);
        fireEvent.click(slot('container.0'));
        const dialog = await screen.findByRole('dialog').catch(() => null);
        expect(dialog && within(dialog).queryByRole('button', { name: 'Move' })).toBeNull();
    });
});

describe('the hours of the week', () => {
    const week = { mean: Array.from({ length: 7 }, (_, d) => Array.from({ length: 24 }, (_, h) => (d === 5 && h === 20 ? 14.5 : d === 1 && h === 4 ? 0 : 1))), most: Array.from({ length: 7 }, () => Array(24).fill(3)), days: 30 };
    beforeEach(() => {
        go({ search: { tab: 'history', often: 30 } });
        answers[`get ${at}/regulars`] = { people: [{ name: 'Ada', visits: 2, days: 2, seconds: 7200, last: '2026-12-20T00:30:00' }], found: 1, from: '2026-11-28', whole: true, week };
    });
    it('say the full and the quiet one, and any that is pressed', async () => {
        show(<Often />);
        expect((await screen.findByText(/Fullest/)).textContent).toBe('Fullest: Saturday, 20:00 to 21:00, 14.5 on average.');
        expect(screen.getByText(/Quietest/).textContent).toContain('Tuesday, 04:00 to 05:00, 0 on average');
        expect(document.querySelectorAll('.plrs-week-hour')).toHaveLength(168);
        fireEvent.pointerDown(document.querySelectorAll('.plrs-week-hour')[0]!);
        expect(document.getElementById('plrs-week-says')!.textContent).toBe('Monday, 00:00 to 01:00: 1 on average, 3 at most.');
    });
    it('move with the arrow keys the way the page reads', async () => {
        speaks.locale = 'ar';
        show(<Often />);
        const grid = await waitFor(() => document.querySelector('.plrs-week-grid') ?? Promise.reject(new Error('not there')));
        fireEvent.keyDown(grid, { key: 'ArrowLeft' });
        const chosen = [...document.querySelectorAll('.plrs-week-hour')].findIndex((one) => one.hasAttribute('data-at'));
        expect(chosen).toBe(5 * 24 + 21);
    });
    it('are not shown where the logs do not tell them', async () => {
        answers[`get ${at}/regulars`] = { people: [], found: 0, from: null, whole: true, week: null };
        show(<Often />);
        await screen.findByText(/Nobody came in this time/);
        expect(document.querySelector('.plrs-week')).toBeNull();
    });
});
