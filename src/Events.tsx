import { Card, Input } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { ChevronDown } from 'lucide-react';
import { useDeferredValue, useId, useMemo, useState } from 'react';
import { GROUPS, useApi, type Kind, type Kinds } from './api';
import { number } from './time';
import { Check, Code, Pending, Picks } from './ui';
import { useWords } from './words';

function useKinds() {
    const { locale } = useWords();
    const api = useApi();
    return useQuery({ queryKey: api.key('kinds', locale), queryFn: () => api.get<Kinds>('/kinds', { language: locale }), staleTime: 300_000 });
}

/** By words of the sentence or of the name, in any order. */
function useFound(all: Kind[], search: string, group: string) {
    const wanted = useDeferredValue(search);
    return useMemo(() => {
        const words = wanted.toLocaleLowerCase().split(/\s+/).filter(Boolean);
        return all.filter((one) => (!group || one.group === group) && words.every((word) => `${one.sentence} ${one.kind}`.toLocaleLowerCase().includes(word)));
    }, [all, wanted, group]);
}

const none: Kind[] = [];

/** Every event there is, with a message as it really looks. */
export function Events() {
    const { t, locale } = useWords();
    const { data, error, refetch } = useKinds();
    const [search, setSearch] = useState('');
    const [group, setGroup] = useState('');
    const found = useFound(data?.kinds ?? none, search, group);
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    const groups = GROUPS.filter((one) => data.kinds.some((kind) => kind.group === one));
    return (
        <>
            <p className='hookx-sentence'>{t('events.about')}</p>
            <Input aria-label={t('events.find')} placeholder={t('events.find')} value={search} onChange={(event) => setSearch(event.target.value)} />
            <Picks one label={t('events.groups')} picked={[group]} options={[{ value: '', label: t('events.all') }, ...groups.map((value) => ({ value, label: t(`groups.${value}`) }))]} onPick={setGroup} />
            <Card>
                <p className='hookx-quiet' role='status'>{t('events.count', { count: number(found.length, locale) })}</p>
                <ul className='hookx-rows'>{found.map((one) => <Event key={one.kind} one={one} />)}</ul>
                {!found.length && <p className='hookx-none'>{t('events.none')}</p>}
            </Card>
            {data.seen.length > 0 && (
                <Card>
                    <div className='hookx-top'><h2>{t('events.seen')}</h2></div>
                    <p className='hookx-quiet hookx-none'>{t('events.seen_about')}</p>
                    <ul className='hookx-seen'>{data.seen.map((one) => <li key={one} className='hookx-kind' dir='ltr'>{one}</li>)}</ul>
                </Card>
            )}
        </>
    );
}

function Event({ one }: { one: Kind }) {
    const { t } = useWords();
    const [open, setOpen] = useState(false);
    const id = useId();
    return (
        <li className='hookx-event'>
            <button type='button' className='hookx-opener' aria-expanded={open} aria-controls={id} onClick={() => setOpen(!open)}>
                <span className='hookx-row-text'>
                    <span className='hookx-event-name'>{one.sentence}</span>
                    <span className='hookx-kind' dir='ltr'>{one.kind}</span>
                </span>
                <ChevronDown aria-hidden />
            </button>
            {open && <div id={id} className='hookx-in'><Code label={t('events.example')} text={JSON.stringify(one.example, null, 2)} /></div>}
        </li>
    );
}

/** The same list to choose from. */
export function PickEvents({ picked, onPick }: { picked: string[]; onPick: (kinds: string[]) => void }) {
    const { t, locale } = useWords();
    const { data, error, refetch } = useKinds();
    const [search, setSearch] = useState('');
    const [group, setGroup] = useState('servers');
    // While somebody searches, everywhere.
    const found = useFound(data?.kinds ?? none, search, search.trim() ? '' : group);
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    const groups = GROUPS.filter((one) => data.kinds.some((kind) => kind.group === one));
    const counts = (one: string) => data.kinds.filter((kind) => kind.group === one && picked.includes(kind.kind)).length;
    const names = found.map((one) => one.kind);
    const whole = names.length > 0 && names.every((one) => picked.includes(one));
    const seen = search.trim() ? data.seen.filter((one) => one.includes(search.trim().toLowerCase())) : data.seen.filter((one) => picked.includes(one));
    return (
        <>
            <Input aria-label={t('events.find')} placeholder={t('events.find')} value={search} onChange={(event) => setSearch(event.target.value)} />
            {!search.trim() && <Picks one label={t('events.groups')} picked={[group]} options={groups.map((value) => ({ value, label: counts(value) ? `${t(`groups.${value}`)} (${number(counts(value), locale)})` : t(`groups.${value}`) }))} onPick={setGroup} />}
            <div className='hookx-picker-top'>
                <p className='hookx-quiet' role='status'>{t('events.picked', { count: number(picked.length, locale) })}</p>
                {names.length > 0 && <button type='button' className='hookx-link' onClick={() => onPick(whole ? picked.filter((one) => !names.includes(one)) : [...new Set([...picked, ...names])])}>{t(whole ? 'events.pick_none' : 'events.pick_all')}</button>}
            </div>
            <ul className='hookx-picker' aria-label={t('form.kinds')}>
                {[...found.map((one) => [one.kind, one.sentence] as const), ...seen.map((one) => [one, one] as const)].map(([kind, sentence]) => (
                    <li key={kind}>
                        <Check on={picked.includes(kind)} onTurn={() => onPick(picked.includes(kind) ? picked.filter((one) => one !== kind) : [...picked, kind])}>
                            <span className='hookx-event-name'>{sentence}</span>
                            <span className='hookx-kind' dir='ltr'>{kind}</span>
                        </Check>
                    </li>
                ))}
            </ul>
            {!found.length && !seen.length && <p className='hookx-none'>{t('events.none')}</p>}
        </>
    );
}
