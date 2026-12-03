import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { environment } from '../../environments/environment';
import { LedgerApiService } from './ledger-api.service';

describe('LedgerApiService', () => {
  let service: LedgerApiService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(LedgerApiService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('sends date, pagination, and type filters when listing entries', () => {
    service.listEntries('2026-12-01', '2026-12-31', 2, 'debit').subscribe();

    const request = http.expectOne((candidate) => candidate.url === `${environment.apiBaseUrl}/entries`);
    expect(request.request.method).toBe('GET');
    expect(request.request.params.get('from')).toBe('2026-12-01');
    expect(request.request.params.get('to')).toBe('2026-12-31');
    expect(request.request.params.get('page')).toBe('2');
    expect(request.request.params.get('per_page')).toBe('8');
    expect(request.request.params.get('type')).toBe('debit');
    request.flush({ data: [], meta: { current_page: 2, per_page: 8, total: 0 } });
  });

  it('sends idempotency and correlation keys when creating an entry', () => {
    const correlationId = vi.spyOn(crypto, 'randomUUID').mockReturnValue('00000000-0000-4000-8000-000000000001');
    service.createEntry({ type: 'credit', amount: '12.30', currency: 'BRL', business_date: '2026-12-01', description: 'Venda' }, 'intent-key').subscribe();

    const request = http.expectOne(`${environment.apiBaseUrl}/entries`);
    expect(request.request.method).toBe('POST');
    expect(request.request.headers.get('Idempotency-Key')).toBe('intent-key');
    expect(request.request.headers.get('X-Correlation-ID')).toBe('00000000-0000-4000-8000-000000000001');
    expect(request.request.body.amount).toBe('12.30');
    request.flush({ data: {}, consolidation_status: 'pending' });
    correlationId.mockRestore();
  });

  it('maps unauthorized responses to a session message', () => {
    let receivedError: Error | undefined;
    service.listBalances('2026-12-01', '2026-12-31').subscribe({ error: (error: Error) => receivedError = error });
    http.expectOne((request) => request.url === `${environment.apiBaseUrl}/daily-balances`)
      .flush({}, { status: 401, statusText: 'Unauthorized' });
    expect(receivedError?.message).toContain('sessão expirou');
  });
});
