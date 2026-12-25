import { Button } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useRef, useState } from 'react';
import { useApi, type Post, type Sender, type Whole } from './api';
import { apart, lasted } from './time';
import { Box, Code, Dot, Wrong } from './ui';
import { useWords } from './words';

/** Sends a trial message and says in plain words what came back. */
export function Trial({ sender, onClose }: { sender: Sender; onClose: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [slow, setSlow] = useState(false);
    const send = useMutation({ mutationFn: () => (setSlow(false), api.post<Post>(`/senders/${sender.id}/test`)) });
    const begun = useRef(false);
    useEffect(() => {
        // Once, also when React mounts twice.
        if (!begun.current) send.mutate();
        begun.current = true;
    }, []);
    const id = send.data?.id;
    const post = useQuery({
        queryKey: api.key('trial', id ?? 0),
        queryFn: () => api.get<Whole>(`/posts/${id}`),
        enabled: !!id,
        refetchInterval: (query) => (['sent', 'failed', 'dropped'].includes(query.state.data?.state ?? '') ? false : 1000),
    }).data;
    const over = !!post && ['sent', 'failed', 'dropped'].includes(post.state);
    useEffect(() => {
        if (over) void queries.invalidateQueries({ queryKey: api.key('all') });
        const timer = over || !id ? undefined : setTimeout(() => setSlow(true), 20_000);
        return () => clearTimeout(timer);
    }, [over, id]);
    return (
        <Box open onClose={onClose} title={t('trial.title', { name: apart(sender.name) })}>
            <div className='hookx-form'>
                {!send.error && (
                    <div className='hookx-answer' role='status'>
                        <Dot tone={!over ? 'busy' : post.state === 'sent' ? 'good' : 'bad'} />
                        <div key={over ? post.state : slow ? 'slow' : 'way'} className='hookx-in hookx-group'>
                            <p className='hookx-sentence'>{!over ? t(slow ? 'trial.slow' : 'trial.waiting') : post.state === 'sent' ? t('trial.sent', { code: post.code ?? '', time: lasted(post.ms ?? 0, locale) }) : t('trial.failed')}</p>
                            {over && post.state !== 'sent' && post.note && <p className='hookx-quiet'>{t(`note.${post.note}`)}</p>}
                        </div>
                    </div>
                )}
                {over && post.answer && <><p className='hookx-label'>{t('history.answer')}</p><Code label={t('history.answer')} text={post.answer} /></>}
                <Wrong error={send.error} />
                <div className='hookx-ends'>
                    {(over || !!send.error) && <Button isSecondary color='grey' isLoading={send.isPending} onClick={() => send.mutate()}>{t('again')}</Button>}
                    <Button onClick={onClose}>{t('close')}</Button>
                </div>
            </div>
        </Box>
    );
}
