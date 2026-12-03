import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { OidcSecurityService } from 'angular-auth-oidc-client';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { of } from 'rxjs';
import { environment } from '../../environments/environment';
import { authInterceptor } from './auth.interceptor';

describe('authInterceptor', () => {
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(withInterceptors([authInterceptor])),
        provideHttpClientTesting(),
        { provide: OidcSecurityService, useValue: { getAccessToken: () => of('access-token') } }
      ]
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('adds the access token only to configured API requests', () => {
    TestBed.inject(HttpClient).get(`${environment.apiBaseUrl}/entries`).subscribe();
    const request = http.expectOne(`${environment.apiBaseUrl}/entries`);
    expect(request.request.headers.get('Authorization')).toBe('Bearer access-token');
    request.flush({});
  });

  it('does not attach tokens to requests outside the configured API', () => {
    TestBed.inject(HttpClient).get('https://example.test/resource').subscribe();
    const request = http.expectOne('https://example.test/resource');
    expect(request.request.headers.has('Authorization')).toBe(false);
    request.flush({});
  });
});
