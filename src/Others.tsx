import { Button, Card } from '@pterodactyl/sdk';
import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from './api';
import { apart } from './time';
import { Dot, Pending, Sure } from './ui';
import { useWords } from './words';

type Other = { id: number; name: string; host: string; by: string; stops: string | null; failures: number; good: boolean; server: { id: string; name: string } | null };

/** What owners send from their servers. An administrator sees where to, and can end it. */
export function Others({ count, dead }: { count: number; dead: number }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [gone, setGone] = useState<Other | null>(null);
    const all = useInfiniteQuery({
        queryKey: api.key('others', count),
        queryFn: ({ pageParam }) => api.get<{ senders: Other[]; more: boolean }>('/others', { before: pageParam || undefined }),
        initialPageParam: 0,
        getNextPageParam: (last) => (last.more ? last.senders.at(-1)?.id : undefined),
    });
    const remove = useMutation({
        mutationFn: (id: number) => api.remove(`/others/${id}`),
        onSuccess: () => {
            setGone(null);
            void queries.invalidateQueries({ queryKey: api.key() });
        },
    });
    return (
        <Card>
            <div className='hookx-top'>
                <h2>{t('others.title')}</h2>
            </div>
            <p className='hookx-quiet hookx-none'>{t('others.about')}</p>
            {!all.data ? <Pending error={all.error} again={() => void all.refetch()} /> : (
                <ul className='hookx-rows'>
                    {all.data.pages.flatMap((page) => page.senders).map((one) => (
                        <li key={one.id} className='hookx-row'>
                            <div className='hookx-row-text'>
                                <h3 className='hookx-row-name'>
                                    <Dot tone={one.stops === 'off' ? 'off' : one.stops ? 'warn' : one.failures > 0 ? 'bad' : one.good ? 'good' : 'off'} />
                                    <bdi>{one.name}</bdi>
                                </h3>
                                <p className='hookx-quiet'>
                                    <span className='hookx-bit'><bdi dir='ltr'>{one.host}</bdi></span>
                                    {one.server && <span className='hookx-bit'>{t('others.server', { name: apart(one.server.name) })}</span>}
                                    <span className='hookx-bit'>{t('others.by', { name: apart(one.by) })}</span>
                                </p>
                                {one.stops && one.stops !== 'off' && <p className='hookx-why'>{t(`stopped.${one.stops}`, { count: dead })}</p>}
                            </div>
                            <div className='hookx-row-acts'>
                                <Button size='small' isSecondary color='grey' onClick={() => setGone(one)}>{t('delete')}</Button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {all.hasNextPage && <Button isSecondary color='grey' isLoading={all.isFetchingNextPage} onClick={() => void all.fetchNextPage()}>{t('history.older')}</Button>}
            {gone && <Sure danger title={t('delete_title', { name: apart(gone.name) })} about={t('delete_about')} word={t('delete')} busy={remove.isPending} error={remove.error} onYes={() => remove.mutate(gone.id)} onClose={() => (remove.reset(), setGone(null))} />}
        </Card>
    );
}
