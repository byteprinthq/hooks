import { Card } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi } from './api';
import { Code, Pending, Picks } from './ui';
import { useWords } from './words';

const NAMES = { php: 'PHP', node: 'Node', python: 'Python', go: 'Go' };
type Language = keyof typeof NAMES;

/** What a receiver has to know: how to check a message, and what to expect of order and of messages that come twice. */
export function Verify() {
    const { t } = useWords();
    const api = useApi();
    const [language, setLanguage] = useState<Language>('php');
    const { data, error, refetch } = useQuery({ queryKey: api.key('verify'), queryFn: () => api.get<Record<Language, string>>('/verify'), staleTime: Infinity });
    return (
        <>
            <Card>
                <div className='hookx-top'><h2>{t('verify.title')}</h2></div>
                <div className='hookx-form hookx-padded'>
                    <p className='hookx-sentence'>{t('verify.about')}</p>
                    <dl className='hookx-facts hookx-heads'>
                        {(['Id', 'Time', 'Signature', 'Kind', 'Try'] as const).map((one) => <div key={one}><dt className='hookx-kind' dir='ltr'>X-Hooks-{one}</dt><dd>{t(`verify.${one.toLowerCase()}`)}</dd></div>)}
                    </dl>
                    <Picks one label={t('verify.language')} picked={[language]} options={(Object.keys(NAMES) as Language[]).map((value) => ({ value, label: NAMES[value] }))} onPick={setLanguage} />
                    {data ? <Code label={NAMES[language]} text={data[language]} /> : <Pending error={error} again={() => void refetch()} />}
                </div>
            </Card>
            <Card>
                <div className='hookx-top'><h2>{t('verify.expect')}</h2></div>
                <ul className='hookx-names hookx-padded'>{['answer', 'twice', 'order', 'missed', 'secrets'].map((one) => <li key={one}>{t(`verify.${one}`)}</li>)}</ul>
            </Card>
        </>
    );
}
