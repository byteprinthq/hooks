import { Button, Card, DropdownMenu, Switch, toast } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ellipsis } from 'lucide-react';
import { useState } from 'react';
import { useAddress } from './address';
import { useApi, useWhole, type All, type Sender } from './api';
import { History } from './History';
import { Key } from './Key';
import { Others } from './Others';
import { SenderForm } from './SenderForm';
import { ago, apart, number } from './time';
import { Trial } from './Trial';
import { Dot, Pending, Sure, type Tone } from './ui';
import { useWords } from './words';

type Open = { what: 'form'; sender?: Sender } | { what: 'key'; sender: Sender; fresh?: string } | { what: 'trial' | 'delete'; sender: Sender } | null;

export const toneOf = (sender: Sender): Tone => (sender.stops === 'off' ? 'off' : sender.stops ? 'warn' : sender.failures > 0 ? 'bad' : sender.good ? 'good' : 'off');

export function Addresses() {
    const { t } = useWords();
    const api = useApi();
    const whole = useWhole();
    const queries = useQueryClient();
    const [read, go] = useAddress();
    const [open, setOpen] = useState<Open>(null);
    const all = useQuery({ queryKey: api.key('all'), queryFn: () => api.get<All>('/'), refetchInterval: 15_000 });
    const remove = useMutation({
        mutationFn: (sender: Sender) => api.remove(`/senders/${sender.id}`),
        onSuccess: () => {
            setOpen(null);
            void queries.invalidateQueries({ queryKey: api.key('all') });
        },
    });
    if (!all.data) return <Pending error={all.error} again={() => void all.refetch()} />;
    const { senders, most, elsewhere } = all.data;
    const close = () => setOpen(null);
    const chosen = senders.find((one) => String(one.id) === read('open'));
    const full = senders.length >= most;
    const make = (
        <Button disabled={full} onClick={() => setOpen({ what: 'form' })}>
            {t('new')}
        </Button>
    );
    return (
        <>
            {chosen ? (
                <History sender={chosen} all={all.data} onClose={() => go({ open: '' })} onTrial={() => setOpen({ what: 'trial', sender: chosen })} />
            ) : senders.length === 0 ? (
                <Card>
                    <div className='hookx-first'>
                        <h2>{t('first.title')}</h2>
                        <p className='hookx-sentence'>{t(whole ? 'first.about_whole' : 'first.about')}</p>
                        <p className='hookx-quiet'>{t('first.alerts')}</p>
                        <div className='hookx-acts'>{make}</div>
                    </div>
                </Card>
            ) : (
                <Card>
                    <div className='hookx-top'>
                        <h2>{t('list.title')}</h2>
                        {make}
                    </div>
                    {full && <p className='hookx-quiet hookx-none'>{t('list.full', { count: most })}</p>}
                    <ul className='hookx-rows'>
                        {senders.map((sender) => (
                            <Row key={sender.id} sender={sender} all={all.data} onOpen={setOpen} onHistory={() => go({ open: String(sender.id) })} />
                        ))}
                    </ul>
                </Card>
            )}
            {whole && !chosen && elsewhere > 0 && <Others count={elsewhere} dead={all.data.dead} />}
            {open?.what === 'form' && (
                <SenderForm
                    all={all.data}
                    sender={open.sender}
                    onClose={close}
                    onSaved={(sender, key) => {
                        void queries.invalidateQueries({ queryKey: api.key('all') });
                        setOpen(key ? { what: 'key', sender, fresh: key } : open.sender ? null : { what: 'trial', sender });
                    }}
                />
            )}
            {open?.what === 'key' && <Key sender={senders.find((one) => one.id === open.sender.id) ?? open.sender} fresh={open.fresh} onClose={close} onTrial={() => setOpen({ what: 'trial', sender: open.sender })} />}
            {open?.what === 'trial' && <Trial sender={open.sender} onClose={close} />}
            {open?.what === 'delete' && (
                <Sure danger title={t('delete_title', { name: apart(open.sender.name) })} about={t('delete_about')} word={t('delete')} busy={remove.isPending} error={remove.error} onYes={() => remove.mutate(open.sender)} onClose={() => (remove.reset(), close())} />
            )}
        </>
    );
}

export function Status({ sender, all }: { sender: Sender; all: All }) {
    const { t, locale } = useWords();
    if (sender.stops) return <p className='hookx-why'>{t(`stopped.${sender.stops}`, { count: all.dead })}</p>;
    if (sender.failures > 0 && sender.failing) return <p className='hookx-why'>{t('list.failing', { when: ago(sender.failing, locale) })}</p>;
    return <p className='hookx-quiet'>{sender.good ? t('list.good', { when: ago(sender.good, locale) }) : t('list.never')}</p>;
}

function Row({ sender, all, onOpen, onHistory }: { sender: Sender; all: All; onOpen: (open: Open) => void; onHistory: () => void }) {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const turn = useMutation({ mutationFn: (on: boolean) => api.put(`/senders/${sender.id}/on`, { on }), onError: (error) => toast.error(problem(error)), onSettled: () => queries.invalidateQueries({ queryKey: api.key('all') }) });
    const on = turn.isPending ? turn.variables : sender.on;
    return (
        <li className='hookx-row'>
            <div className='hookx-row-text'>
                <h3 className='hookx-row-name'>
                    <Dot tone={toneOf(sender)} />
                    <bdi>{sender.name}</bdi>
                </h3>
                <p className='hookx-quiet'>
                    <span className='hookx-bit'><bdi dir='ltr'>{sender.host}</bdi></span>
                    <span className='hookx-bit'>{t(`forms.${sender.form}`)}</span>
                    <span className='hookx-bit'>{sender.kinds[0] === '*' ? t('list.everything') : t('list.kinds', { count: number(sender.kinds.length, locale) })}</span>
                    {sender.servers && <span className='hookx-bit'>{t('list.servers', { count: number(sender.servers.length, locale) })}</span>}
                    {sender.waiting > 0 && <span className='hookx-bit'>{t('list.waiting', { count: number(sender.waiting, locale) })}</span>}
                </p>
                <Status sender={sender} all={all} />
                {!sender.secure && <p className='hookx-why'>{t('list.open')}</p>}
                {sender.old && <p className='hookx-quiet'>{t('list.two_keys', { when: ago(sender.old, locale) })}</p>}
            </div>
            <div className='hookx-row-acts'>
                <Button size='small' isSecondary color='grey' onClick={onHistory}>{t('history.title')}</Button>
                <Switch aria-label={t('turn', { name: apart(sender.name) })} checked={on} disabled={turn.isPending} onChange={(to) => turn.mutate(to)} />
                <DropdownMenu
                    triggerClassName='hookx-plain'
                    triggerContent={
                        <>
                            <Ellipsis aria-hidden />
                            <span className='hookx-hidden'>{t('more', { name: apart(sender.name) })}</span>
                        </>
                    }
                >
                    <DropdownMenu.Item onClick={() => onOpen({ what: 'trial', sender })}>{t('trial.word')}</DropdownMenu.Item>
                    <DropdownMenu.Item onClick={() => onOpen({ what: 'form', sender })}>{t('edit')}</DropdownMenu.Item>
                    {sender.form === 'json' && <DropdownMenu.Item onClick={() => onOpen({ what: 'key', sender })}>{t('key.word')}</DropdownMenu.Item>}
                    <DropdownMenu.Item danger onClick={() => onOpen({ what: 'delete', sender })}>{t('delete')}</DropdownMenu.Item>
                </DropdownMenu>
            </div>
        </li>
    );
}
