import { TestBed } from '@angular/core/testing';
import { of } from 'rxjs';
import { describe, expect, it, vi } from 'vitest';
import { LedgerApiService } from '../ledger-api.service';
import { LedgerUseCases } from './ledger.use-cases';

describe('LedgerUseCases', () => {
  it('delegates entry and balance queries to the HTTP adapter', () => {
    const entries = of({ data: [], meta: { current_page: 1, per_page: 8, total: 0 } });
    const balances = of({ data: [] });
    const listEntries = vi.fn().mockReturnValue(entries);
    const listBalances = vi.fn().mockReturnValue(balances);
    TestBed.configureTestingModule({
      providers: [LedgerUseCases, { provide: LedgerApiService, useValue: { listEntries, listBalances } }]
    });
    const useCases = TestBed.inject(LedgerUseCases);

    expect(useCases.listEntries('2026-12-01', '2026-12-31', 3, 'credit')).toBe(entries);
    expect(listEntries).toHaveBeenCalledWith('2026-12-01', '2026-12-31', 3, 'credit');
    expect(useCases.listBalances('2026-12-01', '2026-12-31')).toBe(balances);
    expect(listBalances).toHaveBeenCalledWith('2026-12-01', '2026-12-31');
  });

  it('delegates entry registration to the HTTP adapter with the same intent key', () => {
    const createEntry = vi.fn();
    TestBed.configureTestingModule({
      providers: [LedgerUseCases, { provide: LedgerApiService, useValue: { createEntry } }]
    });
    const useCases = TestBed.inject(LedgerUseCases);
    const input = { type: 'debit' as const, amount: '8.50', currency: 'BRL' as const, business_date: '2026-12-01', description: 'Compra' };

    useCases.createEntry(input, 'same-intent-key');

    expect(createEntry).toHaveBeenCalledWith(input, 'same-intent-key');
  });

  it('sums decimal values by integer cents', () => {
    TestBed.configureTestingModule({ providers: [LedgerUseCases, { provide: LedgerApiService, useValue: {} }] });
    expect(TestBed.inject(LedgerUseCases).sumCents(['0.10', '0.20'])).toBe(30);
  });
});
