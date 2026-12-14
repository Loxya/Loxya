import Vue from 'vue';
import * as Sentry from '@sentry/vue';
import config from '@/globals/config';

export default (): void => {
    if (!config.hasMonitoring) {
        return;
    }

    Sentry.init({
        Vue,
        dsn: 'https://monitoring@localhost/0',
        tunnel: `${config.baseUrl}/api/monitoring`,
        release: config.version,
        environment: process.env.NODE_ENV,

        // - Les propriétés des composants peuvent renfermer
        //   des données personnelles, on ne les remontent pas.
        attachProps: false,

        // - Seules les erreurs nous intéressent (pas de suivi des sessions).
        integrations: (integrations) => integrations.filter(
            ({ name }) => name !== 'BrowserSession',
        ),
    });
};
