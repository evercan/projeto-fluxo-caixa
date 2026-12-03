import { registerLocaleData } from '@angular/common';
import localePt from '@angular/common/locales/pt';
import { TestBed } from '@angular/core/testing';
import { OidcSecurityService } from 'angular-auth-oidc-client';
import { of, throwError } from 'rxjs';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { LedgerUseCases } from '../ledger/application/ledger.use-cases';
import { DashboardComponent } from './dashboard.component';

registerLocaleData(localePt, 'pt-BR');

describe('DashboardComponent', () => {
  let listEntries: ReturnType<typeof vi.fn>;
  let listBalances: ReturnType<typeof vi.fn>;
  let createEntry: ReturnType<typeof vi.fn>;
  let authorize: ReturnType<typeof vi.fn>;

  afterEach(() => vi.restoreAllMocks());

  beforeEach(() => {
    listEntries = vi.fn().mockReturnValue(of({ data: [], meta: { current_page: 1, per_page: 8, total: 0 } }));
    listBalances = vi.fn().mockReturnValue(of({ data: [] }));
    createEntry = vi.fn().mockReturnValue(of({ data: {}, consolidation_status: 'pending' }));
    authorize = vi.fn();

    TestBed.configureTestingModule({
      imports: [DashboardComponent],
      providers: [
        {
          provide: LedgerUseCases,
          useValue: {
            listEntries,
            listBalances,
            createEntry,
            sumCents: (values: string[]) => values.reduce((sum, value) => sum + Math.round(Number(value) * 100), 0)
          }
        },
        { provide: OidcSecurityService, useValue: { isAuthenticated$: of({ isAuthenticated: true }), authorize } }
      ]
    });
  });

  it('loads entries and balances after the authenticated session is detected', () => {
    const fixture = TestBed.createComponent(DashboardComponent);
    fixture.detectChanges();

    expect(listEntries).toHaveBeenCalledOnce();
    expect(listBalances).toHaveBeenCalledOnce();
    expect(fixture.componentInstance.authenticated()).toBe(true);
    expect(fixture.nativeElement.textContent).toContain('Nenhum lançamento por aqui');
  });

  it('normalizes Brazilian decimal input and confirms eventual consolidation', () => {
    const fixture = TestBed.createComponent(DashboardComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    const randomUuid = vi.spyOn(crypto, 'randomUUID').mockReturnValue('00000000-0000-4000-8000-000000000002');
    component.openForm();
    component.entryForm.setValue({ type: 'credit', amount: '125,50', business_date: '2026-12-01', description: '  Venda balcão  ' });

    component.submit();

    expect(createEntry).toHaveBeenCalledWith({
      type: 'credit', amount: '125.50', currency: 'BRL', business_date: '2026-12-01', description: 'Venda balcão'
    }, '00000000-0000-4000-8000-000000000002');
    expect(component.formOpen()).toBe(false);
    expect(component.notice()).toBe('saved');
    expect(listEntries).toHaveBeenCalledTimes(2);
    randomUuid.mockRestore();
  });

  it('reuses the idempotency key when the same submission is retried after an error', () => {
    createEntry.mockImplementation(() => throwError(() => new Error('API indisponível')));
    const fixture = TestBed.createComponent(DashboardComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    vi.spyOn(crypto, 'randomUUID').mockReturnValue('00000000-0000-4000-8000-000000000003');
    component.openForm();
    component.entryForm.setValue({ type: 'debit', amount: '20.00', business_date: '2026-12-01', description: 'Compra' });

    component.submit();
    component.submit();

    expect(createEntry).toHaveBeenCalledTimes(2);
    expect(createEntry.mock.calls[0][1]).toBe('00000000-0000-4000-8000-000000000003');
    expect(createEntry.mock.calls[1][1]).toBe('00000000-0000-4000-8000-000000000003');
    expect(component.formError()).toBe('API indisponível');
  });

  it('does not submit an invalid entry', () => {
    const fixture = TestBed.createComponent(DashboardComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.openForm();
    component.entryForm.setValue({ type: 'credit', amount: '0,00', business_date: '2026-12-01', description: '' });

    component.submit();

    expect(createEntry).not.toHaveBeenCalled();
    expect(component.formError()).toContain('O valor deve ter duas casas decimais');
  });

  it('labels required modal fields and announces validation errors', () => {
    const fixture = TestBed.createComponent(DashboardComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;
    component.openForm();
    fixture.detectChanges();

    const dialog = fixture.nativeElement.querySelector('[role="dialog"]') as HTMLElement;
    expect(dialog.getAttribute('aria-modal')).toBe('true');
    expect(dialog.querySelector(`#${dialog.getAttribute('aria-labelledby')}`)?.textContent).toContain('Novo lançamento');
    for (const field of Array.from(dialog.querySelectorAll<HTMLInputElement>('input[required]'))) {
      expect(field.labels?.length).toBeGreaterThan(0);
    }
    expect(dialog.querySelector('#amount')?.getAttribute('aria-describedby')).toBe('amount-help');

    component.submit();
    fixture.detectChanges();
    expect(dialog.querySelector('[role="alert"]')?.textContent).toContain('Confira o valor');
  });

  it('shows API errors and can start sign-in', () => {
    listEntries.mockReturnValue(throwError(() => new Error('Sem permissão')));
    const fixture = TestBed.createComponent(DashboardComponent);
    fixture.detectChanges();
    const component = fixture.componentInstance;

    expect(component.error()).toBe('Sem permissão');
    component.signIn();
    expect(authorize).toHaveBeenCalledOnce();
  });
});
