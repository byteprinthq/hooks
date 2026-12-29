import './styles.css';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { useOpen, useSaid } from './plans';
import { named } from './named';

type Of = string | { attributes: { uuid: string } } | undefined;
const uuidOf = (server: Of) => (typeof server === 'string' ? server : server?.attributes.uuid);

/** The administrator allows it, Plans leaves it open and the person may: the panel's own answer about the server says so, without a request. */
function useVisible(server: Of): boolean {
    const open = useOpen('hooks', server);
    const said = useSaid<{ open: boolean }>('hooks', uuidOf(server));
    return open && (said?.open ?? false);
}

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('main', named(() => import('./Page')), { visible: ({ server }) => useVisible(server) });
        screens.register('owner', named(() => import('./Owner')));
    },
});
