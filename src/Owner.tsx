import { PageContentBlock, PageHeading, Spinner } from '@pterodactyl/sdk';
import { Addresses } from './Addresses';
import { Place } from './api';
import { Events } from './Events';
import { Tabs } from './Tabs';
import { Verify } from './Verify';
import { Well } from './Well';
import { useWords } from './words';

const place = { at: '/api/admin/extensions/hooks', whole: true };

export default function Owner() {
    const { t, silent, dir } = useWords();
    if (silent) return <div className='hookx-waiting'><Spinner /></div>;
    return (
        <Place value={place}>
            <PageContentBlock title={t('title')}>
                <div dir={dir} className='hookx-root hookx-page'>
                    <PageHeading title={t('title')} description={t('about_whole')} />
                    <Tabs
                        label={t('title')}
                        tabs={[
                            { id: 'addresses', show: true, view: () => <Addresses /> },
                            { id: 'events', show: true, view: () => <Events /> },
                            { id: 'well', show: true, view: () => <Well /> },
                            { id: 'verify', show: true, view: () => <Verify /> },
                        ]}
                    />
                </div>
            </PageContentBlock>
        </Place>
    );
}
