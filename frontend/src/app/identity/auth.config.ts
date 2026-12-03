import { OpenIdConfiguration } from 'angular-auth-oidc-client';
import { environment } from '../../environments/environment';

export const oidcConfig: OpenIdConfiguration = {
    authority: environment.oidcAuthority,
    clientId: environment.oidcClientId,
    redirectUrl: `${window.location.origin}/`,
    postLogoutRedirectUri: window.location.origin,
    responseType: 'code',
    scope: 'openid ledger:read ledger:write balances:read',
    silentRenew: true,
    useRefreshToken: true,
    renewTimeBeforeTokenExpiresInSeconds: 30,
    secureRoutes: [environment.apiBaseUrl],
    logLevel: environment.production ? undefined : 0
};
