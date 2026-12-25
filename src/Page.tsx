import { PageHeading, ServerContentBlock, Spinner, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useMemo } from 'react';
import { Addresses } from './Addresses';
import { Place } from './api';
import { Events } from './Events';
import { Tabs } from './Tabs';
import { Verify } from './Verify';
import { useWords } from './words';

export default function Page() {
    const { t, silent, dir } = useWords();
    const { uuid } = useCurrentServerRequired().attributes;
    const place = useMemo(() => ({ at: `/api/client/servers/${uuid}/extensions/hooks`, whole: false }), [uuid]);
    if (silent) return <div className='hookx-waiting'><Spinner /></div>;
    return (
        <Place value={place}>
            <ServerContentBlock title={t('title')}>
                <div dir={dir} className='hookx-root hookx-page'>
                    <PageHeading title={t('title')} description={t('about')} />
                    <Tabs
                        label={t('title')}
                        tabs={[
                            { id: 'addresses', show: true, view: () => <Addresses /> },
                            { id: 'events', show: true, view: () => <Events /> },
                            { id: 'verify', show: true, view: () => <Verify /> },
                        ]}
                    />
                </div>
            </ServerContentBlock>
        </Place>
    );
}
