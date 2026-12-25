import { Button, Card, toast } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi, type Check, type Look, type WellState } from './api';
import { ago, lasted } from './time';
import { Copied, Dot, Pending, Picks, Sure } from './ui';
import { useWords } from './words';

/** The address uptime programs ask. */
export function Well() {
    const { t, problem } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [key, setKey] = useState<string | null>(null);
    const [renew, setRenew] = useState(false);
    const state = useQuery({ queryKey: api.key('well'), queryFn: () => api.get<WellState>('/well') });
    const set = useMutation({
        mutationFn: (to: { mode: string; renew?: boolean }) => api.put<WellState>('/well', to),
        onSuccess: ({ key, ...rest }, { mode }) => {
            queries.setQueryData(api.key('well'), rest);
            setRenew(false);
            setKey(key ?? (mode === 'off' ? null : (before) => before));
            void queries.invalidateQueries({ queryKey: api.key('look') });
        },
        onError: (error) => toast.error(problem(error)),
    });
    if (!state.data) return <Pending error={state.error} again={() => void state.refetch()} />;
    const { mode, up, well, fresh } = state.data;
    return (
        <>
            <Card>
                <div className='hookx-top'><h2>{t('well.title')}</h2></div>
                <div className='hookx-form hookx-padded'>
                    <p className='hookx-sentence'>{t('well.about')}</p>
                    <Picks one label={t('well.title')} picked={[set.isPending ? (set.variables.mode as WellState['mode']) : mode]} options={(['off', 'key', 'word'] as const).map((value) => ({ value, label: t(`well.mode_${value}`), disabled: set.isPending }))} onPick={(value) => value !== mode && set.mutate({ mode: value })} />
                    <p className='hookx-quiet'>{t(`well.about_${mode}`)}</p>
                    {mode !== 'off' && (
                        <>
                            {mode === 'word' && <Copied label={t('well.address_word')} value={well} />}
                            {key ? <Copied label={t('well.address_key')} help={t('well.once')} value={`${well}/${key}`} /> : <p className='hookx-quiet'>{t('well.key_kept')}</p>}
                            <p className='hookx-quiet'>{t('well.header')} <code className='hookx-kind' dir='ltr'>X-Hooks-Key</code></p>
                            <div className='hookx-acts'><Button isSecondary color='grey' onClick={() => setRenew(true)}>{t('well.renew')}</Button></div>
                        </>
                    )}
                    <Copied label={t('well.address_up')} help={t('well.up')} value={up} />
                </div>
            </Card>
            {mode !== 'off' && <Now fresh={fresh} counts={state.data.nodes} />}
            <Card>
                <div className='hookx-top'><h2>{t('well.blind')}</h2></div>
                <ul className='hookx-names hookx-padded'>{['outside', 'down', 'off', 'games', 'work', 'nodes'].map((one) => <li key={one}>{t(`well.blind_${one}`)}</li>)}</ul>
            </Card>
            {renew && <Sure title={t('well.renew')} about={t('well.renew_about')} word={t('well.renew')} busy={set.isPending} error={null} onYes={() => set.mutate({ mode, renew: true })} onClose={() => setRenew(false)} />}
        </>
    );
}

function Now({ fresh, counts }: { fresh: number; counts: boolean }) {
    const { t, locale } = useWords();
    const api = useApi();
    const { data, error, refetch, isFetching } = useQuery({ queryKey: api.key('look'), queryFn: () => api.get<Look>('/well/now'), refetchInterval: 30_000 });
    return (
        <Card>
            <div className='hookx-top'>
                <h2>{t('well.now')}</h2>
                <Button isSecondary color='grey' isLoading={isFetching} onClick={() => void refetch()}>{t('well.look')}</Button>
            </div>
            {!data ? <Pending error={error} again={() => void refetch()} /> : (
                <>
                    <p className='hookx-stopped hookx-none' role='status'><Dot tone={data.status === 'ok' ? 'good' : 'bad'} /> <span>{t(`well.${data.status}`)}</span> <span className='hookx-quiet'>{t('well.when', { when: ago(data.checked_at, locale), count: fresh })}</span></p>
                    <ul className='hookx-rows'>
                        {data.checks.map((one) => <Part key={one.name} one={one} name={t(`check.${one.name}`)} />)}
                        {data.nodes.map((one) => <Part key={one.id} one={one} name={<>{t('check.node')} <bdi>{one.name}</bdi></>} mild={!counts} />)}
                    </ul>
                </>
            )}
        </Card>
    );
}

function Part({ one, name, mild }: { one: Check; name: React.ReactNode; mild?: boolean }) {
    const { t, locale } = useWords();
    return (
        <li className='hookx-row hookx-part-row'>
            <div className='hookx-row-text'>
                <h3 className='hookx-row-name'><Dot tone={one.note === 'starting' ? 'busy' : one.note === 'maintenance' ? 'off' : one.ok ? 'good' : mild ? 'warn' : 'bad'} /> {name}</h3>
                <p className={one.ok ? 'hookx-quiet' : 'hookx-why'}>{one.note ? t(`check.${one.note}`) : t('check.well')}</p>
            </div>
            <span className='hookx-time'>{lasted(one.ms, locale)}</span>
        </li>
    );
}
