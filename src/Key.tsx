import { Button } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi, type Sender } from './api';
import { ago, apart } from './time';
import { Box, Copied, Wrong } from './ui';
import { useWords } from './words';

/** The key that signs. It is shown once, right after it was made; changing it goes in two steps so that nothing is lost in between. */
export function Key({ sender, fresh, onClose, onTrial }: { sender: Sender; fresh?: string; onClose: () => void; onTrial: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [key, setKey] = useState(fresh ?? null);
    const change = useMutation({
        mutationFn: (what: 'new' | 'end') => api.post<{ key: string | null }>(`/senders/${sender.id}/key`, { what }),
        onSuccess: (answer) => {
            setKey(answer.key);
            void queries.invalidateQueries({ queryKey: api.key('all') });
        },
    });
    return (
        <Box open onClose={onClose} title={t('key.title', { name: apart(sender.name) })}>
            <div className='hookx-form'>
                {key ? (
                    <>
                        <Copied label={t('key.label')} help={t('key.once')} value={key} />
                        {!fresh && <p className='hookx-quiet'>{t('key.both')}</p>}
                    </>
                ) : sender.old ? (
                    <p className='hookx-sentence'>{t('key.two', { when: ago(sender.old, locale) })}</p>
                ) : (
                    <p className='hookx-sentence'>{t('key.about')}</p>
                )}
                <Wrong error={change.error} />
                <div className='hookx-ends'>
                    {!key && sender.old && <Button isSecondary color='grey' isLoading={change.isPending} onClick={() => change.mutate('end')}>{t('key.end')}</Button>}
                    {!key && !sender.old && <Button isSecondary color='grey' isLoading={change.isPending} onClick={() => change.mutate('new')}>{t('key.new')}</Button>}
                    {fresh && <Button isSecondary color='grey' onClick={onTrial}>{t('trial.word')}</Button>}
                    <Button onClick={onClose}>{t(key ? 'key.kept' : 'close')}</Button>
                </div>
            </div>
        </Box>
    );
}
