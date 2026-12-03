import { bootstrapApplication } from '@angular/platform-browser';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { provideAuth, withAppInitializerAuthCheck } from 'angular-auth-oidc-client';
import { AppComponent } from './app/app.component';
import { appConfig } from './app/app.config';
import { authInterceptor } from './app/identity/auth.interceptor';
import { oidcConfig } from './app/identity/auth.config';

bootstrapApplication(AppComponent, {
  ...appConfig,
  providers: [
    ...(appConfig.providers ?? []),
    provideHttpClient(withInterceptors([authInterceptor])),
    provideAuth({ config: oidcConfig }, withAppInitializerAuthCheck())
  ]
}).catch((error: unknown) => console.error('Não foi possível iniciar a aplicação.', error));
