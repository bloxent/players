import { PanelLink, useCurrentServerRequired } from '@pterodactyl/sdk';
import { createElement } from 'react';
import type { Figured } from './api';
import { useWords } from './words';

/** The chart of the day from the extension Insights, in its own hands. Without Insights there is nothing here. */
export default function Figures({ day, week }: Figured) {
    const { t } = useWords();
    const { uuid, identifier } = useCurrentServerRequired().attributes;
    return (
        <>
            {day && createElement('insights-figures', { server: uuid, show: 'people', day: JSON.stringify(day) })}
            {week && <PanelLink className='plrs-link' destination={{ extension: 'insights', screen: 'main', params: { id: identifier } } as never}>{t('week_link')}</PanelLink>}
        </>
    );
}
