import { http, httpErrorToHuman } from '@pterodactyl/sdk';
import { createContext, useContext, useMemo } from 'react';
import type { Say } from './words';

export type Form = 'json' | 'zrzur';
export interface Sender {
    id: number;
    name: string;
    form: Form;
    host: string;
    secure: boolean;
    language: string;
    /** names, or only "*" */
    kinds: string[];
    servers: { id: number; name: string }[] | null;
    ips: boolean;
    on: boolean;
    by: string;
    stops: string | null;
    failures: number;
    failing: string | null;
    good: string | null;
    /** until when the old key signs beside the new one */
    old: string | null;
    waiting: number;
    missed: number;
}
export interface All {
    senders: Sender[];
    most: number;
    days: number;
    hours: number;
    dead: number;
    http: boolean;
    language: string;
    /** addresses of owners, for administrators */
    elsewhere: number;
}
export interface Kind {
    kind: string;
    group: string;
    sentence: string;
    example: Record<string, unknown>;
}
export interface Kinds {
    kinds: Kind[];
    /** names in the activity log nobody described */
    seen: string[];
}
export interface Post {
    id: number;
    kind: string;
    sentence: string | null;
    uuid: string;
    at: string;
    server: string | null;
    who: string | null;
    number: number;
    test: boolean;
    again: boolean;
    state: 'waiting' | 'busy' | 'sent' | 'failed' | 'dropped';
    note: string | null;
    code: number | null;
    ms: number | null;
    tries: number;
    made: string;
    due: string | null;
    done: string | null;
}
export interface Whole extends Post {
    body: string;
    headers: Record<string, string>;
    answer: string | null;
}
export interface Check {
    name: string;
    ok: boolean;
    ms: number;
    note: string | null;
}
export interface Look {
    status: 'ok' | 'trouble';
    checked_at: string;
    checks: Check[];
    nodes: (Check & { id: number })[];
}
export interface WellState {
    mode: 'off' | 'key' | 'word';
    up: string;
    well: string;
    fresh: number;
    nodes: boolean;
    disk: number;
    key?: string | null;
}
export const GROUPS = ['servers', 'power', 'backups', 'files', 'databases', 'schedules', 'people', 'signin', 'nodes', 'panel', 'others'];

/** Where the routes are, and whether this is the page of the whole panel. */
export const Place = createContext({ at: '', whole: false });
export const useWhole = () => useContext(Place).whole;

/** A page of HTML with a 200 (a proxy, a maintenance page) is not an answer, and would break the page that reads it. */
function answer<T>({ data }: { data: T }): T {
    if (typeof data === 'string' && data !== '') throw new Error('Not an answer');
    return data;
}

export function useApi() {
    const { at } = useContext(Place);
    return useMemo(
        () => ({
            key: (...of: unknown[]) => ['hooks', at, ...of],
            get: async <T>(path: string, params?: object) => answer(await http.get<T>(at + path, { params })),
            post: async <T>(path: string, body: object = {}) => answer(await http.post<T>(at + path, body)),
            put: async <T>(path: string, body: object = {}) => answer(await http.put<T>(at + path, body)),
            remove: async (path: string) => {
                await http.delete(at + path);
            },
        }),
        [at],
    );
}

const stop = (error: unknown) => (error as { response?: { data?: { stop?: string; about?: Record<string, string | number> } } } | null)?.response?.data;

/** Fields a refused word belongs to, so that it stands where something can be changed. */
const fields: Record<string, string> = { name: 'name', kinds: 'kinds', servers: 'servers', address: 'url', address_name: 'url', address_zrzur: 'url', https: 'url', port: 'url', private: 'url', unknown: 'url', silent: 'url', unreachable: 'url', itself: 'url' };
export const fieldOf = (error: unknown): string | undefined => fields[stop(error)?.stop ?? ''];

/** Our own answers carry a word when something cannot be done; the languages have a sentence for each. */
export function problem(t: Say, error: unknown): string {
    const { stop: word, about = {} } = stop(error) ?? {};
    if (typeof word === 'string') {
        const said = t(`stops.${word}`, { count: '', ports: '', ...about });
        return said === `stops.${word}` ? t('stops.other') : said;
    }
    // What the panel says itself is kept. A proxy's error page, a broken line and "Too Many Attempts." are no sentences for people.
    const status = (error as { response?: { status?: number } } | null)?.response?.status;
    if (status === 429) return t('stops.slowly');
    return status && status < 500 ? httpErrorToHuman(error) : t('stops.no_answer');
}
