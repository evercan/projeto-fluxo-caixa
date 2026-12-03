import { HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { OidcSecurityService } from 'angular-auth-oidc-client';
import { environment } from '../../environments/environment';
import { switchMap } from 'rxjs';

export const authInterceptor: HttpInterceptorFn = (request, next) => {
  if (!request.url.startsWith(environment.apiBaseUrl)) return next(request);
  const auth = inject(OidcSecurityService);
  return auth.getAccessToken().pipe(switchMap((token) => token
    ? next(request.clone({ setHeaders: { Authorization: `Bearer ${token}` } }))
    : next(request)));
};
