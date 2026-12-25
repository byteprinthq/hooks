import { Button, Card, PageHeading, toast } from '@pterodactyl/sdk';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ChevronDown, ChevronLeft } from 'lucide-react';
import { useId, useState } from 'react';
import { Status } from './Addresses';
import { useApi, type All, type Post, type Sender, type Whole } from './api';
import { ago, exactly, lasted } from './time';
import { Code, Dot, Pending, Picks, type Tone } from './ui';
import { useWords } from './words';

const tones: Record<Post['state'], Tone> = { waiting: 'busy', busy: 'busy', sent: 'good', failed: 'bad', dropped: 'off' };

/** What was sent to one address, what it answered and how long that took. */
export function History({ sender, all, onClose, onTrial }: { sender: Sender; all: All; onClose: () => void; onTrial: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const [only, setOnly] = useState('');
    const posts = useInfiniteQuery({
        queryKey: api.key('posts', sender.id, only, locale),
        queryFn: ({ pageParam }) => api.get<{ posts: Post[]; more: boolean }>(`/senders/${sender.id}/posts`, { before: pageParam || undefined, state: only || undefined, language: locale }),
        initialPageParam: 0,
        getNextPageParam: (last) => (last.more ? last.posts.at(-1)?.id : undefined),
        refetchInterval: 10_000,
    });
    const shown = posts.data?.pages.flatMap((page) => page.posts) ?? [];
    return (
        <>
            <button type='button' className='hookx-back' onClick={onClose}><ChevronLeft aria-hidden /> {t('back')}</button>
            <PageHeading title={<bdi>{sender.name}</bdi> as never} description={<bdi dir='ltr'>{sender.host}</bdi> as never} actions={<Button isSecondary color='grey' onClick={onTrial}>{t('trial.word')}</Button>} />
            <Status sender={sender} all={all} />
            <Picks one label={t('history.title')} picked={[only]} options={['', 'sent', 'failed', 'waiting'].map((value) => ({ value, label: t(`history.only_${value || 'all'}`) }))} onPick={setOnly} />
            {!posts.data ? <Pending error={posts.error} again={() => void posts.refetch()} /> : (
                <Card>
                    {shown.length ? <ul className='hookx-rows'>{shown.map((post) => <Row key={post.id} post={post} sender={sender} />)}</ul> : <p className='hookx-none'>{t('history.none')}</p>}
                </Card>
            )}
            {posts.hasNextPage && <div><Button isSecondary color='grey' isLoading={posts.isFetchingNextPage} onClick={() => void posts.fetchNextPage()}>{t('history.older')}</Button></div>}
            <p className='hookx-quiet'>{t('history.kept', { count: all.days })}</p>
        </>
    );
}

function Row({ post, sender }: { post: Post; sender: Sender }) {
    const { t, locale } = useWords();
    const [open, setOpen] = useState(false);
    const id = useId();
    return (
        <li className='hookx-event'>
            <button type='button' className='hookx-opener' aria-expanded={open} aria-controls={id} onClick={() => setOpen(!open)}>
                <Dot tone={tones[post.state]} />
                <span className='hookx-row-text'>
                    <span className='hookx-event-name'>{post.test ? t('trial.kind') : post.sentence}</span>
                    <span className='hookx-quiet'>
                        {post.server && <span className='hookx-bit'><bdi>{post.server}</bdi></span>}
                        <span className='hookx-bit'>{t(`state.${post.state}`)}</span>
                        {post.code && <span className='hookx-bit'>{t('history.code', { code: post.code })}</span>}
                        {post.ms !== null && <span className='hookx-bit'>{lasted(post.ms, locale)}</span>}
                        {post.again && <span className='hookx-bit'>{t('history.again_sent')}</span>}
                    </span>
                    {post.note && post.state !== 'sent' && <span className='hookx-why'>{t(`note.${post.note}`)} {post.state === 'waiting' && post.due && t('history.next', { when: ago(post.due, locale) })}</span>}
                </span>
                <time dateTime={post.at} className='hookx-time'>{ago(post.at, locale)}</time>
                <ChevronDown aria-hidden />
            </button>
            {open && <div id={id} className='hookx-in hookx-group'><Details post={post} sender={sender} /></div>}
        </li>
    );
}

function Details({ post, sender }: { post: Post; sender: Sender }) {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const { data, error, refetch } = useQuery({ queryKey: api.key('post', post.id, post.state, post.tries), queryFn: () => api.get<Whole>(`/posts/${post.id}`, { language: locale }) });
    const again = useMutation({
        mutationFn: () => api.post(`/posts/${post.id}/again`),
        onSuccess: () => (toast.success(t('history.again_done')), void queries.invalidateQueries({ queryKey: api.key('posts', sender.id) })),
        onError: (error) => toast.error(problem(error)),
    });
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    return (
        <>
            <dl className='hookx-facts'>
                <dt>{t('history.happened')}</dt><dd>{exactly(data.at, locale)}</dd>
                {data.done && <><dt>{t(data.state === 'sent' ? 'history.arrived' : 'history.ended')}</dt><dd>{exactly(data.done, locale)}</dd></>}
                <dt>{t('history.tries')}</dt><dd>{data.tries}</dd>
                <dt>{t('history.id')}</dt><dd className='hookx-kind' dir='ltr'>{data.uuid}</dd>
            </dl>
            <p className='hookx-label'>{t('history.sent')}</p>
            <Code label={t('history.sent')} text={data.body} />
            {data.tries > 0 && <p className='hookx-label'>{t('history.answer')}</p>}
            {data.tries > 0 && (data.answer ? <Code label={t('history.answer')} text={data.answer} /> : <p className='hookx-quiet'>{t('history.no_answer')}</p>)}
            {['sent', 'failed', 'dropped'].includes(data.state) && <div><Button isSecondary color='grey' isLoading={again.isPending} onClick={() => again.mutate()}>{t('history.again')}</Button></div>}
        </>
    );
}
