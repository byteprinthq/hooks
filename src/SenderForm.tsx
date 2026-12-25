import { Button, Input, Select, Switch } from '@pterodactyl/sdk';
import { useMutation, useQuery } from '@tanstack/react-query';
import { X } from 'lucide-react';
import { useDeferredValue, useRef, useState } from 'react';
import { fieldOf, useApi, useWhole, type All, type Form, type Sender } from './api';
import { PickEvents } from './Events';
import { Box, Field, Picks, Plain, toWrong, Wrong } from './ui';
import { useWords } from './words';

const languages: [string, string][] = [['en', 'English'], ['ar', 'العربية'], ['de', 'Deutsch'], ['fr', 'Français'], ['es', 'Español'], ['ru', 'Русский'], ['zh-Hans', '简体中文']];

/** A start most programs can use: what became of the server, and what goes wrong. */
const USUAL = ['panel:server.installed', 'panel:server.install-failed', 'panel:server.suspended', 'panel:server.unsuspended', 'server:power.start', 'server:power.stop', 'server:power.restart', 'server:power.kill', 'server:backup.complete', 'server:backup.fail'];

export function SenderForm({ all, sender, onClose, onSaved }: { all: All; sender?: Sender; onClose: () => void; onSaved: (sender: Sender, key?: string | null) => void }) {
    const { t, problem } = useWords();
    const api = useApi();
    const whole = useWhole();
    const form = useRef<HTMLFormElement>(null);
    const [asked, setAsked] = useState(false);
    const [wish, setWish] = useState(() => ({
        form: (sender?.form ?? 'json') as Form,
        name: sender?.name ?? '',
        url: '',
        everything: sender ? sender.kinds[0] === '*' : false,
        kinds: sender && sender.kinds[0] !== '*' ? sender.kinds : USUAL,
        servers: sender?.servers ?? null,
        ips: sender?.ips ?? false,
        language: sender?.language ?? all.language,
    }));
    const save = useMutation({
        mutationFn: () => {
            const body = { ...wish, name: wish.name.trim(), url: wish.url.trim() || undefined, kinds: wish.everything ? ['*'] : wish.kinds, servers: wish.servers?.map((one) => one.id) ?? null };
            return sender ? api.put<{ sender: Sender }>(`/senders/${sender.id}`, body) : api.post<{ sender: Sender; key: string | null }>('/senders', body);
        },
        onSuccess: (saved) => onSaved(saved.sender, 'key' in saved ? (saved as { key: string | null }).key : null),
        onError: () => toWrong(form.current),
    });
    const change = (part: Partial<typeof wish>) => {
        if (save.error) save.reset();
        setWish((before) => ({ ...before, ...part }));
    };
    const missing: Record<string, string> = {
        ...(!wish.name.trim() && { name: t('stops.name') }),
        ...(!sender && !wish.url.trim() && { url: t('stops.address') }),
        ...(!wish.everything && !wish.kinds.length && { kinds: t('stops.kinds') }),
        ...(wish.servers && !wish.servers.length && { servers: t('stops.servers') }),
    };
    const refused = fieldOf(save.error);
    const wrong = (field: string) => (asked ? missing[field] : undefined) ?? (refused === field ? problem(save.error) : undefined);
    return (
        <Box open onClose={onClose} title={t(sender ? 'form.edit' : 'form.new')}>
            <form
                ref={form}
                noValidate
                className='hookx-form'
                onSubmit={(event) => {
                    event.preventDefault();
                    setAsked(true);
                    if (Object.keys(missing).length) toWrong(form.current);
                    else if (!save.isPending) save.mutate();
                }}
            >
                {!sender && (
                    <div className='hookx-group'>
                        <p className='hookx-label'>{t('form.form')}</p>
                        <Picks one label={t('form.form')} picked={[wish.form]} options={(['json', 'zrzur'] as const).map((value) => ({ value, label: t(`forms.${value}`) }))} onPick={(form) => change({ form })} />
                        <p className='hookx-quiet'>{t(`form.about_${wish.form}`)}</p>
                    </div>
                )}
                <Field label={t('form.name')} wrong={wrong('name')}>
                    {(id, about) => <Input id={id} aria-describedby={about} aria-invalid={!!wrong('name')} autoComplete='off' maxLength={60} value={wish.name} onChange={(event) => change({ name: event.target.value })} />}
                </Field>
                <Field label={t('form.url')} help={sender ? t('form.url_kept', { host: sender.host }) : t(wish.form === 'zrzur' ? 'form.url_zrzur' : all.http ? 'form.url_http' : 'form.url_help')} wrong={wrong('url')}>
                    {(id, about) => <Input id={id} aria-describedby={about} aria-invalid={!!wrong('url')} type='url' dir='ltr' inputMode='url' autoComplete='off' spellCheck={false} maxLength={1000} placeholder='https://' value={wish.url} onChange={(event) => change({ url: event.target.value })} />}
                </Field>
                <div className='hookx-group' data-wrong={wrong('kinds') ? true : undefined}>
                    <p className='hookx-label'>{t('form.kinds')}</p>
                    <Picks one label={t('form.kinds')} picked={[wish.everything ? 'all' : 'some']} options={[{ value: 'some', label: t('form.some') }, { value: 'all', label: t('form.all') }]} onPick={(one) => change({ everything: one === 'all' })} />
                    {wish.everything ? <p className='hookx-quiet'>{t('form.all_help')}</p> : <PickEvents picked={wish.kinds} onPick={(kinds) => change({ kinds })} />}
                    {wrong('kinds') && <p role='alert' className='hookx-wrong'>{wrong('kinds')}</p>}
                </div>
                {whole && (
                    <div className='hookx-group' data-wrong={wrong('servers') ? true : undefined}>
                        <p className='hookx-label'>{t('form.servers')}</p>
                        <Picks one label={t('form.servers')} picked={[wish.servers ? 'some' : 'all']} options={[{ value: 'all', label: t('form.servers_all') }, { value: 'some', label: t('form.servers_some') }]} onPick={(one) => change({ servers: one === 'all' ? null : (wish.servers ?? []) })} />
                        {wish.servers && <PickServers picked={wish.servers} onPick={(servers) => change({ servers })} />}
                        {wrong('servers') && <p role='alert' className='hookx-wrong'>{wrong('servers')}</p>}
                    </div>
                )}
                {wish.form === 'zrzur' ? (
                    <Field label={t('form.language')}>
                        {(id) => <Select id={id} options={languages.map(([value, label]) => ({ value, label }))} value={wish.language} onChange={(language) => change({ language: String(language) })} />}
                    </Field>
                ) : (
                    <Switch checked={wish.ips} onChange={(ips) => change({ ips })} label={t('form.ips')} description={t(whole ? 'form.ips_whole' : 'form.ips_own')} />
                )}
                {!refused && <Wrong error={save.error} />}
                <div className='hookx-ends'>
                    <Button type='button' isSecondary color='grey' onClick={onClose}>{t('cancel')}</Button>
                    <Button type='submit' isLoading={save.isPending}>{t('save')}</Button>
                </div>
            </form>
        </Box>
    );
}

function PickServers({ picked, onPick }: { picked: { id: number; name: string }[]; onPick: (servers: { id: number; name: string }[]) => void }) {
    const { t } = useWords();
    const api = useApi();
    const [search, setSearch] = useState('');
    const wanted = useDeferredValue(search);
    const { data } = useQuery({ queryKey: api.key('servers', wanted), queryFn: () => api.get<{ id: number; name: string; short: string }[]>('/servers', { search: wanted }), placeholderData: (before) => before });
    return (
        <>
            {picked.length > 0 && (
                <ul className='hookx-chosen'>
                    {picked.map((one) => (
                        <li key={one.id}>
                            <bdi>{one.name}</bdi>
                            <Plain label={t('form.take_away', { name: one.name })} onClick={() => onPick(picked.filter((other) => other.id !== one.id))}><X aria-hidden /></Plain>
                        </li>
                    ))}
                </ul>
            )}
            <Input aria-label={t('form.find_server')} placeholder={t('form.find_server')} value={search} onChange={(event) => setSearch(event.target.value)} />
            <ul className='hookx-found'>
                {(data ?? []).filter((one) => !picked.some((other) => other.id === one.id)).slice(0, 8).map((one) => (
                    <li key={one.id}>
                        <button type='button' className='hookx-check' onClick={() => onPick([...picked, { id: one.id, name: one.name }])}>
                            <bdi>{one.name}</bdi> <span className='hookx-kind' dir='ltr'>{one.short}</span>
                        </button>
                    </li>
                ))}
            </ul>
        </>
    );
}
